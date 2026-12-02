<?php

namespace Modules\AcademicCore\Http\Controllers\Care;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentVaccination;

/** A student's vaccination history. Lives on the health tab; its full list is reachable from there. */
class VaccinationController extends CareController
{
    public const SAFETY = true;

    protected function model(): string
    {
        return StudentVaccination::class;
    }

    protected function key(): string
    {
        return 'vaccinations';
    }

    protected function dateColumn(): string
    {
        return 'given_on';
    }

    protected function searchColumns(): array
    {
        return ['vaccine', 'student.full_name', 'student.admission_no'];
    }

    protected function defaults(Student $student): array
    {
        return ['given_on' => today()];
    }

    protected function rules(Request $request, Student $student, ?Model $record): array
    {
        return [
            'vaccine' => ['required', 'string', 'max:120'],
            'dose_no' => ['nullable', 'integer', 'min:1', 'max:20'],
            // Given on a real day: not in the future and not before the child was born.
            'given_on' => array_merge(['required', 'date', 'after:1990-01-01', 'before_or_equal:today'], $this->notBeforeBirth($student)),
            'next_due_on' => ['nullable', 'date', 'after_or_equal:given_on', 'before:2100-01-01'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function applyFilters(Builder $query, Request $request): void
    {
        // "Next dose due": today or overdue.
        $query->when($request->boolean('due'), fn ($q) => $q->whereNotNull('next_due_on')->whereDate('next_due_on', '<=', today()));
    }

    protected function detail(Model $record): array
    {
        return [
            __('ui.student') => $record->student?->full_name,
            __('p9.f_vaccine') => $record->vaccine,
            __('p9.f_dose_no') => $record->dose_no,
            __('p9.f_given_on') => $record->given_on?->format('d M Y'),
            __('p9.f_next_due_on') => $record->next_due_on?->format('d M Y'),
            __('ui.notes') => $record->notes,
            __('p9.recorded_by') => $record->recorder?->name,
        ];
    }
}
