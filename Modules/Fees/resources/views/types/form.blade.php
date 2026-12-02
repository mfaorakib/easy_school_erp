@extends('layouts.admin')
@section('title', __('ui.fee_types'))

@section('content')
<x-ui.page-head :title="($type->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.fee_types')" :back="route('fees.types.index')" />

<x-form :action="$type->exists ? route('fees.types.update', $type) : route('fees.types.store')"
        :method="$type->exists ? 'PUT' : 'POST'" :model="$type" :cancel="route('fees.types.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="6" />
    <x-form.input name="code" :label="__('a4.code')" maxlength="50" col="6" />
    <x-form.input name="description" :label="__('ui.description')" maxlength="255" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :hint="__('a4.type_active_hint')" :checked="$type->is_active ?? true" />
</x-form>
@endsection
