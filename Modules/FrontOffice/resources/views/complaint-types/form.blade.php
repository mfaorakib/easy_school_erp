@extends('layouts.admin')
@section('title', __('ui.complaint_types'))

@section('content')
<x-ui.page-head :title="($type->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.complaint_types')" :back="route('frontoffice.complaintTypes.index')" />

<x-form :action="$type->exists ? route('frontoffice.complaintTypes.update', $type) : route('frontoffice.complaintTypes.store')"
        :method="$type->exists ? 'PUT' : 'POST'" :model="$type" :cancel="route('frontoffice.complaintTypes.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="6" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$type->exists ? $type->is_active : true" col="6" />
</x-form>
@endsection
