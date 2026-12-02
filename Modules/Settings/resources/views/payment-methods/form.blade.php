@extends('layouts.admin')
@section('title', __('ui.payment_methods'))

@php
    $driver = old('driver', $method->driver ?? 'manual');
    // Saved secrets are never printed back; the form only says whether one is already stored.
    $saved = $method->exists && $method->driver === $driver ? (array) $method->config : [];
    $has = fn ($field) => filled($saved[$field] ?? null);
    $keep = fn ($field) => $has($field) ? __('a10.secret_saved') : null;
    $cfg = fn ($field, $default = null) => $saved[$field] ?? $default;
@endphp

@section('content')
<x-ui.page-head :title="($method->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.payment_methods')" :back="route('settings.paymentMethods.index')" />

<x-form :action="$method->exists ? route('settings.paymentMethods.update', $method) : route('settings.paymentMethods.store')"
        :method="$method->exists ? 'PUT' : 'POST'" :model="$method" :cancel="route('settings.paymentMethods.index')" autocomplete="off">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="80" col="6" />
    <x-form.select name="driver" id="driver-select" :label="__('ui.gateway_type')" :blank="false" required col="3"
                    :options="['manual' => __('ui.manual').' / '.__('a10.offline'), 'stripe' => 'Stripe', 'bkash' => 'bKash', 'nagad' => 'Nagad']" />
    <x-form.input name="position" type="number" :label="__('ui.position')" min="0" max="100000" step="1" :value="old('position', $method->position ?? 0)" col="3" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :hint="__('a10.method_active_hint')" :checked="$method->exists ? $method->is_active : true" />

    <x-form.section :title="__('a10.credentials')" :description="__('a10.credentials_hint')" />

    {{-- Manual --}}
    <div class="es-field col-12 gw-field gw-manual"><p class="es-hint">{{ __('a10.manual_no_config') }}</p></div>

    {{-- Stripe --}}
    <x-form.input name="secret_key" type="password" :label="__('ui.secret_key')" autocomplete="new-password" maxlength="255" col="6" wrapper="gw-field gw-stripe" :hint="$keep('secret_key')" />
    <x-form.input name="publishable_key" :label="__('a10.publishable_key')" maxlength="255" col="6" wrapper="gw-field gw-stripe" :value="old('publishable_key', $cfg('publishable_key'))" />
    <x-form.input name="webhook_secret" type="password" :label="__('ui.webhook').' '.__('a10.secret')" autocomplete="new-password" maxlength="255" col="6" wrapper="gw-field gw-stripe" :hint="$keep('webhook_secret')" />
    <x-form.input name="currency" :label="__('a10.currency_code')" maxlength="3" placeholder="usd" col="6" wrapper="gw-field gw-stripe" :value="old('currency', $cfg('currency'))" :hint="__('a10.stripe_currency_hint')" />

    {{-- bKash --}}
    <x-form.input name="app_key" :label="__('a10.app_key')" maxlength="255" col="6" wrapper="gw-field gw-bkash" :value="old('app_key', $cfg('app_key'))" />
    <x-form.input name="app_secret" type="password" :label="__('a10.app_secret')" autocomplete="new-password" maxlength="255" col="6" wrapper="gw-field gw-bkash" :hint="$keep('app_secret')" />
    <x-form.input name="username" :label="__('a10.username')" maxlength="255" autocomplete="off" col="6" wrapper="gw-field gw-bkash" :value="old('username', $cfg('username'))" />
    <x-form.input name="password" type="password" :label="__('a10.password')" autocomplete="new-password" maxlength="255" col="6" wrapper="gw-field gw-bkash" :hint="$keep('password')" />

    {{-- Nagad --}}
    <x-form.input name="merchant_id" :label="__('a10.merchant_id')" maxlength="255" col="12" wrapper="gw-field gw-nagad" :value="old('merchant_id', $cfg('merchant_id'))" />
    <x-form.textarea name="merchant_private_key" :label="__('a10.merchant_private_key')" rows="4" maxlength="4000" col="6" wrapper="gw-field gw-nagad" :value="''" :hint="$keep('merchant_private_key')" />
    <x-form.textarea name="pg_public_key" :label="__('a10.pg_public_key')" rows="4" maxlength="4000" col="6" wrapper="gw-field gw-nagad" :value="old('pg_public_key', $cfg('pg_public_key'))" />

    {{-- bKash + Nagad --}}
    <x-form.checkbox name="sandbox" :label="__('ui.sandbox_mode')" :checked="(bool) $cfg('sandbox', true)" wrapper="gw-field gw-bkash gw-nagad" />
</x-form>

<script>
(function () {
    var select = document.getElementById('driver-select');
    if (!select) return;
    function sync() {
        var cls = 'gw-' + select.value;
        document.querySelectorAll('.gw-field').forEach(function (el) {
            el.hidden = !el.classList.contains(cls);
        });
    }
    select.addEventListener('change', sync);
    sync();
})();
</script>
@endsection
