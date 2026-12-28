<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UsernameHistory extends Model
{
    protected $table = 'username_history';

    protected $fillable = ['user_id', 'username', 'released_at', 'held'];

    protected function casts(): array
    {
        return ['released_at' => 'datetime', 'held' => 'boolean'];
    }

    /** A name is worth holding when others may know it: the account used it for more than a day. */
    public static function earnsHold(User $user): bool
    {
        $since = self::query()->where('user_id', $user->id)->latest('released_at')->first()?->released_at ?? $user->created_at;

        return $since === null || $since->lt(now()->subDay());
    }
}
