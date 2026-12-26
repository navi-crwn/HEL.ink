<?php

namespace Hop\Ui;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

/**
 * hop/ui: the cross-app navigation every HOP app shows, drawn from the one
 * list of apps in config/hop.php. Components (namespace `hop`):
 *
 *   <x-hop::pill />      the row of app pills (hub, LinkHop, BioHop, …), current one marked
 *   <x-hop::nav-items /> sidebar items for the apps, for an existing <ul>
 *   <x-hop::badge />     "a HOP app" wordlet with a link to the hub
 *   <x-hop::fonts />     the family typography from hel.ink (in <head>)
 *   <x-hop::float />     the floating HOP tiles, identical in every app
 *   <x-hop::family />    the HOP family section from the hub's manifest
 *   <x-hop::back />      a back link for inner pages
 *   <x-hop::family-nav />   the "HOP family" sidebar block (installed apps only)
 *   <x-hop::sidebar-more /> the sidebar foot: secondary links under one "More", then "Part of HEL.ink"
 *   <x-hop::account-menu /> the top bar account menu (optionally Admin, Help and the colour choice)
 *   <x-hop::error-page />   the family 403/404/500 page (views hop::errors.403, .404, .500)
 *   <x-hop::danger-dialog /> the dialog for an action that cannot be undone
 *   <x-hop::save-button />  Save: primary with unsaved changes, muted with a reason otherwise
 *   <x-hop::number />, <x-hop::money />, <x-hop::time />  numbers, money and dates in the reader's language
 *
 * The package's own texts are translated in the nine family languages (lang/*.json); an app's
 * lang/*.json wins over them for the same key.
 *
 * Fonts, tiles and marks come from https://hel.ink/hop-assets (see Assets).
 */
class UiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'hop');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');
        Blade::directive('hopNumber', fn (string $e) => "<?php echo e(\\Hop\\Ui\\Format::number({$e})); ?>");
        Blade::directive('hopMoney', fn (string $e) => "<?php echo e(\\Hop\\Ui\\Format::money({$e})); ?>");
        Blade::directive('hopDate', fn (string $e) => "<?php echo e(\\Hop\\Ui\\Format::date({$e})); ?>");
        Blade::directive('hopAgo', fn (string $e) => "<?php echo e(\\Hop\\Ui\\Format::ago({$e})); ?>");
        Blade::componentNamespace('Hop\\Ui\\View\\Components', 'hop');
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'hop');
        $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/hop')], 'hop-ui-views');
    }
}
