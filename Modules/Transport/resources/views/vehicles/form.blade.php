@extends('layouts.admin')
@section('title', __('ui.vehicles'))

@section('content')
<x-ui.page-head :title="($vehicle->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.vehicles')" :back="route('transport.vehicles.index')" />

<x-form :action="$vehicle->exists ? route('transport.vehicles.update', $vehicle) : route('transport.vehicles.store')"
        :method="$vehicle->exists ? 'PUT' : 'POST'" :model="$vehicle" :cancel="route('transport.vehicles.index')">
    <x-form.input name="vehicle_no" :label="__('a8.vehicle_no')" required maxlength="50" col="6" />
    <x-form.input name="model" :label="__('a8.model')" maxlength="150" col="6" />
    <x-form.input name="driver_name" :label="__('a8.driver_name')" maxlength="150" col="6" />
    <x-form.input name="driver_phone" :label="__('a8.driver_phone')" type="tel" maxlength="50" col="6" />
    <x-form.input name="driver_license" :label="__('a8.driver_license')" maxlength="100" col="6" />
    <x-form.input name="capacity" :label="__('ui.capacity')" type="number" min="1" max="200" step="1" col="6" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$vehicle->exists ? $vehicle->is_active : true" />
</x-form>
@endsection
