<?php

namespace Modules\AcademicCore\Http\Controllers\Care;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentHealthVisit;

/** Visits to the nurse / sick room: complaint, action taken, sent home, guardian informed. */
class HealthVisitController extends CareController
{
    public const SAFETY = true;

    public const YEAR = true;

    protected function model(): string
    {
        return StudentHealthVisit::class;
    }

    protected function key(): string
    {
        return 'visits';
    }

    protected function dateColumn(): string
    {
        return 'visited_on';
    }

    protected function searchColumns(): array
    {
        return ['complaint', 'action_taken', 'student.full_name', 'student.admission_no'];
    }

    protected function defaults(Student $student): array
    {
        return ['visited_on' => today(), 'guardian_informed' => false];
    }

    protected function rules(Request $request, Student $student, ?Model $record): array
    {
        return [
            'visited_on' => array_merge(['required', 'date', 'after:1990-01-01', 'before_or_equal:today'], $this->notBeforeBirth($student)),
            'visit_time' => ['nullable', 'date_format:H:i'],
            'complaint' => ['required', 'string', 'max:255'],
            'action_taken' => ['nullable', 'string', 'max:2000'],
            'sent_home' => ['boolean'],
            'guardian_informed' => ['boolean'],
        ];
    }

    protected function applyFilters(Builder $query, Request $request): void
    {
        $query->when(in_array($request->query('sent_home'), ['0', '1'], true), fn ($q) => $q->where('sent_home', $request->query('sent_home') === '1'));
    }

    protected function detail(Model $record): array
    {
        return [
            __('ui.student') => $record->student?->full_name,
            __('ui.date') => $record->visited_on?->format('d M Y').($record->visit_time ? ' '.substr($record->visit_time, 0, 5) : ''),
            __('p9.f_complaint') => $record->complaint,
            __('p9.f_action_taken') => $record->action_taken,
            __('p9.f_sent_home') => $record->sent_home ? __('p9.yes') : __('p9.no'),
            __('p9.f_guardian_informed') => $record->guardian_informed ? __('p9.yes') : __('p9.no'),
            __('p9.recorded_by') => $record->recorder?->name,
        ];
    }

    protected function exportHeaders(): array
    {
        return [__('ui.date'), __('p9.f_time'), __('p9.adm_no'), __('ui.student'), __('p9.f_complaint'), __('p9.f_action_taken'), __('p9.f_sent_home'), __('p9.f_guardian_informed'), __('p9.recorded_by')];
    }

    protected function exportRow(Model $record): array
    {
        return [
            $record->visited_on?->format('Y-m-d'),
            $record->visit_time ? substr($record->visit_time, 0, 5) : '',
            $record->student?->admission_no,
            $record->student?->full_name,
            $record->complaint,
            $record->action_taken,
            $record->sent_home ? __('p9.yes') : __('p9.no'),
            $record->guardian_informed ? __('p9.yes') : __('p9.no'),
            $record->recorder?->name,
        ];
    }
}
