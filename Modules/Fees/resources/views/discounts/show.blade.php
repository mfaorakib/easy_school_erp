@extends('layouts.admin')
@section('title', __('ui.fee_discounts'))

@section('content')
<x-ui.page-head :title="$discount->name" :subtitle="__('ui.fee_discounts')" :back="route('fees.discounts.index')">
    @can('fees.masters.edit')
        <a href="{{ route('fees.discounts.edit', $discount) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $discount->name,
    __('a4.code') => $discount->code,
    __('a4.type') => $discount->amount_type === 'percentage' ? __('a4.percentage') : __('a4.fixed'),
    __('ui.amount') => $discount->amount_type === 'percentage' ? rtrim(rtrim(number_format((float) $discount->amount, 2), '0'), '.').'%' : number_format((float) $discount->amount, 2),
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$discount->is_active ? 'active' : 'inactive'" /></dd></div>
</x-ui.detail>

<x-ui.table :paginator="$applied" :title="__('a4.applied_to')" :per-page="false">
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('a4.fee') }}</th>
        <th>{{ __('ui.reason') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($applied as $a)
        <x-ui.tr :loop="$loop" :row="$a">
            <td>{{ $a->student?->full_name ?? '—' }}</td>
            <td>{{ $a->master?->type?->name ?? '—' }}</td>
            <td>
                {{ $a->pivot->reason ?: '—' }}
                @if($a->pivot->reference_name)<div class="ui-cell-sub">{{ __('p12.reference_short') }}: {{ $a->pivot->reference_name }}</div>@endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('fees.collect.index', ['student_id' => $a->student_id])" view-can="fees.view" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
