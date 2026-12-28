<?php

namespace App\Models;

use App\Jobs\PurgeAppAccount;
use App\Jobs\SendHopEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * A deletion, suspension or key revocation one app has not accepted yet. The row is written in the transaction that makes
 * the change: when that is rolled back, or its commit fails, the message is gone with it, whatever queue is in use. Only
 * after the commit is it sent, and each sender first looks whether the row is there. The row goes when the app accepts
 * the message or is deleted from the hub. While the queue tries, the row is quiet (`quiet_until`); a row that was
 * never queued, because the process stopped right after the commit, is quiet for a few minutes and then sent by
 * hop:events-retry --untried. It holds no name or address.
 */
class UndeliveredEvent extends Model
{
    /** Account events that must arrive however long it takes. The others only matter for a while. */
    public const KEPT = ['account.deleted', 'account.status', 'api_tokens.revoked'];

    /** LinkHop's and BioHop's own clean-up call (PurgeAppAccount), kept the same way. */
    public const PURGE = 'account.purge';

    /** Pictures and QR codes on the hub's own disk that go with a deleted account. */
    public const FILES = 'account.files';

    /** The hub's own rows (FILES) stand under this name; no app can have it. */
    public const HUB = '-hub';

    /** Minutes between the commit and the moment hop:events-retry takes a row that was never queued. */
    public const UNTRIED_MINUTES = 10;

    /** Hours the queue gets: longer than all tries of SendHopEvent (8) and PurgeAppAccount (16) together. */
    public const QUEUE_HOURS = 17;

    protected $table = 'hub_undelivered_events';

    protected $fillable = ['app_slug', 'type', 'event_id', 'at', 'data', 'tries', 'last_tried_at', 'quiet_until'];

    protected function casts(): array
    {
        return ['data' => 'array', 'last_tried_at' => 'datetime', 'quiet_until' => 'datetime', 'tries' => 'integer'];
    }

    /**
     * Writes the message, as part of the transaction that makes the change: a failure here has to stop the change too.
     *
     * @param  bool  $quiet  it is sent right after the commit; false: the app cannot take it now, so it waits for the daily retry
     */
    public static function write(string $slug, string $type, string $eventId, string $at, array $data, bool $quiet = true): self
    {
        unset($data['email']);   // the apps find the account by its number

        return self::updateOrCreate(['app_slug' => $slug, 'type' => $type, 'event_id' => $eventId],
            ['at' => $at, 'data' => $data, 'quiet_until' => $quiet ? now()->addMinutes(self::UNTRIED_MINUTES) : null]);
    }

    public static function row(string $slug, string $type, string $eventId): ?self
    {
        return self::where('app_slug', $slug)->where('type', $type)->where('event_id', $eventId)->first();
    }

    /** The queue has it: leave it alone until all quick tries are over. A row that failed or arrived meanwhile is not touched. */
    public function queued(): void
    {
        self::whereKey($this->id)->whereNotNull('quiet_until')->update(['quiet_until' => now()->addHours(self::QUEUE_HOURS)]);
    }

    /** Nobody is trying it at this moment. */
    public function scopeDue(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('quiet_until')->orWhere('quiet_until', '<=', now()));
    }

    /** What an app still has to accept, for the warnings: not what the queue is sending right now. */
    public function scopeOutstanding(Builder $query): void
    {
        $query->due()->where('type', '!=', self::FILES);
    }

    /** Remembers an event for the daily retry. False when it could not be saved (the table is missing). */
    public static function keep(string $slug, string $type, string $eventId, string $at, array $data): bool
    {
        try {
            self::write($slug, $type, $eventId, $at, $data, quiet: false);

            return true;
        } catch (\Throwable $e) {
            Log::error('An undelivered account event could not be kept', ['app' => $slug, 'type' => $type, 'error' => $e::class]);

            return false;
        }
    }

    /** Deletes the files of a FILES row. A file that is gone already is fine. */
    public function deleteFiles(): void
    {
        foreach ((array) $this->data as $disk => $paths) {
            foreach ((array) $paths as $path) {
                Storage::disk($disk)->delete($path);
            }
        }
    }

    /** @return list<string> the apps something waits for, switched-off ones included */
    public static function slugs(): array
    {
        try {
            return self::outstanding()->distinct()->pluck('app_slug')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function waiting(string $slug): int
    {
        try {
            return self::outstanding()->where('app_slug', $slug)->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Takes over a row of failed_jobs that holds such an event (written before this table existed, or beside it).
     * True when the row is not needed any more, null when it holds something else.
     */
    public static function adopt(object $failedJob): ?bool
    {
        $payload = json_decode((string) $failedJob->payload, true);
        if (! in_array($payload['displayName'] ?? null, [SendHopEvent::class, PurgeAppAccount::class], true)) {
            return null;
        }
        try {
            $job = unserialize((string) ($payload['data']['command'] ?? ''), ['allowed_classes' => [SendHopEvent::class, PurgeAppAccount::class]]);
        } catch (\Throwable) {
            $job = null;
        }
        if ($job instanceof PurgeAppAccount) {
            return $job->keep();
        }
        if (! $job instanceof SendHopEvent) {
            return false;
        }
        if (! in_array($job->type, self::KEPT, true)) {
            return null;
        }

        return $job->keep();
    }

    /** Moves every such row of failed_jobs into this table; nothing is lost when one cannot be read or saved. */
    public static function adoptFailedJobs(): int
    {
        $moved = 0;
        DB::table('failed_jobs')->where(fn ($q) => $q->where('payload', 'like', '%SendHopEvent%')->orWhere('payload', 'like', '%PurgeAppAccount%'))
            ->chunkById(100, function ($rows) use (&$moved) {
                foreach ($rows as $row) {
                    if (self::adopt($row) === true) {
                        DB::table('failed_jobs')->where('id', $row->id)->delete();
                        $moved++;
                    }
                }
            });

        return $moved;
    }
}
