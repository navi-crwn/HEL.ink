<?php

/*
| One of several processes that use up the same allowance at the same time (ApiLimitsParallelTest).
| Arguments: the app's base path, the cache store (file or database), the directory of the file store,
| the time to start at, the number of tries. Prints how many requests were allowed. The database store
| uses the connection of the DB_* environment variables.
*/

use Hop\Auth\ApiLimits;
use Hop\Auth\Models\ApiToken;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Facade;

[, $base, $store, $directory, $start, $tries] = $argv;
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config([
    'cache.default' => $store,
    'cache.limiter' => null,
    'cache.stores.file.path' => $directory,
    'cache.stores.file.lock_path' => $directory,
]);
// Booting may have made the rate limiter already, on the store of the environment.
foreach (['cache', 'cache.store', RateLimiter::class] as $made) {
    $app->forgetInstance($made);
}
Facade::clearResolvedInstances();
$token = (new ApiToken)->forceFill(['id' => 1, 'user_id' => 1, 'rate_limit' => 100]);
$allowed = 0;
while (microtime(true) < (float) $start) {
    usleep(200);
}
for ($i = 0; $i < (int) $tries; $i++) {
    $allowed += ApiLimits::take($token, true)->allowed ? 1 : 0;
}
echo $allowed;
