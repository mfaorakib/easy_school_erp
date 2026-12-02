@extends('layouts.admin')
@section('title', __('ui.designations'))

@section('content')
<x-ui.page-head :title="($designation->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.designations')" :back="route('hr.designations.index')" />

<x-form :action="$designation->exists ? route('hr.designations.update', $designation) : route('hr.designations.store')"
        :method="$designation->exists ? 'PUT' : 'POST'" :model="$designation" :cancel="route('hr.designations.index')">
    <x-form.input name="title" :label="__('ui.name')" required maxlength="150" col="8" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$designation->exists ? $designation->is_active : true" col="4" />
</x-form>
@endsection
