@extends('layouts.admin')
@section('title', __('p9.title_meetings'))

@section('content')
@php
    $access = \Modules\AcademicCore\Support\CareAccess::class;
    $back = request()->getRequestUri();
    $kinds = collect(\Modules\AcademicCore\Models\StudentMeeting::KINDS)->mapWithKeys(fn ($k) => [$k => __('p9.kind_'.$k)])->all();
@endphp
@include('academiccore::students.care.lists._head', ['exportable' => true])

<x-ui.table :paginator="$items" :search="__('p9.search_meetings_ph')" trash :selectable="$access::can('delete', 'meetings')"
            :bulk="route('academic.care.meetings.bulk')" bulk-can="studentcare.delete"
            :empty="request()->boolean('trashed') ? null : (request('follow_up') === 'due' ? __('p9.no_followups_due') : __('p9.no_meetings_yet'))">
    <x-slot:filters>
        @if($student)<input type="hidden" name="student_id" value="{{ $student->id }}">@endif
        @include('academiccore::students.care.lists._year', ['years' => $years, 'yearId' => $yearId])
        <x-form.select name="kind" :options="$kinds" :value="request('kind')" :placeholder="__('p9.f_kind')" />
        <x-form.select name="follow_up" :options="['due' => __('p9.followups_due'), 'upcoming' => __('p9.followups_upcoming'), 'done' => __('p9.followups_done')]" :value="request('follow_up')" :placeholder="__('p9.f_follow_up_on')" />
        <x-form.input type="date" name="from" :value="is_string(request('from')) ? request('from') : ''" aria-label="{{ __('ui.from') }}" title="{{ __('ui.from') }}" />
        <x-form.input type="date" name="to" :value="is_string(request('to')) ? request('to') : ''" aria-label="{{ __('ui.to') }}" title="{{ __('ui.to') }}" />
    </x-slot:filters>
    <x-slot:toolbar>
        <a href="{{ request()->boolean('trashed') ? '#' : request()->fullUrlWithQuery(['follow_up' => request('follow_up') === 'due' ? null : 'due', 'trashed' => null, 'page' => null]) }}"
           class="btn btn-sm {{ request('follow_up') === 'due' ? '' : 'btn-ghost' }}">
            <i class="fa-solid fa-bell" aria-hidden="true"></i>{{ __('p9.followups_due') }}
            <span class="ui-badge {{ $dueCount > 0 ? 'is-danger' : 'is-muted' }}">{{ $dueCount }}</span>
        </a>
    </x-slot:toolbar>
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('p9.f_kind') }}</th>
        <th>{{ __('p9.f_summary') }}</th>
        <th>{{ __('p9.f_follow_up_on') }}</th>
        <th>{{ __('p9.recorded_by') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($items as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td>{{ $r->meeting_on?->format('d M Y') }}</td>
            <td>@include('academiccore::students.care.lists._student', ['s' => $r->student])</td>
            <td>
                {{ __('p9.kind_'.$r->kind) }}
                @if($r->is_confidential)<div><x-ui.badge tone="danger" :label="__('p9.confidential')" /></div>@endif
            </td>
            <td>{{ \Illuminate\Support\Str::limit($r->summary, 110) }}</td>
            <td>
                @if($r->follow_up_on)
                    {{ $r->follow_up_on->format('d M Y') }}
                    <div><x-ui.badge :tone="$r->follow_up_done ? 'success' : ($r->isFollowUpDue() ? 'danger' : 'warning')" :label="$r->follow_up_done ? __('p9.done') : ($r->isFollowUpDue() ? __('p9.overdue') : __('p9.pending'))" /></div>
                @else
                    —
                @endif
            </td>
            <td>{{ $r->recorder?->name ?? '—' }}</td>
            <td class="ui-actions-cell">
                @php($canDelete = $access::can('delete', 'meetings'))
                <x-ui.row-actions
                    :view="$access::view() ? route('academic.students.care.meetings.show', ['student' => $r->student_id, 'record' => $r->id, 'return' => $back]) : null"
                    :edit="$access::can('edit', 'meetings') ? route('academic.students.care.meetings.edit', ['student' => $r->student_id, 'record' => $r->id, 'return' => $back]) : null"
                    :delete="$canDelete ? route('academic.students.care.meetings.destroy', ['student' => $r->student_id, 'record' => $r->id, 'return' => $back]) : null"
                    :restore="$canDelete ? route('academic.care.meetings.restore', $r->id) : null"
                    :force="$canDelete ? route('academic.care.meetings.force', $r->id) : null"
                    :trashed="$r->trashed()" :name="$r->careLabel()">
                    @if(! $r->trashed() && $r->follow_up_on && $access::can('edit', 'meetings'))
                        <form method="POST" action="{{ route('academic.students.care.meetings.follow-up', ['student' => $r->student_id, 'record' => $r->id, 'return' => $back]) }}">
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
@endsection
