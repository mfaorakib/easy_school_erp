@extends('layouts.admin')
@section('title', __('ui.online_exam'))

@section('content')
<x-ui.page-head :title="($exam->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.online_exam')" :back="route('onlineexam.exams.index')" />

<x-form :action="$exam->exists ? route('onlineexam.exams.update', $exam) : route('onlineexam.exams.store')"
        :method="$exam->exists ? 'PUT' : 'POST'" :model="$exam" :cancel="route('onlineexam.exams.index')">

    <x-form.input name="title" :label="__('ui.name')" required maxlength="255" col="12" />

    <x-form.select name="class_id" :label="__('ui.classes')" :options="$classes" required col="4" />
    <x-form.select name="section_id" :label="__('ui.sections')" :options="$sections" required col="4" />
    <x-form.select name="subject_id" :label="__('ui.subjects')" :options="$subjects" col="4" />

    <x-form.section :title="__('a6.schedule')" :description="__('a6.schedule_hint')" />
    <x-form.input name="exam_date" type="date" :label="__('ui.date')" min="2000-01-01" max="2100-12-31"
                  :value="$exam->exam_date?->format('Y-m-d')" col="3" />
    <x-form.input name="start_time" type="time" :label="__('a6.start_time')" :value="$exam->start_time" col="3" />
    <x-form.input name="end_time" type="time" :label="__('a6.end_time')" :value="$exam->end_time" col="3" />
    <x-form.input name="duration_minutes" type="number" :label="__('a6.duration')" min="1" max="600" step="1"
                  :suffix="__('a6.minutes')" :hint="__('a6.duration_hint')" col="3" />

    <x-form.textarea name="instruction" :label="__('ui.instruction')" rows="4" maxlength="5000" />

    <x-form.checkbox name="auto_mark" :label="__('ui.auto_mark')" :hint="__('a6.auto_mark_hint')"
                     :checked="$exam->exists ? $exam->auto_mark : true" col="6" />
    <x-form.checkbox name="is_published" :label="__('ui.published')"
                     :hint="$exam->exists ? __('a6.publish_hint') : __('a6.publish_hint_new')"
                     :checked="$exam->is_published" col="6" />
</x-form>
@endsection
