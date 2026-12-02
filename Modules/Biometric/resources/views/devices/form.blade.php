@extends('layouts.admin')
@section('title', __('ui.biometric_devices'))

@section('content')
<x-ui.page-head :title="$device->exists ? __('ui.edit').' — '.$device->name : __('ui.add_device')" :back="route('biometric.devices.index')" />

<x-form :action="$device->exists ? route('biometric.devices.update', $device) : route('biometric.devices.store')"
        :method="$device->exists ? 'PUT' : 'POST'" :model="$device" :cancel="route('biometric.devices.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" placeholder="e.g. Staff Gate F22" col="6" />
    <x-form.input name="location" :label="__('ui.location')" maxlength="150" col="6" />
    <x-form.input name="ip_address" :label="'IP '.__('ui.address')" required maxlength="45" placeholder="192.168.1.201" col="6"
                  :hint="__('a8.ip_private_hint')" inputmode="decimal" autocomplete="off" />
    <x-form.input name="port" :label="__('ui.port')" type="number" min="1" max="65535" step="1" required col="6" />
    <x-form.input name="comm_key" :label="__('a8.comm_key')" type="number" min="0" max="4294967295" step="1" placeholder="0" col="6" />
    <x-form.input name="sync_interval_minutes" :label="__('ui.sync_every_minutes')" type="number" min="1" max="1440" step="1" required col="6" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$device->exists ? $device->is_active : true" />
</x-form>
@endsection
