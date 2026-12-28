<?php

use Hop\Ui\Assets;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', '../packages/auth/tests', '../packages/safety/tests', '../packages/ui/tests');
// What happens around a commit can only be seen with real ones, so these start from an empty database each time.
pest()->extend(TestCase::class)->use(DatabaseMigrations::class)->in('Commit');
/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/
expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});
/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/
function something()
{
    // ..
}

/**
 * The public family pages (home tabs, /apps/{app}) list only the apps this install runs.
 * Tests about the hel.ink product site say that every public app of the manifest is installed.
 */
function wholeFamilyInstalled(): void
{
    config()->set('hop-ui.installed', array_column(Assets::manifest()['apps'] ?? [], 'slug'));
}

/** The hub as it runs in production: hel.test for the public pages, hub.hel.test for accounts. */
function twoHosts(): void
{
    wholeFamilyInstalled();
    config()->set('hop.public_host', 'hel.test');
    config()->set('hop.hub_host', 'hub.hel.test');
    config()->set('hop.hub_url', 'https://hub.hel.test');
    config()->set('hop.public_url', 'https://hel.test');
    // Routes were built with the test hosts (localhost); rebuild them for this test.
    app('router')->setRoutes(new RouteCollection);
    Route::middleware('web')->group(base_path('routes/web.php'));
    app('router')->getRoutes()->refreshNameLookups();
}
