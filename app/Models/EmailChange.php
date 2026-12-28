<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A new e-mail address for an account (see App\Services\EmailChanges). Until confirmed_at is set the account keeps
 * old_email for everything; after that the row stays for UNDO_DAYS so the old address can take the account back.
 */
class EmailChange extends Model
{
    /** How long the link to the new address works; asking for it again starts the time anew. */
    public const LINK_HOURS = 72;

    /** How long after the change the old address can undo it. Nobody else can use that address until then. */
    public const UNDO_DAYS = 7;

    protected $fillable = ['user_id', 'old_email', 'new_email', 'expires_at', 'confirmed_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'confirmed_at' => 'immutable_datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeWaiting(Builder $q): void
    {
        $q->whereNull('confirmed_at')->where('expires_at', '>', now());
    }

    public function scopeUndoable(Builder $q): void
    {
        $q->where('confirmed_at', '>', now()->subDays(self::UNDO_DAYS));
    }

    public function isWaiting(): bool
    {
        return $this->confirmed_at === null && $this->expires_at?->isFuture();
    }

    public function isUndoable(): bool
    {
        return $this->undoUntil()?->isFuture() ?? false;
    }

    public function undoUntil(): ?CarbonImmutable
    {
        return $this->confirmed_at?->addDays(self::UNDO_DAYS);
    }

    public static function waitingFor(User $user): ?self
    {
        return self::query()->where('user_id', $user->id)->waiting()->latest('id')->first();
    }

    /** Is this address kept for an account that left it a few days ago? Never true for that account itself. */
    public static function keeps(string $email, ?User $except = null): bool
    {
        return self::query()->whereRaw('LOWER(old_email) = ?', [mb_strtolower(trim($email))])->undoable()
            ->when($except, fn (Builder $q) => $q->where('user_id', '!=', $except->id))->exists();
    }

    /** Rows with nothing left to do: a link that ran out, and changes that can no longer be undone. */
    public static function forgetOld(): int
    {
        return self::query()->where(fn (Builder $q) => $q->whereNull('confirmed_at')->where('expires_at', '<=', now()))
            ->orWhere('confirmed_at', '<=', now()->subDays(self::UNDO_DAYS))->delete();
    }
}
