<?php

namespace App\Services;

use App\Jobs\SendHopEvent;
use App\Models\User;

/** Ending every API key of an account and telling the apps, which may remember for a minute that a key works. */
final class ApiKeys
{
    /** Deletes every key of the account and tells the apps (outside a larger transaction). Returns how many there were. */
    public static function revokeAll(User $user): int
    {
        $deleted = $user->apiTokens()->delete();
        self::announceAll($user->id, $deleted);

        return $deleted;
    }

    /** For a caller that deleted the keys in its own transaction: call it after the commit, with how many there were. */
    public static function announceAll(int $userId, int $deleted): void
    {
        if ($deleted > 0) {
            self::announce($userId, []);
        }
    }

    /** @param  list<string>  $hashes  empty: every key of the account */
    private static function announce(int $userId, array $hashes): void
    {
        try {
            SendHopEvent::broadcast('api_tokens.revoked', ['sub' => (string) $userId, 'hop_id' => (string) $userId, 'token_hashes' => $hashes]);
        } catch (\Throwable $e) {
            report($e); // a queue that cannot take the job never undoes the revoke
        }
    }
}
