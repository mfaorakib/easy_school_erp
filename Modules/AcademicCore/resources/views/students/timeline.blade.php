@extends('layouts.admin')
@section('title', __('p10.timeline_title').' — '.$student->full_name)

@section('content')
<x-ui.page-head :title="__('p10.timeline_title')" :subtitle="$student->full_name.' · '.__('a1.adm_no').' '.($student->admission_no ?: '—')" :back="route('academic.students.show', $student)">
    <a href="{{ route('academic.students.show', $student) }}" class="btn btn-ghost"><i class="fa-solid fa-user" aria-hidden="true"></i>{{ __('p10.back_to_profile') }}</a>
</x-ui.page-head>

@include('academiccore::students.profile.partials.risk', ['student' => $student])

@include('academiccore::students.profile.partials.timeline', ['student' => $student, 'perPage' => 20])
@endsection
