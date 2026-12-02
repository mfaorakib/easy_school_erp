@extends('layouts.admin')
@section('title', __('ui.leave_types'))

@section('content')
<x-ui.page-head :title="($type->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.leave_types')" :back="route('leave.types.index')" />

<x-form :action="$type->exists ? route('leave.types.update', $type) : route('leave.types.store')"
        :method="$type->exists ? 'PUT' : 'POST'" :model="$type" :cancel="route('leave.types.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="100" col="8" />
    <x-form.input type="number" name="days_allowed" :label="__('ui.days_allowed')" required min="1" max="366" step="1"
                  :hint="__('a2.days_allowed_hint')" col="4" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$type->exists ? $type->is_active : true" col="6" />
    <x-form.checkbox name="for_students" :label="__('a2.for_students')" :hint="__('a2.for_students_hint')"
                     :checked="$type->exists ? $type->for_students : false" col="6" />
</x-form>
@endsection
