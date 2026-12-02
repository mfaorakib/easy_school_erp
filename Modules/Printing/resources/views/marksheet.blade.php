@extends('layouts.admin')
@section('title', __('ui.marksheet'))

@section('content')
<x-ui.page-head :title="__('ui.marksheet')" :back="route('printing.index')" />

@include('printing::partials.picker', [
    'records' => $records, 'classes' => $classes, 'sections' => $sections,
    'classId' => $classId, 'sectionId' => $sectionId,
    'exams' => $exams, 'examId' => $examId,
    'generateRoute' => route('printing.marksheet.generate'),
])
@endsection
