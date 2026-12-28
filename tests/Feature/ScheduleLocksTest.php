<?php

use Illuminate\Console\Scheduling\Schedule;

/*
 * A lock without a time limit stays for a day when the process dies (a reboot, a kill): the job would not run until then.
 */

test('no scheduled job can be blocked for longer than it needs', function () {
    // minutes between two runs that a lock left behind may not outlive by much
    $limits = ['hop:watch' => 5, 'hop:github-stats' => 60];
    $locked = collect(app(Schedule::class)->events())->filter(fn ($e) => $e->withoutOverlapping);

    expect($locked->count())->toBeGreaterThanOrEqual(7);
    foreach ($locked as $event) {
        $name = collect(array_keys($limits))->first(fn ($c) => str_contains((string) $event->command, $c));
        expect($event->expiresAt)->toBeGreaterThan(0)->toBeLessThanOrEqual($limits[$name] ?? 120);
    }
});

test('undelivered events are sent again every day', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'hop:events-retry'));
    expect($event)->not->toBeNull()->and($event->expression)->toBe('30 4 * * *');
    $untried = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'hop:events-retry --untried'));
    expect($untried)->not->toBeNull()->and($untried->expression)->toBe('*/10 * * * *');
});
