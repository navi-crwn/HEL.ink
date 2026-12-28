<?php

namespace App\Services;

use App\Mail\ConfirmNewEmail;
use App\Mail\EmailChangedNotice;
use App\Models\ActivityLog;
use App\Models\EmailChange;
use App\Models\User;
use Hop\Ui\Locales;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;

use function Illuminate\Support\defer;

/**
 * Moving an account to another e-mail address. The new address gets a link that works only for somebody signed in to
 * the account, and counts for nothing before that: sign-in, password reset, Google and the apps stay with the old one.
 * The old address gets a link that needs no sign-in and stops the change, or takes it back for a few days afterwards.
 */
final class EmailChanges
{
    /** Starts a change, or sends the link again when this address is waiting already. The caller checked the password and the mail allowance. */
    public static function start(User $user, string $email): EmailChange
    {
        $waiting = EmailChange::waitingFor($user);
        if ($waiting && mb_strtolower($waiting->new_email) === mb_strtolower($email)) {
            return self::sendAgain($waiting);
        }
        $change = DB::transaction(function () use ($user, $email) {
            EmailChange::query()->where('user_id', $user->id)->whereNull('confirmed_at')->delete();

            return EmailChange::create(['user_id' => $user->id, 'old_email' => $user->email, 'new_email' => $email,
                'expires_at' => now()->addHours(EmailChange::LINK_HOURS)]);
        });
        self::mail($change->new_email, new ConfirmNewEmail($change, self::locale($user)));
        self::mail($change->old_email, new EmailChangedNotice($change, self::locale($user)));

        return $change;
    }

    public static function sendAgain(EmailChange $change): EmailChange
    {
        $change->update(['expires_at' => now()->addHours(EmailChange::LINK_HOURS)]);
        self::mail($change->new_email, new ConfirmNewEmail($change, self::locale($change->user)));

        return $change;
    }

    /** The link in the mail to the new address was opened by somebody signed in to the account. False: another account has the address now. */
    public static function confirm(EmailChange $change, ?string $keepSessionId = null): bool
    {
        $user = $change->user;
        abort_if($user->isSuperAdmin(), 403, 'Superadmin accounts are permanent and read-only.');
        try {
            $done = DB::transaction(function () use ($change, $user) {
                User::whereKey($user->id)->lockForUpdate()->first();
                // Read again under the lock: the old address may have stopped it a moment ago.
                if (! EmailChange::query()->whereKey($change->id)->waiting()->exists() || self::taken($change->new_email, $user)) {
                    return false;
                }
                DB::table('password_reset_tokens')->whereIn('email', [$user->email, $change->new_email])->delete();
                $change->update(['old_email' => $user->email, 'confirmed_at' => now()]);
                self::drop($user); // whatever else was still waiting
                // A Google link proved the old address, not this one.
                $user->forceFill(['email' => $change->new_email, 'email_verified_at' => now(), 'google_id' => null])->save();

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }
        if (! $done) {
            return false;
        }
        // The address is how the account is recovered: whoever held a session under the old one is out.
        AccountSessions::end($user, $keepSessionId);
        self::log($user, 'Changed email: '.$change->old_email.' → '.$change->new_email);
        self::mail($change->old_email, new EmailChangedNotice($change, self::locale($user)));

        return true;
    }

    /** The person drops the change in Settings. */
    public static function drop(User $user): void
    {
        EmailChange::query()->where('user_id', $user->id)->whereNull('confirmed_at')->delete();
    }

    /**
     * The link in the mail to the old address: somebody knew the password and asked for a change the owner of that
     * mailbox does not want. Every session ends and a link to choose a new password goes to the old address.
     * False: another account has the old address (the change was confirmed and this is no longer possible).
     */
    public static function undo(EmailChange $change): bool
    {
        $user = $change->user;
        try {
            $done = DB::transaction(function () use ($change, $user) {
                User::whereKey($user->id)->lockForUpdate()->first();
                $change->refresh(); // it may have been confirmed a moment ago
                $user->refresh();
                if ($change->confirmed_at !== null) {
                    if (self::taken($change->old_email, $user)) {
                        return false;
                    }
                    DB::table('password_reset_tokens')->where('email', $user->email)->delete();
                    $user->forceFill(['email' => $change->old_email, 'email_verified_at' => now(), 'google_id' => null])->save();
                }
                // This change and whatever came after it.
                EmailChange::query()->where('user_id', $user->id)->where('id', '>=', $change->id)->delete();
                AccountSessions::revoke($user);

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }
        if (! $done) {
            return false;
        }
        AccountSessions::announce($user);
        self::log($user, ($change->confirmed_at ? 'Undid the email change: back to ' : 'Cancelled the email change: stays ').$change->old_email);
        defer(function () use ($change) {
            try {
                Password::sendResetLink(['email' => $change->old_email]);
            } catch (\Throwable $e) {
                Log::warning('Reset link after a cancelled email change not sent', ['error' => class_basename($e)]);
            }
        });

        return true;
    }

    public static function confirmUrl(EmailChange $change): string
    {
        return self::url('email-change.confirm', $change, $change->expires_at);
    }

    /** Works while the change waits and for UNDO_DAYS after it was confirmed; the page itself checks which. */
    public static function undoUrl(EmailChange $change): string
    {
        return self::url('email-change.undo', $change, $change->undoUntil() ?? $change->expires_at->addDays(EmailChange::UNDO_DAYS));
    }

    private static function url(string $route, EmailChange $change, \DateTimeInterface $until): string
    {
        return URL::temporarySignedRoute($route, $until, ['change' => $change->id, 'hash' => self::hash($change)]);
    }

    /** Ties a link to its two addresses, should an id ever be used again. */
    public static function hash(EmailChange $change): string
    {
        return substr(hash('sha256', mb_strtolower($change->old_email.'|'.$change->new_email)), 0, 32);
    }

    private static function taken(string $email, User $user): bool
    {
        return User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->whereKeyNot($user->id)->exists()
            || EmailChange::keeps($email, $user);
    }

    private static function locale(User $user): string
    {
        return Locales::resolve($user->locale) ?? app()->getLocale();
    }

    /** After the response: mail can take seconds, and a mail that fails must not undo the change. */
    private static function mail(string $to, Mailable $mail): void
    {
        defer(function () use ($to, $mail) {
            try {
                Mail::to($to)->send($mail);
            } catch (\Throwable $e) {
                Log::warning('Email-change mail not sent', ['mail' => class_basename($mail), 'error' => class_basename($e)]);
            }
        });
    }

    /** Written directly: the undo link works without a session, which ActivityLog::log needs. */
    private static function log(User $user, string $description): void
    {
        ActivityLog::create(['user_id' => $user->id, 'action' => 'updated', 'model' => 'Profile', 'model_id' => $user->id,
            'description' => $description, 'ip_address' => request()->ip(), 'user_agent' => request()->userAgent()]);
    }
}
