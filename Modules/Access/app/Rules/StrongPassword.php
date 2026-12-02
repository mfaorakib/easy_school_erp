<?php

namespace Modules\Access\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Hash;

/**
 * The school's password policy (QA PW-1): at least 8 characters, a letter AND a digit, not one
 * of the passwords everybody tries first (12345678, password, qwerty...), not made of one
 * repeated character, and not the same as the password the account already has.
 *
 * "Not uncompromised" (a breach-list lookup) is deliberately NOT used: it needs an outbound
 * call to a third party on every password change, and a school server is often offline.
 */
class StrongPassword implements ValidationRule
{
    /** Lower-case; a candidate is compared case-insensitively and with trailing digits stripped as well. */
    private const COMMON = [
        '12345678', '123456789', '1234567890', '87654321', '11111111', '00000000', '12341234', '123123123',
        'password', 'password1', 'password12', 'password123', 'passw0rd', 'p@ssw0rd', 'p@ssword', 'admin123', 'admin1234',
        'qwertyui', 'qwerty123', 'qwertyuiop', 'asdfghjk', 'abcd1234', 'abc12345', 'iloveyou', 'welcome1', 'welcome123',
        'letmein1', 'changeme', 'changeme123', 'school123', 'easyschool', 'easyschool123', 'bangladesh', 'bangladesh1',
        '01234567', '1q2w3e4r', '1qaz2wsx', 'zaq12wsx', 'monkey123', 'dragon123', 'football1',
    ];

    /** @param  User|null  $user  the account whose password is being set — its CURRENT password is refused. */
    public function __construct(private readonly ?User $user = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = (string) $value;

        if (mb_strlen($value) < 8) {
            $fail(__('a11.password_short'));

            return;
        }

        if (mb_strlen($value) > 100) {
            $fail(__('a11.password_long'));

            return;
        }

        if (! preg_match('/\p{L}/u', $value) || ! preg_match('/\d/', $value)) {
            $fail(__('a11.password_mix'));

            return;
        }

        $plain = mb_strtolower($value);
        if (in_array($plain, self::COMMON, true) || in_array(rtrim($plain, '0123456789'), self::COMMON, true)
            || preg_match('/^(.)\1+$/u', $value)) {
            $fail(__('a11.password_common'));

            return;
        }

        if ($this->user && $this->user->getAuthPassword() && Hash::check($value, $this->user->getAuthPassword())) {
            $fail(__('a11.password_same'));
        }
    }
}
