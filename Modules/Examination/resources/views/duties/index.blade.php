@extends('layouts.admin')
@section('title', __('p8.duty_log'))

@section('content')
<x-ui.page-head :title="__('p8.duty_log')" :subtitle="__('p8.duty_log_sub')">
    <a href="{{ route('exam.duties.board', array_filter(['exam_id' => request('exam_id'), 'date' => request('date')])) }}" class="btn btn-ghost"><i class="fa-solid fa-table-cells" aria-hidden="true"></i>{{ __('p8.duty_board') }}</a>
    @if(request('exam_id'))
        <a href="{{ route('exam.duties.roster', request('exam_id')) }}" class="btn btn-ghost" target="_blank"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('p8.duty_roster') }}</a>
    @endif
    @include('partials.export-menu', ['route' => 'exam.duties.export', 'params' => array_filter(request()->only(['exam_id', 'teacher_id', 'classroom_id', 'date', 'status', 'role', 'q']))])
    <x-ui.btn-add :href="route('exam.duties.create', array_filter(['exam_id' => request('exam_id')]))" :label="__('p8.add_duty')" can="examination.create" />
</x-ui.page-head>

<x-ui.table :paginator="$duties" search trash selectable :bulk="route('exam.duties.bulk')"
            :bulk-can="['examination.edit', 'examination.delete']" bulk-delete-can="examination.delete">
    <x-slot:filters>
        <x-form.select name="exam_id" :options="$exams" :value="request('exam_id')" :placeholder="__('p8.all_exams')" />
        <x-form.input type="date" name="date" :value="request('date')" :aria-label="__('ui.date')" />
        <x-form.select name="teacher_id" :options="$teachers" :value="request('teacher_id')" :placeholder="__('p8.all_teachers')" />
        <x-form.select name="classroom_id" :options="$rooms" :value="request('classroom_id')" :placeholder="__('p8.all_rooms')" />
        <x-form.select name="status" :options="$statuses" :value="request('status')" :placeholder="__('p8.all_statuses')" />
        <x-form.select name="role" :options="$roles" :value="request('role')" :placeholder="__('p8.all_roles')" />
    </x-slot:filters>

    {{-- Record what happened for the ticked rows (this is what the honorarium is raised on). --}}
    <x-slot:bulkActions>
        @unless(request()->boolean('trashed'))
            @can('examination.edit')
                <button class="btn btn-sm btn-success" type="submit" formaction="{{ route('exam.duties.bulkMark') }}" name="status" value="attended"
                        data-confirm="{{ __('p8.confirm_bulk_attended') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('p8.mark_attended') }}">
                    <i class="fa-solid fa-user-check" aria-hidden="true"></i>{{ __('p8.mark_attended') }}
                </button>
                <button class="btn btn-sm" type="submit" formaction="{{ route('exam.duties.bulkMark') }}" name="status" value="absent"
                        data-confirm="{{ __('p8.confirm_bulk_absent') }}" data-confirm-ok="{{ __('p8.mark_absent') }}">
                    <i class="fa-solid fa-user-xmark" aria-hidden="true"></i>{{ __('p8.mark_absent') }}
                </button>
            @endcan
        @endunless
    </x-slot:bulkActions>

    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.exam') }}</th>
        <th>{{ __('ui.room') }}</th>
        <th>{{ __('ui.staff') }}</th>
        <th>{{ __('ui.role') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($duties as $d)
        <x-ui.tr :loop="$loop" :row="$d">
            <td>
                <div class="ui-cell-title">{{ $d->duty_date?->format('d M Y') }}</div>
                <div class="ui-cell-sub">{{ $d->timeLabel() }}@if($d->shift) · {{ $d->shift }}@endif</div>
            </td>
            <td>{{ $d->exam?->name ?? '—' }}</td>
            <td>{{ $d->classroom?->room_no ?: '—' }}</td>
            <td>
                <div class="ui-cell-title">{{ $d->teacher?->full_name ?? '—' }}</div>
                <div class="ui-cell-sub">{{ $d->teacher?->staff_no }}</div>
            </td>
            <td>{{ __('p8.role_'.$d->role) }}</td>
            <td><x-ui.badge :status="$d->status" :label="__('p8.status_'.$d->status)" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('exam.duties.show', $d)" view-can="examination.view"
                    :edit="route('exam.duties.edit', $d)" edit-can="examination.edit"
                    :delete="route('exam.duties.destroy', $d)" delete-can="examination.delete"
                    :restore="route('exam.duties.restore', $d->id)"
                    :force="route('exam.duties.force', $d->id)"
                    :trashed="$d->trashed()" :name="($d->teacher?->full_name ?? '').' — '.$d->duty_date?->format('d M Y')">
                    @if(! $d->trashed())
                        @can('examination.edit')
                            @if($d->status !== 'attended' && $d->status !== 'cancelled')
                                <form method="POST" action="{{ route('exam.duties.mark', $d) }}">
                                    @csrf
                                    <input type="hidden" name="status" value="attended">
                                    <button type="submit" class="ui-act is-extra" title="{{ __('p8.mark_attended') }}" aria-label="{{ __('p8.mark_attended') }}"><i class="fa-solid fa-user-check" aria-hidden="true"></i><span>{{ __('p8.mark_attended') }}</span></button>
                                </form>
                            @endif
                            @if($d->status === 'assigned' || $d->status === 'attended')
                                <form method="POST" action="{{ route('exam.duties.mark', $d) }}" data-confirm="{{ __('p8.confirm_absent') }}" data-confirm-ok="{{ __('p8.mark_absent') }}">
                                    @csrf
                                    <input type="hidden" name="status" value="absent">
                                    <button type="submit" class="ui-act is-extra" title="{{ __('p8.mark_absent') }}" aria-label="{{ __('p8.mark_absent') }}"><i class="fa-solid fa-user-xmark" aria-hidden="true"></i><span>{{ __('p8.mark_absent') }}</span></button>
                                </form>
                            @endif
                        @endcan
                        <a href="{{ route('exam.duties.slip', ['teacher' => $d->teacher_id, 'exam_id' => $d->exam_id]) }}" class="ui-act is-extra" target="_blank" title="{{ __('p8.duty_slip') }}" aria-label="{{ __('p8.duty_slip') }}"><i class="fa-solid fa-print" aria-hidden="true"></i><span>{{ __('p8.duty_slip') }}</span></a>
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
