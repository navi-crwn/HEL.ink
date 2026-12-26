<?php

namespace App\Console\Commands;

use App\Support\AppRegistrar;
use Illuminate\Console\Command;

/** Takes an app away from this hub: its row is switched off (or deleted), .env says disabled, family.list drops it. */
class HopAppRemove extends Command
{
    protected $signature = 'hop:app-remove
        {slug : linkhop, biohop, pixelhop, notehop, filehop, payhop or imperium}
        {--delete : Delete the registry row instead of switching it off}
        {--no-env : Do not write <APP>_ENABLED=false to the hub\'s .env}';

    protected $description = 'Take an app away from this hub (switch its row off, .env, family.list)';

    public function handle(): int
    {
        $slug = strtolower((string) $this->argument('slug'));
        try {
            $r = AppRegistrar::remove($slug, (bool) $this->option('delete'), ! $this->option('no-env'));
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $name = AppRegistrar::known()[$slug];
        $this->info($r['found']
            ? ($this->option('delete') ? "{$name} was deleted from this hub's apps." : "{$name} is switched off at this hub. Add it again with php artisan hop:app-add {$slug}.")
            : "{$name} had no entry in this hub's apps.");
        if (str_starts_with($r['env'], 'not writable')) {
            $this->warn("Could not write the hub's .env ({$r['env']}).");
        }
        if ($r['family']) {
            $this->line('Taken out of family.list.');
        }

        return self::SUCCESS;
    }
}
