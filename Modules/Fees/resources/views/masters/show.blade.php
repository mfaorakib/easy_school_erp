@extends('layouts.admin')
@section('title', __('ui.fee_masters'))

@section('content')
<x-ui.page-head :title="($master->type?->name ?? '—').' · '.($master->group?->name ?? '—')" :subtitle="__('ui.fee_masters')" :back="route('fees.masters.index')">
    @can('fees.collect')
        <a href="{{ route('fees.assign.index') }}" class="btn btn-ghost"><i class="fa-solid fa-user-plus" aria-hidden="true"></i>{{ __('ui.fee_assign') }}</a>
    @endcan
    @can('fees.masters.edit')
        <a href="{{ route('fees.masters.edit', $master) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('a4.group') => $master->group?->name,
    __('a4.type') => $master->type?->name,
    __('ui.classes') => $master->schoolClass?->name ?? __('a4.any_class'),
    __('ui.amount') => number_format((float) $master->amount, 2),
    __('a4.due_date') => $master->due_date?->format('d M Y'),
] + ($autoLateFine ? [
    __('a4.late_fine') => $master->fine_type === 'none' ? __('a4.fine_none') : ($master->fine_type === 'percentage' ? rtrim(rtrim(number_format((float) $master->fine_value, 2), '0'), '.').'%' : number_format((float) $master->fine_value, 2)),
] : [])" />

<x-ui.table :paginator="$assignments" :title="__('a4.assigned_students')" :per-page="false">
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($assignments as $a)
        <x-ui.tr :loop="$loop" :row="$a">
            <td><div class="ui-cell-title">{{ $a->student?->full_name ?? '—' }}</div><div class="ui-cell-sub">{{ $a->student?->admission_no }}</div></td>
            <td><x-ui.badge :status="$a->status" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('fees.collect.index', ['student_id' => $a->student_id])" view-can="fees.view"
                                  :delete="route('fees.assignments.destroy', $a)" delete-can="fees.collect" :name="$a->student?->full_name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
