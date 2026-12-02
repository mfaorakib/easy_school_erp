@extends('layouts.admin')
@section('title', __('ui.sections'))

@section('content')
<x-ui.page-head :title="$section->exists ? __('ui.edit').' — '.$section->name : __('a1.add_section')" :back="route('academic.sections.index')" />

<x-form :action="$section->exists ? route('academic.sections.update', $section) : route('academic.sections.store')"
        :method="$section->exists ? 'PUT' : 'POST'" :model="$section" :cancel="route('academic.sections.index')">
    <x-form.input name="name" :label="__('a1.section_name')" required maxlength="100" col="6" />
    <x-form.input name="capacity" type="number" :label="__('ui.capacity')" min="1" max="1000" col="6" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$section->exists ? $section->is_active : true" />
</x-form>
@endsection
