@extends('layouts.admin')
@section('title', __('ui.tabulation_sheet'))

@section('content')
<x-ui.page-head :title="__('ui.tabulation_sheet')" :back="route('exam.results.index')" />

<x-form method="GET" :action="route('exam.tabulationSheet.index')" :submit="__('ui.load')" data-auto-submit>
    <x-form.select name="exam_id" :label="__('ui.exams')" :options="$exams->pluck('name', 'id')" :value="$examId" col="4" />
    <x-form.select name="class_id" :label="__('ui.classes')" :options="$classes->pluck('name', 'id')" :value="$classId" col="4" />
    <x-form.select name="section_id" :label="__('ui.sections')" :options="$sections->pluck('name', 'id')" :value="$sectionId" col="4" />
    @if($examId && $classId && $sectionId)
        <x-slot:actions>
            <a href="{{ route('exam.tabulationSheet.show', [$examId, $classId, $sectionId]) }}" class="btn btn-ghost" target="_blank">
                <i class="fa-solid fa-table" aria-hidden="true"></i>{{ __('ui.tabulation_sheet') }}
            </a>
        </x-slot:actions>
    @endif
</x-form>
@endsection
