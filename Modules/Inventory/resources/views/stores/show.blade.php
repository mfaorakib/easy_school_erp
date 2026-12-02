@extends('layouts.admin')
@section('title', __('ui.item_stores'))

@section('content')
<x-ui.page-head :title="$store->name" :subtitle="__('ui.item_stores')" :back="route('inventory.stores.index')">
    @can('inventory.edit')
        <a href="{{ route('inventory.stores.edit', $store) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $store->name }}</dd></div>
    <div><dt>{{ __('a7.code') }}</dt><dd>{{ $store->code ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$store->is_active ? 'active' : 'inactive'" /></dd></div>
</x-ui.detail>
@endsection
