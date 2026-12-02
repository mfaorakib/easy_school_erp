@extends('layouts.admin')
@section('title', __('ui.shifts'))

@section('content')
<x-ui.page-head :title="($shift->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.shifts')" :back="route('leave.shifts.index')" />

<x-form :action="$shift->exists ? route('leave.shifts.update', $shift) : route('leave.shifts.store')"
        :method="$shift->exists ? 'PUT' : 'POST'" :model="$shift" :cancel="route('leave.shifts.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="100" col="6" />
    <x-form.input type="time" name="start_time" :label="__('ui.start_time')" required col="3" />
    <x-form.input type="time" name="end_time" :label="__('ui.end_time')" required :hint="__('a2.shift_end_hint')" col="3" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$shift->exists ? $shift->is_active : true" />
</x-form>
@endsection
