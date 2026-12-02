@extends('layouts.admin')
@section('title', __('ui.transport_routes'))

@section('content')
<x-ui.page-head :title="($route->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.transport_routes')" :back="route('transport.routes.index')" />

<x-form :action="$route->exists ? route('transport.routes.update', $route) : route('transport.routes.store')"
        :method="$route->exists ? 'PUT' : 'POST'" :model="$route" :cancel="route('transport.routes.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="6" />
    <x-form.input name="fare" :label="__('ui.fare')" type="number" step="0.01" min="0" max="9999999.99" required col="6" />
    <x-form.input name="start_point" :label="__('a8.start_point')" maxlength="150" col="6" />
    <x-form.input name="end_point" :label="__('a8.end_point')" maxlength="150" col="6" />
    <x-form.textarea name="note" :label="__('a8.note')" maxlength="255" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$route->exists ? $route->is_active : true" />
</x-form>
@endsection
