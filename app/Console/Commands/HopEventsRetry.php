<?php

namespace App\Console\Commands;

use App\Jobs\PurgeAppAccount;
use App\Jobs\SendHopEvent;
use App\Models\HopApp;
use App\Models\UndeliveredEvent;
use App\Support\HopApps;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class HopEventsRetry extends Command
{
    protected $signature = 'hop:events-retry
        {--untried : Only what was saved but never handed to the queue, or got lost there}
        {--forget= : Slug of an app whose left-over data you removed by hand; what still waits for it is dropped}';

    protected $description = 'Send the deletions, suspensions and key revocations again that an app has not accepted yet';

    /** After this many refusals in a row an app is left alone until the next run. */
    private const GIVE_UP_AFTER = 3;

    public function handle(): int
    {
        $untried = (bool) $this->option('untried');
        if (! $untried) {
            UndeliveredEvent::adoptFailedJobs();
        }
        if ($slug = (string) $this->option('forget')) {
            $this->info(UndeliveredEvent::where('app_slug', $slug)->delete()." event(s) for {$slug} dropped.");

            return self::SUCCESS;
        }
        $refused = [];
        // The one that waited longest first, so a few that always fail never keep the others from being tried.
        foreach (UndeliveredEvent::due()->when($untried, fn ($q) => $q->whereNotNull('quiet_until'))->orderByRaw('last_tried_at IS NOT NULL')->orderBy('last_tried_at')->orderBy('id')->get() as $event) {
            $slug = $event->app_slug;
            if (($refused[$slug] ?? 0) >= self::GIVE_UP_AFTER) {
                continue;
            }
            $result = $this->send($event);
            if ($result === 'waiting') {
                $refused[$slug] = ($refused[$slug] ?? 0) + 1;
                $event->update(['tries' => $event->tries + 1, 'last_tried_at' => now(), 'quiet_until' => null]);
            } elseif ($result === 'app off') {
                $event->update(['quiet_until' => null]); // from now on it waits for the daily run
            } else {
                $refused[$slug] = 0;
                $event->delete();
            }
            $this->line(sprintf('%-10s %-20s %s', $slug, $event->type, $result));
        }
        if ($untried) {
            return self::SUCCESS;
        }
        foreach (UndeliveredEvent::outstanding()->selectRaw('app_slug, COUNT(*) as n')->groupBy('app_slug')->pluck('n', 'app_slug') as $slug => $n) {
            Log::warning('Account events still wait for an app', ['app' => $slug, 'count' => (int) $n]);
        }

        return self::SUCCESS;
    }

    /** accepted | app removed (both: done), waiting (try again tomorrow) or app off (kept, not tried) */
    private function send(UndeliveredEvent $event): string
    {
        if ($event->type === UndeliveredEvent::FILES) {
            $event->deleteFiles();

            return 'accepted';
        }
        $row = HopApp::where('slug', $event->app_slug)->first();
        $purge = $event->type === UndeliveredEvent::PURGE;
        $app = $purge ? HopApps::find($event->app_slug) : $row;
        if (! $app) {
            return $row ? 'app off' : 'app removed';
        }
        if (! $app->isConfigured() || (! $purge && ($row->status === HopApp::STATUS_OFF || ! $row->can('events')))) {
            return 'app off';
        }
        try {
            if ($purge) {
                return PurgeAppAccount::send($app, (int) $event->data['user_id'], (array) $event->data['files']) ? 'accepted' : 'waiting';
            }
            (new SendHopEvent($row->id, $event->type, $event->data, $event->event_id, $event->at))->handle();
        } catch (\Throwable) {
            return 'waiting';
        }

        return 'accepted';
    }
}
