<?php

namespace App\Services;

use App\Models\User;
use App\Support\FeedbackQuota;
use Hop\Safety\ClientAddress;

/**
 * How many mails somebody can make the hub send. Without it one account could mail any number of strangers from this
 * domain by changing its address over and over.
 *
 * Mail to an address nobody has confirmed (sign-up, the link again, a new address) counts per account and per receiving
 * address, whoever asks. A reset link to a member's confirmed address counts apart, per place it is asked from, so a
 * stranger cannot use up the owner's. Notices to a confirmed address (an address change, a cancelled one) are not
 * counted: there is one per counted change.
 *
 * Every method answers null when the mail may go out, else the seconds until the next one may.
 */
final class MailAllowance
{
    private const DAY = 86400;

    public const ACCOUNT_PER_HOUR = 5;

    public const ACCOUNT_PER_DAY = 10;

    public const ADDRESS_PER_DAY = 3;

    /** Reset links to one member a day, from all places together; the place of the last sign-in is not held to it. */
    public const RESET_PER_DAY = 20;

    /** A mail to an address that is not confirmed yet, on behalf of this account. */
    public static function toAddress(User $account, string $address): ?int
    {
        return FeedbackQuota::take([
            ['mail:account:'.$account->id.':h', self::ACCOUNT_PER_HOUR, 3600],
            ['mail:account:'.$account->id.':d', self::ACCOUNT_PER_DAY, self::DAY],
            [self::addressCounter($address), self::ADDRESS_PER_DAY, self::DAY],
        ]);
    }

    /** Has this address had its mails for today? For a page that says so. */
    public static function addressIsFull(string $address): bool
    {
        return FeedbackQuota::used(self::addressCounter($address)) >= self::ADDRESS_PER_DAY;
    }

    /** Somebody asks for a reset link. The answer is the same whether or not the address has an account. */
    public static function resetAsked(string $address, ?string $ip): ?int
    {
        return FeedbackQuota::take([['mail:reset:'.self::mailbox($address).':'.ClientAddress::group($ip).':d', self::ADDRESS_PER_DAY, self::DAY]]);
    }

    /** After resetAsked, for the account that has the address. Never told to the visitor: it would say that there is one. */
    public static function resetTo(User $user, ?string $ip): ?int
    {
        if (! $user->hasVerifiedEmail()) {
            return FeedbackQuota::take([[self::addressCounter($user->email), self::ADDRESS_PER_DAY, self::DAY]]);
        }
        if (ClientAddress::same($user->last_login_ip, $ip)) {
            return null;
        }

        return FeedbackQuota::take([['mail:reset:'.self::mailbox($user->email).':d', self::RESET_PER_DAY, self::DAY]]);
    }

    private static function addressCounter(string $address): string
    {
        return 'mail:to:'.self::mailbox($address).':d';
    }

    /** One mailbox, however it is written: "+anything" and, at Gmail, dots do not make another one. Hashed: the cache keeps no addresses. */
    private static function mailbox(string $address): string
    {
        [$local, $domain] = array_pad(explode('@', mb_strtolower(trim($address)), 2), 2, '');
        $local = explode('+', $local, 2)[0] ?: $local;
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            [$local, $domain] = [str_replace('.', '', $local), 'gmail.com'];
        }

        return hash('sha256', $local.'@'.$domain);
    }
}
