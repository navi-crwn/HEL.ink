<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Hop\Safety\ClientAddress;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /** Signs the person in. Returns the account's status: a suspended account is not signed in, although the password was right. */
    public function authenticate(): string
    {
        $this->ensureIsNotRateLimited();
        $status = null;
        $signedIn = Auth::attemptWhen($this->only('email', 'password'), function (User $user) use (&$status) {
            $status = (string) $user->status; // asked only when the password is right
            $user->notePassword();

            return ! $user->isSuspended();
        }, $this->boolean('remember'));
        if (! $signedIn && $status === null) {
            RateLimiter::hit($this->throttleKey());
            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }
        RateLimiter::clear($this->throttleKey());

        return (string) $status;
    }

    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }
        event(new Lockout($this));
        $seconds = RateLimiter::availableIn($this->throttleKey());
        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.ClientAddress::group($this->ip()));
    }
}
