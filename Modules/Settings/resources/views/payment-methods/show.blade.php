@extends('layouts.admin')
@section('title', __('ui.payment_methods'))

@php
    $gateway = \Modules\Settings\Http\Controllers\PaymentMethodController::GATEWAYS[$method->driver] ?? null;
@endphp

@section('content')
<x-ui.page-head :title="$method->name" :subtitle="__('ui.payment_methods')" :back="route('settings.paymentMethods.index')">
    @can('settings.manage')
        <a href="{{ route('settings.paymentMethods.edit', $method) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $method->name,
    __('ui.gateway_type') => $method->driver === 'manual' ? __('ui.manual') : ucfirst($method->driver),
    __('ui.position') => $method->position,
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$method->is_active ? 'active' : 'inactive'" /></dd></div>
    @if($gateway)
        {{-- Which credentials are filled in - never the values themselves. --}}
        <div class="is-wide"><dt>{{ __('a10.credentials') }}</dt>
            <dd>
                @foreach($gateway['required'] as $field)
                    <x-ui.badge :tone="filled($method->configValue($field)) ? 'success' : 'danger'">{{ $field }}: {{ filled($method->configValue($field)) ? __('a10.saved') : __('a10.missing') }}</x-ui.badge>
                @endforeach
            </dd>
        </div>
    @endif
</x-ui.detail>
@endsection
