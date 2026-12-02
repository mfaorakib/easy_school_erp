@extends('layouts.admin')
@section('title', __('ui.classrooms'))

@section('content')
<x-ui.page-head :title="($classroom->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.classrooms')" :back="route('timetable.classrooms.index')" />

<x-form :action="$classroom->exists ? route('timetable.classrooms.update', $classroom) : route('timetable.classrooms.store')"
        :method="$classroom->exists ? 'PUT' : 'POST'" :model="$classroom" :cancel="route('timetable.classrooms.index')">
    <x-form.input name="room_no" :label="__('ui.room_no')" required maxlength="50" col="6" />
    <x-form.input name="capacity" :label="__('ui.capacity')" type="number" min="0" max="1000" col="6" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$classroom->exists ? $classroom->is_active : true" />
</x-form>
@endsection
