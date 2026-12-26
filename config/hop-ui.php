<?php

// The hub serves the HOP asset manifest itself (public/hop-assets/apps.json), so it reads
// the bundled copy in packages/ui instead of fetching its own URL. scripts/hop_assets.py
// check keeps that copy identical to the published manifest.
//
// local_base: a hub that is not hel.ink serves the same files from its own /hop-assets/, so
// its pages never load fonts, tiles or app marks from hel.ink. HOP_ASSETS_BASE overrides it
// (empty string: always use hel.ink).
$publicHost = strtolower((string) parse_url((string) (env('HUB_PUBLIC_URL') ?: env('APP_URL', 'http://localhost')), PHP_URL_HOST));
$onHelInk = $publicHost === 'hel.ink' || str_ends_with($publicHost, '.hel.ink');

return [
    'assets' => [
        'remote' => false,
        'local_base' => env('HOP_ASSETS_BASE', $onHelInk ? null : '/hop-assets/'),
    ],
];
