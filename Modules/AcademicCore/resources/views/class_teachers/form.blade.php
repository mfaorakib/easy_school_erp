@extends('layouts.admin')
@section('title', __('ui.class_teacher'))

@section('content')
<x-ui.page-head :title="($assignment->exists ? __('ui.edit') : __('ui.assign')).' — '.__('ui.class_teacher')" :back="route('academic.class-teachers.index')" />

@if(empty($teachers))
    <div class="card"><div class="empty">{{ __('a1.no_teachers_yet') }}</div></div>
@else
<x-form :action="$assignment->exists ? route('academic.class-teachers.update', $assignment) : route('academic.class-teachers.store')"
        :method="$assignment->exists ? 'PUT' : 'POST'" :model="$assignment" :cancel="route('academic.class-teachers.index')">
    <x-form.select name="class_id" :label="__('ui.class')" :options="$classes" required col="6" />
    <x-form.select name="section_id" :label="__('ui.section')" :options="$sections" required col="6" />
    <x-form.select name="teachers[]" :label="__('a1.teachers')" :options="$teachers" :value="old('teachers', $selected)" multiple required />
</x-form>
@endif
@endsection
