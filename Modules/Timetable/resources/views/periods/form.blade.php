@extends('layouts.admin')
@section('title', __('ui.periods'))

@section('content')
<x-ui.page-head :title="($period->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.periods')" :back="route('timetable.periods.index')" />

<x-form :action="$period->exists ? route('timetable.periods.update', $period) : route('timetable.periods.store')"
        :method="$period->exists ? 'PUT' : 'POST'" :model="$period" :cancel="route('timetable.periods.index')">
    <x-form.input name="name" :label="__('ui.period_name')" required maxlength="100" col="6" />
    <x-form.input name="position" :label="__('a5.position')" type="number" min="0" max="1000" :value="$period->exists ? $period->position : 0" col="6" />
    <x-form.input name="start_time" :label="__('ui.start_time')" type="time" required col="6" />
    <x-form.input name="end_time" :label="__('ui.end_time')" type="time" required col="6" />
    <x-form.checkbox name="is_break" :label="__('ui.break')" :hint="__('a5.break_hint')" col="6" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$period->exists ? $period->is_active : true" col="6" />
</x-form>
@endsection
