@extends('layouts.admin')
@section('title', __('ui.room_types'))

@section('content')
<x-ui.page-head :title="($roomType->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.room_types')" :back="route('dormitory.room-types.index')" />

<x-form :action="$roomType->exists ? route('dormitory.room-types.update', $roomType) : route('dormitory.room-types.store')"
        :method="$roomType->exists ? 'PUT' : 'POST'" :model="$roomType" :cancel="route('dormitory.room-types.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="100" col="6" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$roomType->exists ? $roomType->is_active : true" col="6" />
</x-form>
@endsection
