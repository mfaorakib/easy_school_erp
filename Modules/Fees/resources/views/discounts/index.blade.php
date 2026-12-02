@extends('layouts.admin')
@section('title', __('ui.fee_discounts'))

@section('content')
<x-ui.page-head :title="__('ui.fee_discounts')">
    <x-ui.btn-add :href="route('fees.discounts.create')" can="fees.masters.create" />
</x-ui.page-head>

<x-ui.table :paginator="$discounts" search trash selectable
            :bulk="route('fees.discounts.bulk')" bulk-can="fees.masters.delete">
    <x-slot:filters>
        <x-form.select name="amount_type" :options="['percentage' => __('a4.percentage'), 'fixed' => __('a4.fixed')]"
                       :value="request('amount_type')" :placeholder="__('a4.all_types')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a4.code') }}</th>
        <th>{{ __('a4.type') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($discounts as $d)
        <x-ui.tr :loop="$loop" :row="$d">
            <td><div class="ui-cell-title">{{ $d->name }}</div></td>
            <td>{{ $d->code ?: '—' }}</td>
            <td><x-ui.badge tone="info" :label="$d->amount_type === 'percentage' ? __('a4.percentage') : __('a4.fixed')" /></td>
            <td class="col-num">{{ $d->amount_type === 'percentage' ? rtrim(rtrim(number_format((float) $d->amount, 2), '0'), '.').'%' : number_format((float) $d->amount, 2) }}</td>
            <td><x-ui.badge :status="$d->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('fees.discounts.show', $d)" view-can="fees.masters.view"
                    :edit="route('fees.discounts.edit', $d)" edit-can="fees.masters.edit"
                    :delete="route('fees.discounts.destroy', $d)" delete-can="fees.masters.delete"
                    :restore="route('fees.discounts.restore', $d->id)"
                    :force="route('fees.discounts.force', $d->id)"
                    :trashed="$d->trashed()" :name="$d->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
