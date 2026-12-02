@extends('layouts.admin')
@section('title', __('a7.receive_stock'))

@section('content')
<x-ui.page-head :title="$receive->exists ? __('ui.edit').' — '.$receive->voucher_no : __('a7.receive_stock')" :back="route('inventory.receive.index')" />

@if($receive->exists)
    <x-ui.detail>
        <div><dt>{{ __('a7.item') }}</dt><dd>{{ $receive->item?->name ?? '—' }}</dd></div>
        <div><dt>{{ __('ui.quantity') }}</dt><dd>{{ $receive->quantity }}</dd></div>
        <div><dt>{{ __('a7.unit_price') }}</dt><dd>{{ number_format((float) $receive->unit_price, 2) }}</dd></div>
        <div><dt>{{ __('ui.date') }}</dt><dd>{{ $receive->received_on?->format('d M Y') }}</dd></div>
    </x-ui.detail>
@endif

<x-form :action="$receive->exists ? route('inventory.receive.update', $receive) : route('inventory.receive.store')"
        :method="$receive->exists ? 'PUT' : 'POST'" :model="$receive" :cancel="route('inventory.receive.index')">
    @if($receive->exists)
        <x-form.section :title="__('a7.editable_details')" :description="__('a7.ledger_locked_hint')" />
    @endif
    @unless($receive->exists)
        <x-form.select name="item_id" :label="__('a7.item')" :options="$items" required col="6" />
        <x-form.input name="quantity" :label="__('ui.quantity')" type="number" min="1" max="1000000" step="1" required col="3" />
        <x-form.input name="unit_price" :label="__('a7.unit_price')" type="number" min="0" max="9999999.99" step="0.01" col="3" />
        <x-form.input name="received_on" :label="__('a7.received_on')" type="date" min="2000-01-01" :max="now()->toDateString()" required col="4" :hint="__('a7.date_not_future')" />
    @endunless
    <x-form.select name="item_store_id" :label="__('a7.store')" :options="$stores" col="4" />
    <x-form.select name="supplier_id" :label="__('ui.supplier')" :options="$suppliers" col="4" />
    <x-form.input name="note" :label="__('ui.notes')" maxlength="255" />
</x-form>
@endsection
