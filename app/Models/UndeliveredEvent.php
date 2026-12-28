<?php

namespace App\Models;

use App\Jobs\PurgeAppAccount;
use App\Jobs\SendHopEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * A deletion, suspension or key revocation one app has not accepted yet, after every quick try. hop:events-retry sends
 * it again each day; the row goes when the app accepts it or is deleted from the hub. It holds no name or address.
 */
class UndeliveredEvent extends Model
{
    /** Account events that must arrive however long it takes. The others only matter for a while. */
    public const KEPT = ['account.deleted', 'account.status', 'api_tokens.revoked'];

    /** LinkHop's and BioHop's own clean-up call (PurgeAppAccount), kept the same way. */
    public const PURGE = 'account.purge';

    protected $table = 'hub_undelivered_events';

    protected $fillable = ['app_slug', 'type', 'event_id', 'at', 'data', 'tries', 'last_tried_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'last_tried_at' => 'datetime', 'tries' => 'integer'];
    }

    /** Remembers an event for the daily retry. False when it could not be saved (the table is missing). */
    public static function keep(string $slug, string $type, string $eventId, string $at, array $data): bool
    {
        unset($data['email']);   // the apps find the account by its number
        try {
            self::firstOrCreate(['app_slug' => $slug, 'type' => $type, 'event_id' => $eventId], ['at' => $at, 'data' => $data]);

            return true;
        } catch (\Throwable $e) {
            Log::error('An undelivered account event could not be kept', ['app' => $slug, 'type' => $type, 'error' => $e::class]);

            return false;
        }
    }

    /** @return list<string> the apps something waits for, switched-off ones included */
    public static function slugs(): array
    {
        try {
            return self::query()->distinct()->pluck('app_slug')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function waiting(string $slug): int
    {
        try {
            return self::where('app_slug', $slug)->count();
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
