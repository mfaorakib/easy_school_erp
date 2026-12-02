@extends('layouts.admin')
@section('title', __('ui.content_types'))

@section('content')
<x-ui.page-head :title="($type->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.content_types')" :back="route('downloadcenter.types.index')" />

<x-form :action="$type->exists ? route('downloadcenter.types.update', $type) : route('downloadcenter.types.store')"
        :method="$type->exists ? 'PUT' : 'POST'" :model="$type" :cancel="route('downloadcenter.types.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="8" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :hint="__('a9.type_active_hint')"
                     :checked="$type->exists ? $type->is_active : true" col="4" />
</x-form>
@endsection
