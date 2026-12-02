{{--
    Student profile > Meetings & counselling. Takes $student. Confidential notes are left out (not masked) unless
    the viewer holds studentcare.confidential. Renders nothing without studentcare.view.
--}}
@php $access = \Modules\AcademicCore\Support\CareAccess::class; @endphp
@if($access::view())
@php
    $m = app(\Modules\AcademicCore\Services\StudentCareService::class)->meetingsPanel($student);
    $here = request()->getRequestUri();
    $canEdit = $access::can('edit', 'meetings');
@endphp
<x-ui.table :title="__('p9.title_meetings')" :empty="__('p9.no_meetings_yet')" id="care-meetings">
    <x-slot:toolbar>
        @if($m['followUps'] > 0)
            <a href="{{ route('academic.care.meetings.index', ['student_id' => $student->id, 'follow_up' => 'due']) }}" class="btn btn-sm btn-danger"><i class="fa-solid fa-bell" aria-hidden="true"></i>{{ __('p9.followups_due') }}: {{ $m['followUps'] }}</a>
        @endif
        @if($access::can('create', 'meetings'))
            <a href="{{ route('academic.students.care.meetings.create', [$student, 'return' => $here]) }}" class="btn btn-sm"><i class="fa-solid fa-plus" aria-hidden="true"></i>{{ __('ui.add') }}</a>
        @endif
        @if($m['meetingsTotal'] > 0)
            <a href="{{ route('academic.care.meetings.index', ['student_id' => $student->id]) }}" class="btn btn-sm btn-ghost">{{ __('p9.view_all', ['n' => $m['meetingsTotal']]) }}</a>
        @endif
    </x-slot:toolbar>
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('p9.f_kind') }}</th>
        <th>{{ __('p9.f_summary') }}</th>
        <th>{{ __('p9.f_follow_up_on') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($m['meetings'] as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td>{{ $r->meeting_on?->format('d M Y') }}<div class="ui-cell-sub">{{ $r->recorder?->name }}</div></td>
            <td>{{ __('p9.kind_'.$r->kind) }}@if($r->is_confidential)<div><x-ui.badge tone="danger" :label="__('p9.confidential')" /></div>@endif</td>
            <td>
                {{ \Illuminate\Support\Str::limit($r->summary, 140) }}
                @if($r->action_items)<div class="ui-cell-sub"><i class="fa-solid fa-list-check" aria-hidden="true"></i> {{ \Illuminate\Support\Str::limit($r->action_items, 100) }}</div>@endif
            </td>
            <td>
                @if($r->follow_up_on)
                    {{ $r->follow_up_on->format('d M Y') }}
                    <div><x-ui.badge :tone="$r->follow_up_done ? 'success' : ($r->isFollowUpDue() ? 'danger' : 'warning')" :label="$r->follow_up_done ? __('p9.done') : ($r->isFollowUpDue() ? __('p9.overdue') : __('p9.pending'))" /></div>
                @else
                    —
                @endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('academic.students.care.meetings.show', ['student' => $student, 'record' => $r->id, 'return' => $here])"
                    :edit="$canEdit ? route('academic.students.care.meetings.edit', ['student' => $student, 'record' => $r->id, 'return' => $here]) : null"
                    :delete="$access::can('delete', 'meetings') ? route('academic.students.care.meetings.destroy', ['student' => $student, 'record' => $r->id, 'return' => $here]) : null"
                    :name="$r->careLabel()">
                    @if($canEdit && $r->follow_up_on)
                        <form method="POST" action="{{ route('academic.students.care.meetings.follow-up', ['student' => $student, 'record' => $r->id, 'return' => $here]) }}">
                            @csrf
                            <button type="submit" class="ui-act is-extra" title="{{ $r->follow_up_done ? __('p9.reopen_followup') : __('p9.mark_followup_done') }}">
                                <i class="fa-solid {{ $r->follow_up_done ? 'fa-rotate-left' : 'fa-check' }}" aria-hidden="true"></i><span>{{ $r->follow_up_done ? __('p9.reopen_followup') : __('p9.mark_followup_done') }}</span>
                            </button>
                        </form>
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endif
