@extends('layouts.admin')
@section('title', __('ui.departments'))

@section('content')
<x-ui.page-head :title="($department->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.departments')" :back="route('hr.departments.index')" />

<x-form :action="$department->exists ? route('hr.departments.update', $department) : route('hr.departments.store')"
        :method="$department->exists ? 'PUT' : 'POST'" :model="$department" :cancel="route('hr.departments.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="8" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$department->exists ? $department->is_active : true" col="4" />
</x-form>
@endsection
