@extends('layouts.admin')
@section('title', __('p2.attendance_title'))

@section('content')
<x-ui.page-head :title="__('p2.attendance_title')" :subtitle="__('p2.attendance_help')" :back="route('printing.index')" />

<x-form :action="route('printing.attendance_sheet.generate')" target="_blank" :submit="__('p2.generate_print')">
    <x-form.select name="class_id" :label="__('p2.class')" :options="$classes" required col="4" />
    <x-form.select name="section_id" :label="__('p2.section')" :options="$sections" required col="4" />
    <x-form.input type="month" name="month" :label="__('p2.month')" :value="$thisMonth" required min="2000-01" col="4" />
    <x-form.radio name="mode" :label="__('p2.mode')" :options="$modes" value="blank" required :hint="__('p2.mode_hint')" />

    <x-slot:actions>
        <button type="submit" class="btn btn-ghost" formaction="{{ route('printing.attendance_sheet.generate') }}?format=pdf"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('p2.download_pdf') }}</button>
    </x-slot:actions>
</x-form>
@endsection
