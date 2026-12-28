<?php

namespace App\Jobs;

use App\Models\HopApp;
use App\Models\UndeliveredEvent;
use App\Models\User;
use App\Support\HopSignature;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Tells one app that something happened to an account (HOP App Protocol §6):
 * POST {app}/hop/events with {id, type, at, data}, signed with the app's
 * secret. Retried with backoff for about eight hours; the app must be idempotent on
 * `id`. A deletion, a suspension or a key revocation is written down in the transaction
 * that makes the change (UndeliveredEvent), queued after the commit, and after the last
 * try sent again every day. Only apps that declare the `events` capability get these;
 * a deletion for any other app is kept as well, so that it is seen.
 * A status or a profile is read from the account at each try, so a late retry never brings back an older state.
 */
class SendHopEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Events that say how the account is now: built from the account at each try, with `at` as that moment. */
    private const STATE = ['account.status', 'profile.updated'];

    public int $tries = 8;

    /** @return list<int> seconds */
    public function backoff(): array
    {
        return [30, 120, 600, 1800, 3600, 7200, 14400, 28800];
    }

    public function __construct(
        public readonly int $appId,
        public readonly string $type,
        public readonly array $data,
        public readonly string $eventId = '',
        public readonly string $at = '',
        /** It has a row in UndeliveredEvent. No row means: the change was undone, or the app has accepted it. */
        public readonly bool $hasRow = false,
    ) {}

    /**
     * Queue the event for every app that listens. One that must arrive (UndeliveredEvent::KEPT) belongs inside the
     * transaction that makes the change: it is written there and queued after the commit.
     *
     * @return list<string> slugs of the apps whose job was queued; a queue that cannot take a job throws, except for
     *                      the events that must arrive, which are written down already
     */
    public static function broadcast(string $type, array $data): array
    {
        try {
            $apps = HopApp::orderBy('sort_order')->orderBy('name')->get(); // hidden apps (Imperium) may listen too
        } catch (\Throwable) {
            return []; // table missing on a fresh install
        }
        $queued = [];
        $kept = in_array($type, UndeliveredEvent::KEPT, true);
        $id = (string) Str::uuid();
        $at = now()->toIso8601String();
        foreach ($apps as $app) {
            if ($app->status !== HopApp::STATUS_OFF && $app->isConfigured() && $app->can('events')) {
                if ($kept) {
                    UndeliveredEvent::write((string) $app->slug, $type, $id, $at, $data);
                    $job = new self($app->id, $type, $data, $id, $at, true);
                    DB::afterCommit(fn () => $job->queueWritten((string) $app->slug));
                    $queued[] = (string) $app->slug;

                    continue;
                }
                $job = self::dispatch($app->id, $type, $data, $id, $at);
                if (in_array($type, self::STATE, true)) {
                    $job->afterCommit(); // the job reads the account, so the change has to be saved first
                }
                $queued[] = (string) $app->slug;
            } elseif (self::mustKeep($app, $type)) {
                UndeliveredEvent::write((string) $app->slug, $type, $id, $at, $data, quiet: false);
            }
        }

        return $queued;
    }

    /** After the commit. A queue that is down changes nothing: the row is there and hop:events-retry sends it. */
    private function queueWritten(string $slug): void
    {
        try {
            $row = UndeliveredEvent::row($slug, $this->type, $this->eventId);
            if ($row) {
                dispatch($this);
                $row->queued();
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** False for a job that was queued before a deploy, which was made without this property. */
    private function hasRow(): bool
    {
        return isset($this->hasRow) && $this->hasRow;
    }

    /**
     * Is an event for an app that cannot take it now (off, no secret, no `events`) kept until it can? Deletions always:
     * the app may still hold data of the account. LinkHop's and BioHop's wait as a PurgeAppAccount, and a hidden app
     * without `events` (Imperium) keeps nothing of a member.
     */
    private static function mustKeep(HopApp $app, string $type): bool
    {
        if ($type === 'account.deleted') {
            return ! in_array($app->slug, PurgeAppAccount::APPS, true) && ($app->can('events') || ! $app->hidden);
        }

        return in_array($type, UndeliveredEvent::KEPT, true) && $app->can('events');
    }

    public function handle(): void
    {
        $app = HopApp::find($this->appId);
        if (! $app) {
            return;
        }
        $row = $this->hasRow() ? UndeliveredEvent::row((string) $app->slug, $this->type, $this->eventId) : null;
        if ($this->hasRow() && ! $row) {
            return;
        }
        if (! $app->isConfigured() || ! $app->can('events')) {
            if (self::mustKeep($app, $this->type)) {
                $this->keep();
            } else {
                $row?->delete();
            }

            return;
        }
        if ($this->type === 'account.deleted' && User::whereKey((int) ($this->data['sub'] ?? 0))->exists()) {
            // The apps would wipe the data of an account that is still here (say, back from a backup).
            Log::critical('A deletion was not sent, because the account exists', ['app' => $app->slug]);
            $row?->delete();

            return;
        }
        [$data, $at] = [$this->data, $this->at];
        if (in_array($this->type, self::STATE, true)) {
            $user = User::find((int) ($this->data['sub'] ?? 0));
            if (! $user) {
                $row?->delete();

                return; // deleted since: account.deleted tells the app
            }
            // `mfa` is about the sign-in that made the change, which a queue worker cannot see: it stays as queued.
            $data = $this->type === 'account.status'
                ? array_merge($data, ['status' => $user->status])
                : array_merge($user->hopProfile(), ['mfa' => $user->hasTwoFactor() && ! empty($this->data['mfa'])]);
            $at = now()->toIso8601String();
        }
        $body = json_encode(['id' => $this->eventId, 'type' => $this->type, 'at' => $at, 'data' => $data], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $path = '/hop/events';
        $res = Http::timeout(10)->withHeaders(HopSignature::headers($app, 'POST', $path, $body) + ['Content-Type' => 'application/json'])
            ->withBody($body, 'application/json')->post($app->baseUrl().$path);
        if (! $res->successful()) {
            Log::warning('HOP event not accepted', ['app' => $app->slug, 'type' => $this->type, 'status' => $res->status()]);
            $res->throw();
        }
        $row?->delete();
        Cache::forget(self::failureKey($app->slug));
        Cache::forget(self::failureKey($app->slug).':last');
    }

    /** Cache key of the count of deliveries to an app that failed for good (a counter; `:last` beside it holds the time and type; read by EventRegistry::warnings()). */
    public static function failureKey(string $slug): string
    {
        return 'hop:event-failures:'.$slug;
    }

    /** Keeps this event for the daily retry; true when it is safe (or its app is gone), false when it could not be saved. */
    public function keep(): bool
    {
        $slug = HopApp::whereKey($this->appId)->value('slug');
        if ($slug !== null && $this->hasRow() && ! UndeliveredEvent::row((string) $slug, $this->type, $this->eventId)) {
            return true; // accepted meanwhile
        }

        return $slug === null || UndeliveredEvent::keep((string) $slug, $this->type, $this->eventId ?: (string) Str::uuid(), $this->at, $this->data);
    }

    /**
     * After the last retry: keep what must arrive (UndeliveredEvent, counted there). For the other events remember, per
     * app, that they did not arrive (how many, the last time and type), so the hub's event warnings can say so. Nothing about the person is kept: no id, no address.
     */
    public function failed(\Throwable $e): void
    {
        $app = HopApp::find($this->appId);
        if (! $app || (in_array($this->type, UndeliveredEvent::KEPT, true) && $this->keep())) {
            return;
        }
        $key = self::failureKey((string) $app->slug);
        // Atomic: several jobs can fail at the same moment.
        if (! is_numeric(Cache::get($key, 0))) {
            Cache::forget($key); // a leftover of an older format
        }
        Cache::add($key, 0);
        Cache::increment($key);
        Cache::forever($key.':last', ['at' => now()->toIso8601String(), 'type' => $this->type]);
    }
}
