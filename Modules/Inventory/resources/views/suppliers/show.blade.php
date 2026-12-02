@extends('layouts.admin')
@section('title', __('ui.suppliers'))

@section('content')
<x-ui.page-head :title="$supplier->name" :subtitle="__('ui.suppliers')" :back="route('inventory.suppliers.index')">
    @can('inventory.edit')
        <a href="{{ route('inventory.suppliers.edit', $supplier) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $supplier->name }}</dd></div>
    <div><dt>{{ __('a7.contact_person') }}</dt><dd>{{ $supplier->contact_person ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.phone') }}</dt><dd>{{ $supplier->phone ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.email') }}</dt><dd>{{ $supplier->email ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$supplier->is_active ? 'active' : 'inactive'" /></dd></div>
    <div class="is-wide"><dt>{{ __('ui.address') }}</dt><dd>{{ $supplier->address ?: '—' }}</dd></div>
</x-ui.detail>
@endsection
