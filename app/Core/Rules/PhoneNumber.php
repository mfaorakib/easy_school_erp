<?php

namespace App\Core\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A phone / mobile number: digits only, 7 to 15 of them, with an optional
 * leading "+". A staff or student mobile doubles as their login username, so
 * letting free text through ("abc") meant anyone could be given a nonsense
 * login and a guardian could be left with no number to reach.
 */
class PhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! preg_match('/^\+?[0-9]{7,15}$/', trim((string) $value))) {
            $fail('The :attribute must be a valid phone number: 7 to 15 digits, with an optional leading +.');
        }
    }
}
