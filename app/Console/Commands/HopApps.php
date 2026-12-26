<?php

namespace App\Console\Commands;

use App\Models\HopApp as HopAppRow;
use App\Support\AppRegistrar;
use App\Support\EventRegistry;
use Illuminate\Console\Command;

/** The apps of this hub: registry rows, what .env switches on, family.list, and what is wrong. */
class HopApps extends Command
{
    protected $signature = 'hop:apps';

    protected $description = 'List the apps of this hub and what needs fixing';

    public function handle(): int
    {
        $rows = HopAppRow::query()->orderBy('sort_order')->orderBy('name')->get()->keyBy('slug');
        $family = AppRegistrar::family();
        $out = [];
        foreach (AppRegistrar::known() as $slug => $name) {
            $row = $rows->get($slug);
            $on = $slug === 'imperium' ? (string) config('hop.control_url') !== '' : (bool) config("hop.apps.{$slug}.enabled");
            if (! $row && ! $on && ! isset($family[$slug])) {
                continue;
            }
            $out[] = [
                $slug,
                $row?->status ?? '-',
                $row?->url ?? (string) config("hop.apps.{$slug}.url", ''),
                $row ? (AppRegistrar::usesSharedSecret($slug) ? 'shared' : (strlen((string) $row->secret) >= 32 ? 'own' : 'missing')) : '-',
                $on ? 'yes' : 'no',
                isset($family[$slug]) ? $family[$slug]['dir'].' :'.$family[$slug]['port'] : '',
            ];
        }
        if ($out === []) {
            $this->line('No apps yet. Add one with: php artisan hop:app-add <app> --url <address>');
        } else {
            $this->table(['App', 'Status', 'Address', 'Secret', '.env on', 'On this computer'], $out);
        }
        foreach (EventRegistry::warnings() as $w) {
            $this->warn($w);
        }

        return self::SUCCESS;
    }
}
