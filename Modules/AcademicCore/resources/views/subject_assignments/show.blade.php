@extends('layouts.admin')
@section('title', __('ui.subject_assign'))

@section('content')
<x-ui.page-head :title="($assignment->subject?->name ?? '—')" :subtitle="__('ui.subject_assign')" :back="route('academic.subject-assignments.index')">
    @can('academic.edit')
        <a href="{{ route('academic.subject-assignments.index', ['class_id' => $assignment->class_id, 'section_id' => $assignment->section_id]) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.class') }}</dt><dd>{{ $assignment->schoolClass?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.section') }}</dt><dd>{{ $assignment->section?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.subject') }}</dt><dd>{{ $assignment->subject?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.teacher') }}</dt><dd>{{ $assignment->teacher?->full_name ?? $assignment->teacher?->user?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.group') }}</dt><dd>{{ $assignment->studentGroup?->name ?? __('a1.every_student') }}</dd></div>
</x-ui.detail>
@endsection
