@extends('layouts.admin')
@section('title', __('ui.classes'))

@section('content')
<x-ui.page-head :title="$class->exists ? __('ui.edit').' — '.$class->name : __('a1.add_class')" :back="route('academic.classes.index')" />

<x-form :action="$class->exists ? route('academic.classes.update', $class) : route('academic.classes.store')"
        :method="$class->exists ? 'PUT' : 'POST'" :model="$class" :cancel="route('academic.classes.index')">
    <x-form.input name="name" :label="__('a1.class_name')" required maxlength="100" col="6" />
    <x-form.input name="pass_mark" type="number" :label="__('ui.pass_mark')" min="0" max="100" step="0.01" col="3" />
    <x-form.input name="position" type="number" :label="__('a1.position')" min="0" max="1000" :value="old('position', $class->position ?? 0)" :hint="__('a1.position_hint')" col="3" />
    <x-form.checkbox-group name="sections[]" :label="__('ui.sections')" :options="$sections" :value="old('sections', $selected)" cols="4" />
    @if(empty($sections))
        <p class="es-hint col-12">{{ __('a1.no_sections_yet') }} <a href="{{ route('academic.sections.create') }}">{{ __('a1.add_section') }}</a></p>
    @endif
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$class->exists ? $class->is_active : true" />
</x-form>
@endsection
