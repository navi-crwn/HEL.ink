<?php

namespace App\Rules;

use App\Models\EmailChange;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Refuses an address another account left a few days ago: until EmailChange::UNDO_DAYS are over its owner can still take it back. */
class AddressNotKept implements ValidationRule
{
    public function __construct(private readonly ?string $message = null, private readonly ?User $except = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && $value !== '' && EmailChange::keeps($value, $this->except)) {
            // The same words as for an address in use: nothing more is anybody's business.
            $this->message !== null ? $fail($this->message) : $fail('validation.unique')->translate();
        }
    }
}
