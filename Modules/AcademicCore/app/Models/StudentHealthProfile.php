<?php

namespace Modules\AcademicCore\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\AcademicCore\Models\Concerns\CareRecord;

/** One health profile per student: blood group, allergies, conditions, medication, doctor, insurance. */
class StudentHealthProfile extends Model
{
    use CareRecord;

    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    protected $fillable = [
        'student_id', 'blood_group', 'allergies', 'chronic_conditions', 'current_medications', 'disabilities',
        'doctor_name', 'doctor_phone', 'insurance_provider', 'insurance_policy_no', 'notes', 'recorded_by',
    ];

    public function careLoggableColumns(): array
    {
        return ['blood_group'];
    }

    public function careLabel(): string
    {
        return __('p9.health_profile');
    }

    /** The allergies as separate items (typed as a comma / semicolon / line separated list), for the red badges. */
    public function allergyList(): array
    {
        return self::splitList($this->allergies);
    }

    /** @return list<string> */
    public static function splitList(?string $text): array
    {
        $items = preg_split('/[,;\r\n]+/u', (string) $text) ?: [];

        return array_values(array_unique(array_filter(array_map('trim', $items), fn ($i) => $i !== '')));
    }
}
