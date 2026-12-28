<?php

namespace App\Jobs;

use App\Models\UndeliveredEvent;
use App\Models\User;
use App\Support\HopApp;
use App\Support\HopApps;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Asks one sibling app (LinkHop, BioHop) to purge the rows and files of a
 * deleted HOP ID: DELETE {app}/internal/accounts/{id}, signed with the app's
 * secret. UserDeletion writes the call down in its transaction (UndeliveredEvent)
 * and makes it once, inline, after the commit; when the app is down or answers
 * with an error this job repeats it with backoff for about 16 hours, and after
 * that it is sent every day. The purge endpoints work by user id and are
 * idempotent, so repeating is safe.
 */
class PurgeAppAccount implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** The apps that share the hub's database and are asked this way. */
    public const APPS = ['linkhop', 'biohop'];

    public int $tries = 8;

    /** @return list<int> seconds */
    public function backoff(): array
    {
        return [60, 300, 1800, 3600, 7200, 14400, 28800];
    }

    /** @param  array<string, list<string>>  $files */
    public function __construct(
        public readonly string $slug,
        public readonly int $userId,
        public readonly array $files,
        /** It has a row in UndeliveredEvent. No row means: the deletion was undone, or the app has accepted it. */
        public readonly bool $hasRow = false,
    ) {}

    /** Part of the deletion's transaction. $quiet: it is sent right after the commit. */
    public function write(bool $quiet): void
    {
        UndeliveredEvent::write($this->slug, UndeliveredEvent::PURGE, 'purge-'.$this->userId, '', ['user_id' => $this->userId, 'files' => $this->files], $quiet);
    }

    private function row(): ?UndeliveredEvent
    {
        return UndeliveredEvent::row($this->slug, UndeliveredEvent::PURGE, 'purge-'.$this->userId);
    }

    /** False for a job that was queued before a deploy, which was made without this property. */
    private function hasRow(): bool
    {
        return isset($this->hasRow) && $this->hasRow;
    }

    /** After the commit: the first try, and the queue when it fails. Whatever goes wrong here, the row is there. */
    public function sendWritten(): void
    {
        try {
            if (! $row = $this->row()) {
                return;
            }
            $app = HopApps::find($this->slug);
            if ($app?->isConfigured() && self::send($app, $this->userId, $this->files)) {
                $row->delete();

                return;
            }
            dispatch($this)->delay(now()->addMinute());
            $row->queued();
        } catch (\Throwable $e) {
            Log::error('App account purge could not be queued', ['app' => $this->slug, 'reason' => $e::class]);
        }
    }

    public function handle(): void
    {
        if ($this->hasRow() && ! $this->row()) {
            return;
        }
        $app = HopApps::find($this->slug);
        if (! $app || ! $app->isConfigured()) {
            $this->keep(); // switched off or without a secret now: the daily retry waits for it or lets it go

            return;
        }
        if (! self::send($app, $this->userId, $this->files)) {
            throw new \RuntimeException("Account purge not accepted by {$this->slug}");
        }
        $this->row()?->delete();
    }

    public function failed(\Throwable $e): void
    {
        Log::error('App account purge not accepted yet, it is sent again every day', ['app' => $this->slug, 'kept' => $this->keep()]);
    }

    /** Keeps this call for the daily retry; false when it could not be saved. */
    public function keep(): bool
    {
        if ($this->hasRow() && ! $this->row()) {
            return true; // accepted meanwhile
        }

        return UndeliveredEvent::keep($this->slug, UndeliveredEvent::PURGE, 'purge-'.$this->userId, '', ['user_id' => $this->userId, 'files' => $this->files]);
    }

    /**
     * One signed purge call. True when the app answered 2xx, or when there is nothing to ask; false (with a
     * warning naming the app, never the person) on any other status, timeout
     * or connection error.
     *
     * @param  array<string, list<string>>  $files
     */
    public static function send(HopApp $app, int $userId, array $files): bool
    {
        $secret = (string) $app->secret;
        if (strlen($secret) < 32) {
            return true; // not wired for signed calls: nothing to purge from here
        }
        if (User::whereKey($userId)->exists()) {
            // The app would wipe the data of an account that is still here (say, back from a backup).
            Log::critical('An account purge was not sent, because the account exists', ['app' => $app->slug]);

            return true;
        }
        $path = "/internal/accounts/{$userId}";
        $body = json_encode($files, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $ts = time();
        $sig = hash_hmac('sha256', $ts."\nDELETE\n".$path."\n".hash('sha256', $body), $secret);
        try {
            $res = Http::timeout(5)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'X-Hop-Timestamp' => (string) $ts,
                    'X-Hop-Signature' => $sig,
                ])
                ->withBody($body, 'application/json')
                ->delete(rtrim($app->url, '/').$path);
        } catch (\Throwable $e) {
            Log::warning('App account purge failed', ['app' => $app->slug, 'reason' => $e::class]);

            return false;
        }
        if (! $res->successful()) {
            Log::warning('App account purge not accepted', ['app' => $app->slug, 'status' => $res->status()]);

            return false;
        }

        return true;
    }
}
