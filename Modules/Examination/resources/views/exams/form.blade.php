@extends('layouts.admin')
@section('title', __('ui.exams'))

@section('content')
<x-ui.page-head :title="($exam->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.exams')" :back="route('exam.exams.index')" />

<x-form :action="$exam->exists ? route('exam.exams.update', $exam) : route('exam.exams.store')"
        :method="$exam->exists ? 'PUT' : 'POST'" :model="$exam" :cancel="route('exam.exams.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="6" />
    <x-form.select name="exam_type_id" :label="__('a5.type')" :options="$types" col="6" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$exam->exists ? $exam->is_active : true" />
</x-form>
@endsection
