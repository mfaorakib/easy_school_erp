<?php

namespace Modules\AcademicCore\Http\Controllers\Care;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Validator;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentActivity;

/** Clubs, sports, competitions, cultural activities, volunteering and awards. */
class ActivityController extends CareController
{
    public const YEAR = true;

    protected function model(): string
    {
        return StudentActivity::class;
    }

    protected function key(): string
    {
        return 'activities';
    }

    protected function dateColumn(): string
    {
        return 'activity_date';
    }

    protected function searchColumns(): array
    {
        return ['title', 'position', 'organiser', 'notes', 'student.full_name', 'student.admission_no'];
    }

    protected function defaults(Student $student): array
    {
        return ['activity_date' => today(), 'kind' => 'club'];
    }

    protected function formData(Student $student, Model $record): array
    {
        return ['certificates' => $this->care()->certificateLogsFor($student)];
    }

    protected function applyFilters(Builder $query, Request $request): void
    {
        $query->when(in_array($request->query('kind'), StudentActivity::KINDS, true), fn ($q) => $q->where('kind', $request->query('kind')))
            ->when(in_array($request->query('level'), StudentActivity::LEVELS, true), fn ($q) => $q->where('level', $request->query('level')));
    }

    protected function rules(Request $request, Student $student, ?Model $record): array
    {
        return [
            'kind' => ['required', 'in:'.implode(',', StudentActivity::KINDS)],
            'title' => ['required', 'string', 'max:150'],
            'level' => ['nullable', 'in:'.implode(',', StudentActivity::LEVELS)],
            'position' => ['nullable', 'string', 'max:100'],
            'activity_date' => array_merge(['required', 'date', 'after:1990-01-01', 'before_or_equal:today'], $this->notBeforeBirth($student)),
            'end_date' => ['nullable', 'date', 'after_or_equal:activity_date', 'before:2100-01-01'],
            'organiser' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'certificate_log_id' => ['nullable', 'integer'],
        ];
    }

    /** The linked certificate must be one that was really issued to THIS student. */
    protected function afterValidation(Validator $validator, Request $request, Student $student, ?Model $record): void
    {
        $validator->after(function (Validator $v) use ($request, $student) {
            if ($v->errors()->has('certificate_log_id') || ! $request->filled('certificate_log_id')) {
                return;
            }

            if (! $this->care()->certificateCoversStudent((int) $request->input('certificate_log_id'), $student)) {
                $v->errors()->add('certificate_log_id', __('p9.certificate_not_issued_to_student'));
            }
        });
    }

    protected function attributesFor(Student $student, ?Model $record, array $data, Request $request): array
    {
        $data['certificate_log_id'] = ! empty($data['certificate_log_id']) ? (int) $data['certificate_log_id'] : null;

        return $data;
    }

    protected function detail(Model $record): array
    {
        return [
            __('ui.student') => $record->student?->full_name,
            __('p9.f_kind') => __('p9.akind_'.$record->kind),
            __('p9.f_title') => $record->title,
            __('p9.f_level') => $record->level ? __('p9.level_'.$record->level) : null,
            __('p9.f_position') => $record->position,
            __('ui.date') => $record->activity_date?->format('d M Y').($record->end_date ? ' → '.$record->end_date->format('d M Y') : ''),
            __('p9.f_organiser') => $record->organiser,
            __('p9.certificate') => $record->certificate_log_id ? '#'.$record->certificate_log_id : null,
            __('ui.notes') => $record->notes,
            __('p9.recorded_by') => $record->recorder?->name,
        ];
    }

    protected function exportHeaders(): array
    {
        return [__('ui.date'), __('p9.adm_no'), __('ui.student'), __('p9.f_kind'), __('p9.f_title'), __('p9.f_level'), __('p9.f_position'), __('p9.f_organiser'), __('p9.certificate')];
    }

    protected function exportRow(Model $record): array
    {
        return [
            $record->activity_date?->format('Y-m-d'),
            $record->student?->admission_no,
            $record->student?->full_name,
            __('p9.akind_'.$record->kind),
            $record->title,
            $record->level ? __('p9.level_'.$record->level) : '',
            $record->position,
            $record->organiser,
            $record->certificate_log_id ? __('p9.yes') : __('p9.no'),
        ];
    }
}
