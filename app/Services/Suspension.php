<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Suspending and reinstating an account, the same way for everybody who may do it: the hub's admin pages, Imperium and
 * the abuse scans of LinkHop and BioHop. The apps are told on every call, also when the status here was right already:
 * pressing the button again is how an admin repairs an app that missed it.
 */
final class Suspension
{
    /** Never suspended by a scan: the owner and everybody who holds a role. */
    public static function protects(User $user): bool
    {
        $owner = (string) config('auth.superadmin_email');

        return $user->hasAnyRole() || ($owner !== '' && strcasecmp((string) $user->email, $owner) === 0);
    }

    /** @return array{tokens_deleted: int, sessions_deleted: int} */
    public static function suspend(User $user): array
    {
        // One transaction, keys first: a failure cannot leave a suspended account with working keys.
        $ended = DB::transaction(function () use ($user) {
            $keys = ApiKeys::revokeAll($user);
            $sessions = AccountSessions::revoke($user);
            self::setStatus($user, User::STATUS_SUSPENDED);

            return ['tokens_deleted' => $keys, 'sessions_deleted' => $sessions];
        });
        AccountSessions::announce($user);

        return $ended;
    }

    public static function activate(User $user): void
    {
        self::setStatus($user, User::STATUS_ACTIVE);
    }

    private static function setStatus(User $user, string $status): void
    {
        // The status and the message to the apps are saved together.
        DB::transaction(function () use ($user, $status) {
            $user->forceFill(['status' => $status]);
            if ($user->isDirty('status')) {
                $user->save(); // the model tells the apps
            } else {
                $user->announceStatus();
            }
        });
    }
}
