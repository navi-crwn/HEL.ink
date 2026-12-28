<?php

namespace App\Rules;

use App\Models\User;
use App\Support\Wait;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The password of the signed-in account, with one count of wrong tries for every form that asks for it (confirm
 * password, change password or e-mail, two-factor, recovery codes, delete account). Somebody at an open laptop would
 * otherwise get a new set of guesses on each page. Setting a new password by e-mail clears the count.
 */
class AccountPassword implements ValidationRule
{
    public const TRIES = 10;

    public const SECONDS = 3600;

    public function __construct(private readonly User $user, private readonly ?string $wrong = null) {}

    public static function key(User $user): string
    {
        return 'account-password:'.$user->getKey();
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $key = self::key($this->user);
        // Counted before the check, or requests sent together would all get their guess.
        if (RateLimiter::hit($key, self::SECONDS) > self::TRIES) {
            $fail(__('Too many wrong passwords. Try again in :time, or set a new one with "Forgot your password".', ['time' => Wait::words(RateLimiter::availableIn($key))]));

            return;
        }
        if (is_string($value) && $value !== '' && $this->user->password && Hash::check($value, $this->user->password)) {
            RateLimiter::decrement($key, self::SECONDS);
            $this->user->notePassword();

            return;
        }
        $fail($this->wrong ?? __('That password is not correct.'));
    }
}
