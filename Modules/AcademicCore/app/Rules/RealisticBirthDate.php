<?php

namespace Modules\AcademicCore\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Carbon;

/**
 * A student's date of birth must give a believable age. Only "not in the future"
 * was checked, so a 1-year-old and a 126-year-old were both admitted to Class 6.
 */
class RealisticBirthDate implements ValidationRule
{
    public const MIN_AGE = 2;

    public const MAX_AGE = 40;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $dob = Carbon::parse((string) $value)->startOfDay();
        } catch (\Throwable) {
            return; // the `date` rule reports an unreadable value
        }

        $today = Carbon::today();

        if ($dob->gt($today->copy()->subYears(self::MIN_AGE)) || $dob->lt($today->copy()->subYears(self::MAX_AGE))) {
            $fail(__('a1.dob_unrealistic', ['min' => self::MIN_AGE, 'max' => self::MAX_AGE]));
        }
    }
}
