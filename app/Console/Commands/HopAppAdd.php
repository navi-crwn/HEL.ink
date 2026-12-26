<?php

namespace App\Console\Commands;

use App\Models\HopApp;
use App\Support\AppRegistrar;
use App\Support\EventRegistry;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Adds an app of the HOP family to this hub (or updates it): the `apps` row with its secret, the hub's .env keys and,
 * with --dir and --port, its line in family.list. Replaces the tinker and seeder snippets the installers used to run.
 */
class HopAppAdd extends Command
{
    protected $signature = 'hop:app-add
        {slug : linkhop, biohop, pixelhop, notehop, filehop, payhop or imperium}
        {--url= : The app\'s address, e.g. https://note.example.com}
        {--secret= : Use this secret (32+ characters) instead of making one}
        {--rotate : Make a new secret even when the app has one (the old one works for one more hour)}
        {--dir= : The app\'s folder on this computer, for family.list}
        {--port= : The app\'s port on this computer, for family.list}
        {--no-env : Do not write <APP>_URL and <APP>_ENABLED to the hub\'s .env}
        {--print-secret : Print only the secret the app must use (for installers)}';

    protected $description = 'Add an app to this hub (registry row, secret, .env, family.list)';

    public function handle(): int
    {
        $slug = strtolower((string) $this->argument('slug'));
        $url = (string) $this->option('url');
        $quiet = (bool) $this->option('print-secret');
        if ($url === '') {
            $row = HopApp::query()->where('slug', $slug)->first();
            $url = (string) ($row?->url ?? '');
        }
        if ($url === '') {
            $this->error('Give the app\'s address with --url, e.g. --url https://'.$slug.'.example.com');

            return self::FAILURE;
        }
        try {
            $r = AppRegistrar::add($slug, $url, $this->option('secret') ?: null, (bool) $this->option('rotate'), ! $this->option('no-env'));
            if ($this->option('dir') || $this->option('port')) {
                // One copy of each app per hub: a second install of it takes over the slot. Say so, also with --print-secret.
                $before = AppRegistrar::family()[$slug]['dir'] ?? '';
                if ($before !== '' && $before !== rtrim((string) $this->option('dir'), '/') && is_dir($before)) {
                    fwrite(STDERR, "Note: {$slug} was listed in {$before}; the hub now uses the one in {$this->option('dir')}. Stop or uninstall the old one.\n");
                }
                AppRegistrar::familyPut($slug, (string) $this->option('port'), (string) $this->option('dir'));
            }
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($quiet) {
            $this->getOutput()->writeln($r['secret'], OutputInterface::VERBOSITY_QUIET);
            if (str_starts_with($r['env'], 'not writable')) {
                fwrite(STDERR, "Could not write the hub's .env ({$r['env']}).\n");
            }

            return self::SUCCESS;
        }
        $name = AppRegistrar::known()[$slug];
        $this->info(($r['created'] ? 'Added ' : 'Updated ').$name.' at '.$r['row']->url.($r['rotated'] ? ' with a new secret' : '').'.');
        match (true) {
            $r['env'] === 'written' => $this->line('The hub\'s .env now switches it on.'),
            str_starts_with($r['env'], 'not writable') => $this->warn("Could not write the hub's .env ({$r['env']}): set ".implode(', ', array_map(fn ($k, $v) => "{$k}={$v}", array_keys(AppRegistrar::envPairs($slug, $r['row']->url, true)), AppRegistrar::envPairs($slug, $r['row']->url, true))).' yourself, then run php artisan optimize.'),
            default => null,
        };
        if (AppRegistrar::usesSharedSecret($slug)) {
            $this->line("{$name} signs in with the hub's shared secret, HOP_SSO_SECRET in this hub's .env.");
        } elseif ($r['created'] || $r['rotated']) {
            $this->line("{$name}'s secret (shown only now; give it to {$name}'s installer):");
            $this->line('  '.$r['secret']);
        }
        $join = AppRegistrar::joinCommands($slug, AppRegistrar::usesSharedSecret($slug) ? null : $r['secret']);
        $this->line('');
        $this->line("In {$name}'s folder on this computer:  {$join['here']}");
        if ($join['elsewhere']) {
            $this->line("On another computer:  {$join['elsewhere']}");
        }
        foreach (EventRegistry::warnings() as $w) {
            if (str_starts_with($w, $slug.':')) {
                $this->warn($w);
            }
        }

        return self::SUCCESS;
    }
}
