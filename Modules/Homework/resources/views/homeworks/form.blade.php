@extends('layouts.admin')
@section('title', __('ui.homework'))

@section('content')
<x-ui.page-head :title="($homework->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.homework')" :back="route('homework.homeworks.index')" />

<x-form :action="$homework->exists ? route('homework.homeworks.update', $homework) : route('homework.homeworks.store')"
        :method="$homework->exists ? 'PUT' : 'POST'" :model="$homework" :cancel="route('homework.homeworks.index')">
    <x-form.select name="class_id" :label="__('ui.classes')" :options="$classes" required col="4" />
    <x-form.select name="section_id" :label="__('ui.sections')" :options="$sections" required col="4" />
    <x-form.select name="subject_id" :label="__('ui.subjects')" :options="$subjects" required col="4" />
    <x-form.select name="teacher_id" :label="__('a5.teacher_optional')" :options="$teachers" col="6" />
    <x-form.input name="title" :label="__('ui.name')" required maxlength="200" col="6" />
    <x-form.input name="homework_date" :label="__('a5.homework_date')" type="date" required min="2000-01-01" max="2100-12-31" col="4" />
    <x-form.input name="submission_date" :label="__('a5.submission_date')" type="date" required min="2000-01-01" max="2100-12-31" col="4" />
    <x-form.input name="evaluation_marks" :label="__('a5.evaluation_marks')" type="number" step="0.01" min="0" max="1000" col="4" />
    <x-form.textarea name="description" :label="__('ui.description')" rows="4" maxlength="5000" />
</x-form>
@endsection
