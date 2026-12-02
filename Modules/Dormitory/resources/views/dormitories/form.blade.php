@extends('layouts.admin')
@section('title', __('ui.dormitories'))

@section('content')
<x-ui.page-head :title="($dormitory->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.dormitories')" :back="route('dormitory.dormitories.index')" />

<x-form :action="$dormitory->exists ? route('dormitory.dormitories.update', $dormitory) : route('dormitory.dormitories.store')"
        :method="$dormitory->exists ? 'PUT' : 'POST'" :model="$dormitory" :cancel="route('dormitory.dormitories.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="6" />
    <x-form.radio name="type" :label="__('ui.type')" required col="6"
                  :options="['boys' => __('a8.type_boys'), 'girls' => __('a8.type_girls'), 'mixed' => __('a8.type_mixed')]"
                  :hint="__('a8.dormitory_type_hint')" />
    <x-form.input name="address" :label="__('ui.address')" maxlength="200" />
    <x-form.textarea name="note" :label="__('a8.note')" maxlength="255" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$dormitory->exists ? $dormitory->is_active : true" />
</x-form>
@endsection
