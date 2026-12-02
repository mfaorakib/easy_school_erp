@extends('layouts.admin')
@section('title', __('ui.items'))

@section('content')
@php
    $received = (int) $item->receives_sum_quantity - (int) $item->receives_sum_returned_quantity;
    $issuedOut = (int) $item->open_issues_sum_quantity;
    $sold = (int) $item->sells_sum_quantity - (int) $item->sells_sum_returned_quantity;
@endphp
<x-ui.page-head :title="$item->name" :subtitle="__('ui.items')" :back="route('inventory.items.index')">
    @can('inventory.edit')
        <a href="{{ route('inventory.items.edit', $item) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $item->name }}</dd></div>
    <div><dt>{{ __('ui.category') }}</dt><dd>{{ $item->category?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.unit') }}</dt><dd>{{ $item->unit ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$item->is_active ? 'active' : 'inactive'" /></dd></div>
    <div><dt>{{ __('a7.stock') }}</dt><dd><x-ui.badge :tone="$item->stock > 0 ? 'success' : 'danger'">{{ $item->stock }}</x-ui.badge></dd></div>
    <div><dt>{{ __('a7.received_net') }}</dt><dd><a href="{{ route('inventory.receive.index', ['item_id' => $item->id]) }}">{{ $received }}</a></dd></div>
    <div><dt>{{ __('a7.issued_out') }}</dt><dd><a href="{{ route('inventory.issue.index', ['item_id' => $item->id, 'status' => 'open']) }}">{{ $issuedOut }}</a></dd></div>
    <div><dt>{{ __('a7.sold_net') }}</dt><dd><a href="{{ route('inventory.sell.index', ['item_id' => $item->id]) }}">{{ $sold }}</a></dd></div>
    <div class="is-wide"><dt>{{ __('ui.description') }}</dt><dd>{{ $item->description ?: '—' }}</dd></div>
</x-ui.detail>
@endsection
