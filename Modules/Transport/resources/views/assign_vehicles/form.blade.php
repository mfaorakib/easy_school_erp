@extends('layouts.admin')
@section('title', __('ui.assign_vehicles'))

@section('content')
<x-ui.page-head :title="__('ui.assign_vehicles')" :back="route('transport.assign-vehicles.index')" />

@if($routes->isEmpty())
    <div class="card"><x-ui.empty :text="__('a8.no_routes_yet')" /></div>
@elseif($vehicles->isEmpty())
    <div class="card"><x-ui.empty :text="__('a8.no_active_vehicles_yet')" /></div>
@else
    <x-form :action="$route?->exists ? route('transport.assign-vehicles.update', $route) : route('transport.assign-vehicles.store')"
            :method="$route?->exists ? 'PUT' : 'POST'" :cancel="route('transport.assign-vehicles.index')" :submit="__('ui.assign')">
        @if($route?->exists)
            <x-form.input name="route_name" :label="__('a8.route')" :value="$route->name" readonly col="6" />
        @else
            <x-form.select name="transport_route_id" :label="__('a8.route')" :options="$routes" :value="request('route')" required col="6" :placeholder="__('a8.select_route')" />
        @endif
        <x-form.checkbox-group name="vehicles[]" :label="__('ui.vehicles')" :options="$vehicles" :value="$selected" cols="2"
                               :hint="__('a8.vehicles_hint')" />
    </x-form>
@endif
@endsection
