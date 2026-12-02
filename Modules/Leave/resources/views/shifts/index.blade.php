@extends('layouts.admin')
@section('title', __('ui.shifts'))

@section('content')
<x-ui.page-head :title="__('ui.shifts')">
    <a href="{{ route('leave.shifts.assign') }}" class="btn btn-ghost"><i class="fa-solid fa-user-clock" aria-hidden="true"></i>{{ __('ui.assign_shifts') }}</a>
    <x-ui.btn-add :href="route('leave.shifts.create')" can="leave.shifts.manage" />
</x-ui.page-head>

<x-ui.table :paginator="$shifts" search trash selectable :bulk="route('leave.shifts.bulk')" bulk-can="leave.shifts.manage">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a2.time') }}</th>
        <th class="col-num">{{ __('ui.staff') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($shifts as $s)
        <x-ui.tr :loop="$loop" :row="$s">
            <td><div class="ui-cell-title">{{ $s->name }}</div></td>
            <td>{{ $s->timeLabel() }}</td>
            <td class="col-num">{{ $staffCounts[$s->id] ?? 0 }}</td>
            <td><x-ui.badge :status="$s->is_active ? 'active' : 'inactive'" :label="$s->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('leave.shifts.show', $s)" view-can="leave.shifts.manage"
                    :edit="route('leave.shifts.edit', $s)" edit-can="leave.shifts.manage"
                    :delete="route('leave.shifts.destroy', $s)" delete-can="leave.shifts.manage"
                    :restore="route('leave.shifts.restore', $s->id)"
                    :force="route('leave.shifts.force', $s->id)"
                    :trashed="$s->trashed()" :name="$s->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
