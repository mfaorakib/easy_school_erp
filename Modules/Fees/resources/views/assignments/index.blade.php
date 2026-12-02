@extends('layouts.admin')
@section('title', __('a4.all_assignments'))

@section('content')
<x-ui.page-head :title="__('a4.all_assignments')" :back="route('fees.assign.index')">
    @can('fees.collect')
        <a href="{{ route('fees.assign.index') }}" class="btn"><i class="fa-solid fa-user-plus" aria-hidden="true"></i>{{ __('ui.fee_assign') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.table :paginator="$assignments" search trash selectable
            :bulk="route('fees.assignments.bulk')" bulk-can="fees.collect">
    <x-slot:filters>
        <x-form.select name="fee_master_id" :options="$masters" :value="request('fee_master_id')" :placeholder="__('a4.fee').': '.__('ui.all')" />
        <x-form.select name="status" :options="['unpaid' => __('a4.st_unpaid'), 'partial' => __('a4.st_partial'), 'paid' => __('a4.st_paid')]"
                       :value="request('status')" :placeholder="__('ui.status').': '.__('ui.all')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('a4.fee') }}</th>
        <th class="col-num">{{ __('a4.net') }}</th>
        <th class="col-num">{{ __('ui.paid') }}</th>
        <th class="col-num">{{ __('ui.due') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($assignments as $a)
        @php($b = $balances[$a->id] ?? null)
        <x-ui.tr :loop="$loop" :row="$a">
            <td><div class="ui-cell-title">{{ $a->student?->full_name ?? '—' }}</div><div class="ui-cell-sub">{{ $a->student?->admission_no }}</div></td>
            <td><div class="ui-cell-title">{{ $a->master?->type?->name ?? '—' }}</div><div class="ui-cell-sub">{{ $a->master?->group?->name ?? '—' }}</div></td>
            <td class="col-num">{{ $b ? number_format($b['net'], 2) : '—' }}</td>
            <td class="col-num">{{ $b ? number_format($b['settled'], 2) : '—' }}</td>
            <td class="col-num"><strong>{{ $b ? number_format($b['due'], 2) : '—' }}</strong></td>
            <td><x-ui.badge :status="$a->status" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('fees.collect.index', ['student_id' => $a->student_id])" view-can="fees.view"
                    :delete="route('fees.assignments.destroy', $a)" delete-can="fees.collect"
                    :restore="route('fees.assignments.restore', $a->id)"
                    :force="route('fees.assignments.force', $a->id)"
                    :trashed="$a->trashed()" :name="($a->student?->full_name ?? '').' — '.($a->master?->type?->name ?? '')" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
