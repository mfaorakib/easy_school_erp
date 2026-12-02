@extends('layouts.admin')
@section('title', __('p8.duty_log'))

@section('content')
@php $locked = $duty->exists && $duty->status === 'attended'; @endphp
<x-ui.page-head :title="$duty->exists ? __('p8.edit_duty') : __('p8.add_duty')"
                :back="$duty->exists ? route('exam.duties.show', $duty) : route('exam.duties.index')" />

<x-form :action="$duty->exists ? route('exam.duties.update', $duty) : route('exam.duties.store')"
        :method="$duty->exists ? 'PUT' : 'POST'" :model="$duty" :cancel="route('exam.duties.index')">
    <x-form.select name="exam_id" :label="__('ui.exam')" :options="$exams" required col="6" />
    <x-form.input type="date" name="duty_date" :label="__('ui.date')" required min="2000-01-01" max="2100-12-31" col="3" />
    <x-form.input name="shift" :label="__('p8.shift')" maxlength="60" :placeholder="__('p8.shift_ph')" col="3" />

    <x-form.input type="time" name="start_time" :label="__('p8.start_time')" required col="3" />
    <x-form.input type="time" name="end_time" :label="__('p8.end_time')" required col="3" />
    <x-form.select name="classroom_id" :label="__('ui.room')" :options="$rooms" :placeholder="__('p8.no_room_post')" col="6"
                   :hint="__('p8.no_room_hint')" />

    <x-form.select name="teacher_id" :label="__('ui.staff')" :options="$teachers" required col="6" :disabled="$locked"
                   :hint="$locked ? __('p8.locked_after_attended') : __('p8.busy_refused_hint')" />
    <x-form.select name="role" :label="__('ui.role')" :options="$roles" :blank="false" required col="6" :disabled="$locked" />

    <x-form.textarea name="notes" :label="__('ui.notes')" maxlength="500" rows="2" />
</x-form>
@endsection
