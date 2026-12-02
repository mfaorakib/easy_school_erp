<?php

namespace Modules\AcademicCore\Http\Controllers\Care;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentContact;
use Modules\AcademicCore\Models\StudentPickupLog;

/** The pickup register: who collected a student early, when and why. */
class PickupController extends CareController
{
    public const SAFETY = true;

    protected function model(): string
    {
        return StudentPickupLog::class;
    }

    protected function key(): string
    {
        return 'pickups';
    }

    protected function dateColumn(): string
    {
        return 'picked_up_at';
    }

    protected function with(): array
    {
        return ['student:id,full_name,admission_no', 'recorder:id,name'];
    }

    protected function searchColumns(): array
    {
        return ['picked_up_by', 'reason', 'student.full_name', 'student.admission_no'];
    }

    protected function defaults(Student $student): array
    {
        return ['picked_up_at' => now()];
    }

    /** The people on the student's authorised list, for the "who collected" select. */
    protected function formData(Student $student, Model $record): array
    {
        return [
            'contacts' => $this->care()->pickupPersons($student)
                ->mapWithKeys(fn ($c) => [$c->id => $c->name.' ('.$c->relation.') — '.$c->phone])->all(),
        ];
    }

    protected function applyFilters(Builder $query, Request $request): void
    {
        // ?unlisted=1: collected by someone who was NOT on the authorised list.
        $query->when($request->boolean('unlisted'), fn ($q) => $q->where('was_authorised', false));
    }

    protected function rules(Request $request, Student $student, ?Model $record): array
    {
        return [
            'picked_up_at' => array_merge(['required', 'date', 'after:1990-01-01', 'before_or_equal:now'], $this->notBeforeBirth($student)),
            'student_contact_id' => ['nullable', 'integer', Rule::exists('student_contacts', 'id')->where('student_id', $student->id)->whereNull('deleted_at')],
            'picked_up_by' => ['nullable', 'string', 'max:120', 'required_without:student_contact_id'],
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** A contact that is only an emergency number (not "may collect") can not be recorded as the person who collected. */
    protected function afterValidation(Validator $validator, Request $request, Student $student, ?Model $record): void
    {
        $validator->after(function (Validator $v) use ($request, $student) {
            if ($v->errors()->has('student_contact_id') || ! $request->filled('student_contact_id')) {
                return;
            }

            $allowed = StudentContact::where('student_id', $student->id)->whereKey($request->input('student_contact_id'))->where('can_pickup', true)->exists();

            if (! $allowed) {
                $v->errors()->add('student_contact_id', __('p9.not_allowed_to_pick_up'));
            }
        });
    }

    protected function attributesFor(Student $student, ?Model $record, array $data, Request $request): array
    {
        if (! empty($data['student_contact_id'])) {
            $contact = StudentContact::where('student_id', $student->id)->find($data['student_contact_id']);
            $data['picked_up_by'] = $contact?->name ?? ($data['picked_up_by'] ?? '');
            $data['was_authorised'] = true;
        } else {
            $data['student_contact_id'] = null;
            $data['was_authorised'] = false;
        }

        return $data;
    }

    protected function detail(Model $record): array
    {
        return [
            __('ui.student') => $record->student?->full_name,
            __('p9.f_picked_up_at') => $record->picked_up_at?->format('d M Y H:i'),
            __('p9.f_picked_up_by') => $record->picked_up_by,
            __('p9.authorised') => $record->was_authorised ? __('p9.yes') : __('p9.no_unlisted'),
            __('p9.f_reason') => $record->reason,
            __('ui.notes') => $record->notes,
            __('p9.recorded_by') => $record->recorder?->name,
        ];
    }
}
