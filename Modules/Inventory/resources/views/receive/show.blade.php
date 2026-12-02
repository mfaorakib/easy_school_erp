@extends('layouts.admin')
@section('title', __('a7.receive_stock'))

@section('content')
<x-ui.page-head :title="$receive->voucher_no ?: '#'.$receive->id" :subtitle="__('a7.receive_stock')" :back="route('inventory.receive.index')">
    <a href="{{ route('inventory.receive.voucher', $receive) }}" target="_blank" rel="noopener" class="btn btn-ghost"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('a7.voucher') }}</a>
    @can('inventory.edit')
        <a href="{{ route('inventory.receive.edit', $receive) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('a7.item') }}</dt><dd>{{ $receive->item?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('a7.store') }}</dt><dd>{{ $receive->store?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.supplier') }}</dt><dd>{{ $receive->supplier?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.date') }}</dt><dd>{{ $receive->received_on?->format('d M Y') }}</dd></div>
    <div><dt>{{ __('ui.quantity') }}</dt><dd>{{ $receive->quantity }}</dd></div>
    <div><dt>{{ __('a7.returned') }}</dt><dd>{{ $receive->returned_quantity }}</dd></div>
    <div><dt>{{ __('a7.net_quantity') }}</dt><dd>{{ $receive->net_quantity }}</dd></div>
    <div><dt>{{ __('a7.unit_price') }}</dt><dd>{{ number_format((float) $receive->unit_price, 2) }}</dd></div>
    <div><dt>{{ __('ui.total') }}</dt><dd><strong>{{ number_format((float) $receive->quantity * (float) $receive->unit_price, 2) }}</strong></dd></div>
    <div><dt>{{ __('a7.received_by') }}</dt><dd>{{ $receive->receiver?->name ?? '—' }}</dd></div>
    <div class="is-wide"><dt>{{ __('ui.notes') }}</dt><dd>{{ $receive->note ?: '—' }}</dd></div>
</x-ui.detail>

@if($receive->net_quantity > 0)
    @can('inventory.edit')
        <x-form :action="route('inventory.receive.adjust', $receive)" :submit="__('a7.record_return')">
            <x-form.section :title="__('a7.return_to_supplier')" :description="__('a7.return_supplier_hint')" />
            <x-form.input name="return_quantity" :label="__('a7.return_quantity')" type="number" min="1" :max="$receive->net_quantity" step="1" required col="3" :hint="__('a7.up_to', ['n' => $receive->net_quantity])" />
            <x-form.input name="reason" :label="__('ui.reason')" maxlength="255" required col="9" />
        </x-form>
    @endcan
@endif
@endsection
