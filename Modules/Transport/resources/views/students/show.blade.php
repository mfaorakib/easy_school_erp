@extends('layouts.admin')
@section('title', __('ui.student_transport'))

@section('content')
@php($rec = $assignment->student?->liveRecord?->first())
<x-ui.page-head :title="$assignment->student?->full_name ?? '#'.$assignment->student_id" :subtitle="__('ui.student_transport')" :back="route('transport.students.index')">
    @can('transport.edit')
        <a href="{{ route('transport.students.edit', $assignment) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.student') => $assignment->student?->full_name,
    __('ui.admission_no') => $assignment->student?->admission_no,
    __('ui.class') => trim(($rec?->schoolClass?->name ?? '').' '.($rec?->section?->name ?? '')),
    __('a8.route') => $assignment->route?->name,
    __('a8.vehicle') => $assignment->vehicle ? $assignment->vehicle->vehicle_no.($assignment->vehicle->driver_name ? ' — '.$assignment->vehicle->driver_name : '') : null,
    __('ui.fare') => $assignment->route ? number_format($assignment->route->fare, 2) : null,
]" />
@endsection
