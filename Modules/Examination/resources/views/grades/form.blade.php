@extends('layouts.admin')
@section('title', __('ui.grades'))

@section('content')
<x-ui.page-head :title="($grade->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.grades')" :back="route('exam.grades.index')" />

<x-form :action="$grade->exists ? route('exam.grades.update', $grade) : route('exam.grades.store')"
        :method="$grade->exists ? 'PUT' : 'POST'" :model="$grade" :cancel="route('exam.grades.index')">
    <x-form.input name="name" :label="__('ui.grade')" required maxlength="20" col="6" />
    <x-form.input name="gpa" :label="__('ui.gpa')" type="number" step="0.01" min="0" max="10" required col="6" />
    <x-form.input name="mark_from" :label="__('a5.mark_from')" type="number" step="0.01" min="0" max="100" required col="6" />
    <x-form.input name="mark_upto" :label="__('a5.mark_upto')" type="number" step="0.01" min="0" max="100" required col="6" />
</x-form>
@endsection
