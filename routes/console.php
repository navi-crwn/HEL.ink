<?php

use App\Jobs\QueueHeartbeat;
use Illuminate\Support\Facades\Schedule;

// Every lock has a time limit (minutes): it survives a crash or a reboot, and without one the job would stay off for a day.
// The watchdog: every app's /up each minute, alerts after three failures in a row.
Schedule::command('hop:watch')->everyMinute()->withoutOverlapping(5)->runInBackground();
Schedule::job(new QueueHeartbeat)->everyTwoMinutes();
// Jobs that were waiting in the queue all HOP apps used to share, after an update from a version that still used it.
Schedule::command('queue:claim')->everyTenMinutes()->withoutOverlapping(10);
// Laravel housekeeping on the shared tables the hub owns.
Schedule::command('auth:clear-resets')->daily()->withoutOverlapping(30);
// Activity and sign-in records are deleted after 90 days (the privacy page says so), failed background jobs after 30.
Schedule::command('hop:prune-logs')->daily()->withoutOverlapping(120);
Schedule::command('disposable:update')->weeklyOn(1, '03:00')->withoutOverlapping(30);
Schedule::command('hop:email-blocklist:refresh')->weeklyOn(1, '03:10')->withoutOverlapping(30);
// Repo numbers for the home page, fetched on the server. Without a GitHub token a run takes a few repos and the next run the others.
Schedule::command('hop:github-stats')->hourly()->withoutOverlapping(50)->runInBackground();
// Deletions, suspensions and revoked keys an app did not accept: again every day until it does.
Schedule::command('hop:events-retry')->dailyAt('04:30')->withoutOverlapping(120)->runInBackground();
// The same for one that was saved with its change but never reached the queue, because the server stopped in between.
Schedule::command('hop:events-retry --untried')->everyTenMinutes()->withoutOverlapping(30)->runInBackground();
