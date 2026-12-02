@extends('layouts.admin')
@section('title', __('a7.sell_items'))

@section('content')
<x-ui.page-head :title="$sell->exists ? __('ui.edit').' — '.$sell->voucher_no : __('a7.sell_items')" :back="route('inventory.sell.index')" />

@if($sell->exists)
    <x-ui.detail>
        <div><dt>{{ __('a7.item') }}</dt><dd>{{ $sell->item?->name ?? '—' }}</dd></div>
        <div><dt>{{ __('ui.quantity') }}</dt><dd>{{ $sell->quantity }}</dd></div>
        <div><dt>{{ __('a7.unit_price') }}</dt><dd>{{ number_format((float) $sell->unit_price, 2) }}</dd></div>
        <div><dt>{{ __('ui.date') }}</dt><dd>{{ $sell->sold_on?->format('d M Y') }}</dd></div>
    </x-ui.detail>
@endif

<x-form :action="$sell->exists ? route('inventory.sell.update', $sell) : route('inventory.sell.store')"
        :method="$sell->exists ? 'PUT' : 'POST'" :model="$sell" :cancel="route('inventory.sell.index')"
        :submit="$sell->exists ? null : __('ui.sell')">
    @if($sell->exists)
        <x-form.section :title="__('a7.editable_details')" :description="__('a7.ledger_locked_hint')" />
    @else
        <x-form.select name="item_id" :label="__('a7.item')" :options="$items" required col="6" />
        <x-form.input name="quantity" :label="__('ui.quantity')" type="number" min="1" max="1000000" step="1" required col="2" />
        <x-form.input name="unit_price" :label="__('a7.unit_price')" type="number" min="0.01" max="9999999.99" step="0.01" required col="2" />
        <x-form.input name="sold_on" :label="__('a7.sold_on')" type="date" min="2000-01-01" :max="now()->toDateString()" required col="2" />
    @endif
    <x-form.select name="sold_to" :label="__('a7.sold_to')" :options="$users" col="4" :hint="__('a7.walk_in_hint')" />
    <x-form.input name="buyer_name" :label="__('a7.walk_in_name')" maxlength="150" col="4" />
    <x-form.input name="buyer_contact" :label="__('a7.walk_in_contact')" type="tel" inputmode="tel" maxlength="40" col="4" :hint="__('a7.phone_hint')" />
    <x-form.select name="item_store_id" :label="__('a7.store')" :options="$stores" col="6" />
    <x-form.input name="note" :label="__('ui.notes')" maxlength="255" col="6" />
</x-form>
@endsection
