@extends('layouts.admin')
@section('title', __('ui.exam_types'))

@section('content')
<x-ui.page-head :title="($type->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.exam_types')" :back="route('exam.types.index')" />

<x-form :action="$type->exists ? route('exam.types.update', $type) : route('exam.types.store')"
        :method="$type->exists ? 'PUT' : 'POST'" :model="$type" :cancel="route('exam.types.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="100" col="8" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$type->exists ? $type->is_active : true" col="4" />
</x-form>
@endsection
