@extends('layouts.admin')
@section('title', __('ui.behaviour_types'))

@section('content')
<x-ui.page-head :title="($type->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.behaviour_types')" :back="route('behaviour.types.index')" />

<x-form :action="$type->exists ? route('behaviour.types.update', $type) : route('behaviour.types.store')"
        :method="$type->exists ? 'PUT' : 'POST'" :model="$type" :cancel="route('behaviour.types.index')">
    <x-form.input name="title" :label="__('a8.title')" required maxlength="150" col="6" />
    <x-form.input name="point" :label="__('ui.points')" type="number" step="0.01" min="-1000" max="1000" required col="6"
                  :hint="__('a8.point_hint')" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$type->exists ? $type->is_active : true" />
</x-form>
@endsection
