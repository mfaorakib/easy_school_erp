@extends('layouts.admin')
@section('title', __('ui.asset_locations'))

@section('content')
<x-ui.page-head :title="($location->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.asset_locations')" :back="route('assets.locations.index')" />

<x-form :action="$location->exists ? route('assets.locations.update', $location) : route('assets.locations.store')"
        :method="$location->exists ? 'PUT' : 'POST'" :model="$location" :cancel="route('assets.locations.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="8" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" col="4" />
</x-form>
@endsection
