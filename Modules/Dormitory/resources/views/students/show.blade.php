@extends('layouts.admin')
@section('title', __('ui.room_allocation'))

@section('content')
@php($rec = $allocation->student?->liveRecord?->first())
<x-ui.page-head :title="$allocation->student?->full_name ?? '#'.$allocation->student_id" :subtitle="__('ui.room_allocation')" :back="route('dormitory.students.index')">
    @can('dormitory.edit')
        <a href="{{ route('dormitory.students.edit', $allocation) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.student') => $allocation->student?->full_name,
    __('ui.admission_no') => $allocation->student?->admission_no,
    __('ui.class') => trim(($rec?->schoolClass?->name ?? '').' '.($rec?->section?->name ?? '')),
    __('a8.gender') => $allocation->student?->gender?->name,
    __('ui.dormitory') => $allocation->room?->dormitory ? $allocation->room->dormitory->name.' ('.__('a8.type_'.$allocation->room->dormitory->type).')' : null,
    __('ui.room') => $allocation->room?->room_no,
    __('ui.type') => $allocation->room?->type?->name,
]" />
@endsection
