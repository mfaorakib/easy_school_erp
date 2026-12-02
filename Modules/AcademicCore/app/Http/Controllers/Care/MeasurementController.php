<?php

namespace Modules\AcademicCore\Http\Controllers\Care;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Validator;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentMeasurement;

/** Height / weight readings over time. BMI is computed, never typed. */
class MeasurementController extends CareController
{
    public const SAFETY = true;

    protected function model(): string
    {
        return StudentMeasurement::class;
    }

    protected function key(): string
    {
        return 'measurements';
    }

    protected function dateColumn(): string
    {
        return 'measured_on';
    }

    protected function searchColumns(): array
    {
        return ['notes', 'student.full_name', 'student.admission_no'];
    }

    protected function defaults(Student $student): array
    {
        return ['measured_on' => today()];
    }

    protected function rules(Request $request, Student $student, ?Model $record): array
    {
        return [
            'measured_on' => array_merge(['required', 'date', 'after:1990-01-01', 'before_or_equal:today'], $this->notBeforeBirth($student)),
            'height_cm' => ['nullable', 'numeric', 'between:'.StudentMeasurement::MIN_HEIGHT.','.StudentMeasurement::MAX_HEIGHT, 'required_without:weight_kg', 'decimal:0,1'],
            'weight_kg' => ['nullable', 'numeric', 'between:'.StudentMeasurement::MIN_WEIGHT.','.StudentMeasurement::MAX_WEIGHT, 'required_without:height_cm', 'decimal:0,1'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** A height and a weight that are each possible but give an impossible BMI are a typo in one of them. */
    protected function afterValidation(Validator $validator, Request $request, Student $student, ?Model $record): void
    {
        $validator->after(function (Validator $v) use ($request) {
            if ($v->errors()->hasAny(['height_cm', 'weight_kg'])) {
                return;
            }

            $bmi = StudentMeasurement::rawBmi($request->input('height_cm'), $request->input('weight_kg'));

            if ($bmi !== null && ($bmi < StudentMeasurement::MIN_BMI || $bmi > StudentMeasurement::MAX_BMI)) {
                $v->errors()->add('weight_kg', __('p9.bmi_implausible', ['bmi' => $bmi]));
            }
        });
    }

    protected function detail(Model $record): array
    {
        return [
            __('ui.student') => $record->student?->full_name,
            __('p9.f_measured_on') => $record->measured_on?->format('d M Y'),
            __('p9.f_height_cm') => $record->height_cm !== null ? $record->height_cm.' cm' : null,
            __('p9.f_weight_kg') => $record->weight_kg !== null ? $record->weight_kg.' kg' : null,
            __('p9.bmi') => $record->bmi,
            __('ui.notes') => $record->notes,
            __('p9.recorded_by') => $record->recorder?->name,
        ];
    }
}
