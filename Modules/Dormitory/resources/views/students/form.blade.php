@extends('layouts.admin')
@section('title', __('ui.room_allocation'))

@section('content')
<x-ui.page-head :title="($allocation->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.room_allocation')" :back="route('dormitory.students.index')" />

@if(! $allocation->exists && ! $hasStudents)
    <div class="card"><x-ui.empty :text="__('a8.no_active_students_yet')" /></div>
@elseif($rooms->isEmpty())
    <div class="card"><x-ui.empty :text="__('a8.no_active_rooms_yet')" /></div>
@else
    @php($oldStudent = old('student_id') ? \Modules\AcademicCore\Models\Student::find(old('student_id')) : null)
    <x-form :action="$allocation->exists ? route('dormitory.students.update', $allocation) : route('dormitory.students.store')"
            :method="$allocation->exists ? 'PUT' : 'POST'" :model="$allocation" :cancel="route('dormitory.students.index')" :submit="__('ui.assign')">
        @if($allocation->exists)
            <x-form.input name="student_name" :label="__('ui.student')" :value="$allocation->student?->full_name" readonly col="6" />
        @else
            <x-form.field name="student_id" :label="__('ui.student')" required col="6">
                <div data-picker="students" data-picker-name="student_id" data-picker-value="{{ old('student_id') }}" data-picker-label="{{ $oldStudent?->full_name }}"
                     data-picker-placeholder="{{ __('a8.search_student_ph') }}"></div>
            </x-form.field>
        @endif
        <x-form.select name="dormitory_room_id" :label="__('ui.room')" required col="6" :placeholder="__('a8.select_room')"
                       :hint="__('a8.room_gender_hint')">
            <option value="">{{ __('a8.select_room') }}</option>
            @foreach($rooms as $room)
                <option value="{{ $room->id }}" data-search="{{ $room->dormitory?->name }} {{ $room->room_no }}" @selected((string) old('dormitory_room_id', $allocation->dormitory_room_id) === (string) $room->id)>
                    {{ $room->dormitory?->name }} ({{ __('a8.type_'.($room->dormitory?->type ?? 'mixed')) }}) · {{ __('a8.room_label', ['no' => $room->room_no]) }} — {{ __('a8.free_beds', ['n' => max(0, $room->capacity - $room->allocations_count)]) }}
                </option>
            @endforeach
        </x-form.select>
    </x-form>
@endif
@endsection
