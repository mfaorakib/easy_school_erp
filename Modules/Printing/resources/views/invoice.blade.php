@extends('layouts.admin')
@section('title', __('ui.fee_statement'))

@section('content')
<x-ui.page-head :title="__('ui.fee_statement')" :back="route('printing.index')" />

@include('printing::partials.picker', [
    'records' => $records, 'classes' => $classes, 'sections' => $sections,
    'classId' => $classId, 'sectionId' => $sectionId,
    'generateRoute' => route('printing.invoice.generate'),
])
@endsection
