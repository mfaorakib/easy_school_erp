@extends('layouts.admin')
@section('title', __('a7.sell_items'))

@section('content')
<x-ui.page-head :title="$sell->voucher_no ?: '#'.$sell->id" :subtitle="__('a7.sell_items')" :back="route('inventory.sell.index')">
    <a href="{{ route('inventory.sell.voucher', $sell) }}" target="_blank" rel="noopener" class="btn btn-ghost"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('a7.voucher') }}</a>
    @can('inventory.edit')
        <a href="{{ route('inventory.sell.edit', $sell) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('a7.item') }}</dt><dd>{{ $sell->item?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('a7.sold_to') }}</dt><dd>{{ $sell->buyerLabel() }}</dd></div>
    <div><dt>{{ __('a7.walk_in_contact') }}</dt><dd>{{ $sell->buyer_contact ?: '—' }}</dd></div>
    <div><dt>{{ __('a7.store') }}</dt><dd>{{ $sell->store?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.date') }}</dt><dd>{{ $sell->sold_on?->format('d M Y') }}</dd></div>
    <div><dt>{{ __('ui.quantity') }}</dt><dd>{{ $sell->quantity }}</dd></div>
    <div><dt>{{ __('a7.returned') }}</dt><dd>{{ $sell->returned_quantity }}</dd></div>
    <div><dt>{{ __('a7.net_quantity') }}</dt><dd>{{ $sell->net_quantity }}</dd></div>
    <div><dt>{{ __('a7.unit_price') }}</dt><dd>{{ number_format((float) $sell->unit_price, 2) }}</dd></div>
    <div><dt>{{ __('ui.total') }}</dt><dd><strong>{{ number_format((float) $sell->quantity * (float) $sell->unit_price, 2) }}</strong></dd></div>
    <div><dt>{{ __('a7.sold_by') }}</dt><dd>{{ $sell->seller?->name ?? '—' }}</dd></div>
    <div class="is-wide"><dt>{{ __('ui.notes') }}</dt><dd>{{ $sell->note ?: '—' }}</dd></div>
</x-ui.detail>

@if($sell->net_quantity > 0)
    @can('inventory.sell')
        <x-form :action="route('inventory.sell.adjust', $sell)" :submit="__('a7.record_return')">
            <x-form.section :title="__('a7.return_from_buyer')" :description="__('a7.return_buyer_hint')" />
            <x-form.input name="return_quantity" :label="__('a7.return_quantity')" type="number" min="1" :max="$sell->net_quantity" step="1" required col="3" :hint="__('a7.up_to', ['n' => $sell->net_quantity])" />
            <x-form.input name="reason" :label="__('ui.reason')" maxlength="255" required col="9" />
        </x-form>
    @endcan
@endif
@endsection
