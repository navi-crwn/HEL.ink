<?php

namespace App\Models;

/**
 * The hub's view of the shared api_tokens table. The model itself lives in
 * hop/auth so every app validates tokens the same way; the hub only adds the
 * user relation to its own User class.
 */
class ApiToken extends \Hop\Auth\Models\ApiToken
{
    protected static ?string $userModel = User::class;

    /** How many keys of this account still work: what "end all API keys" would end. */
    public static function working(int $userId): int
    {
        return static::query()->where('user_id', $userId)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count();
    }
}
