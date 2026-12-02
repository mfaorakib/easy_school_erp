@extends('layouts.admin')
@section('title', __('ui.exams'))

@section('content')
<x-ui.page-head :title="$exam->name" :subtitle="__('ui.exams')" :back="route('exam.exams.index')">
    @can('examination.edit')
        <a href="{{ route('exam.exams.edit', $exam) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
    <a href="{{ route('exam.schedules.index', ['exam_id' => $exam->id]) }}" class="btn btn-ghost"><i class="fa-regular fa-calendar" aria-hidden="true"></i>{{ __('ui.exam_schedule') }}</a>
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $exam->name }}</dd></div>
    <div><dt>{{ __('a5.type') }}</dt><dd>{{ $exam->type?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('a5.schedules') }}</dt><dd>{{ $exam->schedules_count }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$exam->is_active ? 'active' : 'inactive'" /></dd></div>
</x-ui.detail>
@endsection
