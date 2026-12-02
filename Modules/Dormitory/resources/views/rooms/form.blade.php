@extends('layouts.admin')
@section('title', __('ui.rooms'))

@section('content')
<x-ui.page-head :title="($room->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.room')" :back="route('dormitory.rooms.index')" />

<x-form :action="$room->exists ? route('dormitory.rooms.update', $room) : route('dormitory.rooms.store')"
        :method="$room->exists ? 'PUT' : 'POST'" :model="$room" :cancel="route('dormitory.rooms.index')">
    <x-form.select name="dormitory_id" :label="__('ui.dormitory')" :options="$dormitories" required col="6" />
    <x-form.select name="room_type_id" :label="__('ui.type')" :options="$roomTypes" col="6" />
    <x-form.input name="room_no" :label="__('ui.room_no')" required maxlength="50" col="4" />
    <x-form.input name="capacity" :label="__('ui.capacity')" type="number" min="1" max="1000" step="1" required col="4" :hint="__('a8.capacity_hint')" />
    <x-form.input name="cost" :label="__('a8.cost')" type="number" min="0" max="9999999.99" step="0.01" col="4" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$room->exists ? $room->is_active : true" />
</x-form>
@endsection
