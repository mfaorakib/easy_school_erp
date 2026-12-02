@extends('layouts.admin')
@section('title', __('ui.behaviour_record'))

@section('content')
<x-ui.page-head :title="($record->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.behaviour_record')" :back="route('behaviour.records.index')" />

@if(! $record->exists && ! $hasStudents)
    <div class="card"><x-ui.empty :text="__('a8.no_active_students_yet')" /></div>
@elseif($types->isEmpty())
    <div class="card"><x-ui.empty :text="__('a8.no_active_types_yet')" /></div>
@else
    @php($studentId = old('student_id', $record->student_id))
    @php($studentLabel = $studentId ? (\Modules\AcademicCore\Models\Student::withTrashed()->find($studentId)?->full_name) : null)
    <x-form :action="$record->exists ? route('behaviour.records.update', $record) : route('behaviour.records.store')"
            :method="$record->exists ? 'PUT' : 'POST'" :model="$record" :cancel="route('behaviour.records.index')">
        <x-form.field name="student_id" :label="__('ui.student')" required col="6">
            <div data-picker="students" data-picker-name="student_id" data-picker-value="{{ $studentId }}" data-picker-label="{{ $studentLabel }}"
                 data-picker-placeholder="{{ __('a8.search_student_ph') }}"></div>
        </x-form.field>
        <x-form.select name="behaviour_type_id" :label="__('a8.behaviour')" required col="6" :placeholder="__('a8.select_behaviour')">
            <option value="">{{ __('a8.select_behaviour') }}</option>
            @foreach($types as $t)
                <option value="{{ $t->id }}" @selected((string) old('behaviour_type_id', $record->behaviour_type_id) === (string) $t->id)>{{ $t->title }} ({{ ($t->point > 0 ? '+' : '').rtrim(rtrim(number_format($t->point, 2, '.', ''), '0'), '.') }})</option>
            @endforeach
        </x-form.select>
        <x-form.input type="date" name="incident_date" :label="__('ui.date')" required max="{{ now()->toDateString() }}" min="1990-01-02" col="6"
                      :value="old('incident_date', $record->incident_date?->format('Y-m-d') ?? now()->toDateString())" />
        <x-form.input name="comment" :label="__('ui.comment')" maxlength="255" col="6" />
    </x-form>
@endif
@endsection
