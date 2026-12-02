<?php

namespace Modules\AcademicCore\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\AcademicCore\Models\Concerns\CareRecord;

/** A height / weight reading on one date. The history is what shows a child's growth. */
class StudentMeasurement extends Model
{
    use CareRecord;

    public const MIN_HEIGHT = 30;

    public const MAX_HEIGHT = 250;

    public const MIN_WEIGHT = 2;

    public const MAX_WEIGHT = 250;

    /** A reading whose height and weight give a BMI outside this is a typo (e.g. 30 cm and 250 kg). */
    public const MIN_BMI = 5;

    public const MAX_BMI = 80;

    protected $fillable = ['student_id', 'measured_on', 'height_cm', 'weight_kg', 'bmi', 'notes', 'recorded_by'];

    protected $casts = ['measured_on' => 'date', 'height_cm' => 'decimal:1', 'weight_kg' => 'decimal:1', 'bmi' => 'decimal:1'];

    protected static function booted(): void
    {
        // BMI is always derived, never typed: it can not disagree with the height and weight beside it.
        static::saving(function (self $m) {
            $m->bmi = self::bmiFor($m->height_cm, $m->weight_kg);
        });
    }

    /** Weight (kg) / height (m) squared, to one decimal; null unless both are known. Not capped: used to catch typos. */
    public static function rawBmi(mixed $heightCm, mixed $weightKg): ?float
    {
        $h = (float) $heightCm;
        $w = (float) $weightKg;

        if ($h <= 0 || $w <= 0) {
            return null;
        }

        return round($w / (($h / 100) ** 2), 1);
    }

    /** The BMI to store: the raw value, or null when it would not fit the column (such a reading is refused by the form anyway). */
    public static function bmiFor(mixed $heightCm, mixed $weightKg): ?float
    {
        $bmi = self::rawBmi($heightCm, $weightKg);

        return $bmi !== null && $bmi > 999.9 ? null : $bmi;
    }

    public function careLoggableColumns(): array
    {
        return ['measured_on', 'height_cm', 'weight_kg', 'bmi'];
    }

    public function careLabel(): string
    {
        return $this->measured_on?->format('d M Y') ?? '';
    }
}
