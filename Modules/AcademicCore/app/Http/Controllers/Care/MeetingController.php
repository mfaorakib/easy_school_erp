<?php

namespace Modules\AcademicCore\Http\Controllers\Care;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentMeeting;
use Modules\AcademicCore\Support\CareAccess;

/**
 * Parent meetings, counselling and reviews. A confidential note is invisible - in the list, the
 * detail page, the export, the trash and every count - to anyone without studentcare.confidential.
 */
class MeetingController extends CareController
{
    public const YEAR = true;

    public static function middleware(): array
    {
        return array_merge(parent::middleware(), [
            new Middleware('permission:studentcare.edit', only: ['followUp']),
        ]);
    }

    protected function model(): string
    {
        return StudentMeeting::class;
    }

    protected function key(): string
    {
        return 'meetings';
    }

    protected function dateColumn(): string
    {
        return 'meeting_on';
    }

    protected function searchColumns(): array
    {
        return ['attendees', 'summary', 'action_items', 'student.full_name', 'student.admission_no'];
    }

    protected function restrict(Builder $query): Builder
    {
        return $query->visibleTo(auth()->user());
    }

    protected function defaults(Student $student): array
    {
        return ['meeting_on' => today(), 'kind' => 'parent_meeting'];
    }

    protected function listData(Request $request): array
    {
        return [
            // The "follow-ups due" badge counts what THIS user may see - never a confidential note they can not open.
            'dueCount' => StudentMeeting::visibleTo(auth()->user())->followUpDue()->count(),
        ];
    }

    protected function applyFilters(Builder $query, Request $request): void
    {
        $query->when(in_array($request->query('kind'), StudentMeeting::KINDS, true), fn ($q) => $q->where('kind', $request->query('kind')));

        match ($request->query('follow_up')) {
            'due' => $query->followUpDue(),
            'upcoming' => $query->whereNotNull('follow_up_on')->where('follow_up_done', false)->whereDate('follow_up_on', '>', today()),
            'done' => $query->whereNotNull('follow_up_on')->where('follow_up_done', true),
            default => null,
        };

        if (CareAccess::confidential()) {
            $query->when($request->boolean('confidential'), fn ($q) => $q->where('is_confidential', true));
        }
    }

    protected function rules(Request $request, Student $student, ?Model $record): array
    {
        return [
            'meeting_on' => array_merge(['required', 'date', 'after:1990-01-01', 'before_or_equal:today'], $this->notBeforeBirth($student)),
            'kind' => ['required', 'in:'.implode(',', StudentMeeting::KINDS)],
            'attendees' => ['nullable', 'string', 'max:255'],
            'summary' => ['required', 'string', 'max:5000'],
            'action_items' => ['nullable', 'string', 'max:3000'],
            'follow_up_on' => ['nullable', 'date', 'after_or_equal:meeting_on', 'before:2100-01-01'],
            'follow_up_done' => ['boolean'],
            'is_confidential' => ['boolean'],
        ];
    }

    protected function attributesFor(Student $student, ?Model $record, array $data, Request $request): array
    {
        // Only a holder of studentcare.confidential can flag (or unflag) a note: anyone else keeps what is already there.
        $data['is_confidential'] = CareAccess::confidential()
            ? (bool) ($data['is_confidential'] ?? false)
            : (bool) ($record?->is_confidential ?? false);

        if (empty($data['follow_up_on'])) {
            $data['follow_up_on'] = null;
            $data['follow_up_done'] = false;
        }

        // A new follow-up date is a new reminder: it has not been announced yet.
        if ($record && $record->follow_up_on?->toDateString() !== ($data['follow_up_on'] ?? null)) {
            $data['follow_up_notified_at'] = null;
            $data['follow_up_done'] = false;
        }

        return $data;
    }

    /** Tick (or untick) a follow-up as done without opening the form. */
    public function followUp(Request $request, Student $student, $record): RedirectResponse
    {
        /** @var StudentMeeting $meeting */
        $meeting = $this->find($student, $record);
        abort_if($meeting->follow_up_on === null, 404);

        $meeting->update(['follow_up_done' => ! $meeting->follow_up_done]);

        return redirect()->to($this->returnTo($request, $student))
            ->with('status', __($meeting->follow_up_done ? 'p9.followup_marked_done' : 'p9.followup_reopened', ['name' => $meeting->careLabel()]));
    }

    protected function detail(Model $record): array
    {
        return [
            __('ui.student') => $record->student?->full_name,
            __('ui.date') => $record->meeting_on?->format('d M Y'),
            __('p9.f_kind') => __('p9.kind_'.$record->kind),
            __('p9.f_attendees') => $record->attendees,
            __('p9.f_summary') => $record->summary,
            __('p9.f_action_items') => $record->action_items,
            __('p9.f_follow_up_on') => $record->follow_up_on?->format('d M Y').($record->follow_up_on ? ' — '.($record->follow_up_done ? __('p9.done') : __('p9.pending')) : ''),
            __('p9.f_is_confidential') => $record->is_confidential ? __('p9.yes') : __('p9.no'),
            __('p9.recorded_by') => $record->recorder?->name,
        ];
    }

    protected function exportHeaders(): array
    {
        return [__('ui.date'), __('p9.adm_no'), __('ui.student'), __('p9.f_kind'), __('p9.f_attendees'), __('p9.f_summary'), __('p9.f_action_items'), __('p9.f_follow_up_on'), __('p9.follow_up_done'), __('p9.f_is_confidential'), __('p9.recorded_by')];
    }

    protected function exportRow(Model $record): array
    {
        return [
            $record->meeting_on?->format('Y-m-d'),
            $record->student?->admission_no,
            $record->student?->full_name,
            __('p9.kind_'.$record->kind),
            $record->attendees,
            $record->summary,
            $record->action_items,
            $record->follow_up_on?->format('Y-m-d'),
            $record->follow_up_on ? ($record->follow_up_done ? __('p9.yes') : __('p9.no')) : '',
            $record->is_confidential ? __('p9.yes') : __('p9.no'),
            $record->recorder?->name,
        ];
    }
}
