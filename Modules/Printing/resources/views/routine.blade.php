@extends('layouts.admin')
@section('title', __('ui.exam_routine'))

@section('content')
<x-ui.page-head :title="__('ui.exam_routine')" :back="route('printing.index')" />

<x-form :action="route('printing.routine.generate')" target="_blank" :submit="__('ui.generate_print')">
    <x-form.select name="exam_id" :label="__('ui.exams')" :options="$exams" required col="4" />
    <x-form.select name="class_id" :label="__('ui.classes')" :options="$classes" required col="4" />
    <x-form.select name="section_id" :label="__('ui.sections')" :options="$sections" required col="4" />
    <div class="es-field col-12"><p class="es-hint">{{ __('a6.routine_hint') }}</p></div>
    <x-slot:actions>
        <button type="submit" class="btn btn-ghost" formaction="{{ route('printing.routine.generate') }}?format=pdf"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('ui.download_pdf') }}</button>
    </x-slot:actions>
</x-form>
@endsection
