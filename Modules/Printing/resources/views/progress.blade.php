@extends('layouts.admin')
@section('title', __('ui.progress_card'))

@section('content')
<x-ui.page-head :title="__('ui.progress_card')" :back="route('printing.index')" />

@include('printing::partials.picker', [
    'records' => $records, 'classes' => $classes, 'sections' => $sections,
    'classId' => $classId, 'sectionId' => $sectionId,
    'generateRoute' => route('printing.progress.generate'),
])
@endsection
