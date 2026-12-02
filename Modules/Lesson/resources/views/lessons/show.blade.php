@extends('layouts.admin')
@section('title', __('ui.lessons'))

@section('content')
<x-ui.page-head :title="$lesson->title" :subtitle="__('ui.lessons')" :back="route('lesson.lessons.index')">
    @can('lesson.edit')
        <a href="{{ route('lesson.lessons.edit', $lesson) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
    <a href="{{ route('lesson.topics.index', ['lesson_id' => $lesson->id]) }}" class="btn btn-ghost"><i class="fa-solid fa-list-check" aria-hidden="true"></i>{{ __('a5.topics') }}</a>
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $lesson->title }}</dd></div>
    <div><dt>{{ __('ui.classes') }}</dt><dd>{{ optional($lesson->schoolClass)->name ?? '—' }} / {{ optional($lesson->section)->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.subjects') }}</dt><dd>{{ optional($lesson->subject)->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.teacher') }}</dt><dd>{{ optional($lesson->teacher)->displayName() ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.date') }}</dt><dd>{{ $lesson->lesson_date ? $lesson->lesson_date->format('d M Y') : '—' }}</dd></div>
    <div><dt>{{ __('a5.topics') }}</dt><dd>{{ $lesson->completed_count }} / {{ $lesson->topics_count }}</dd></div>
    <div><dt>{{ __('a5.progress') }}</dt><dd><x-ui.badge :tone="$lesson->progress() >= 100 ? 'success' : ($lesson->progress() > 0 ? 'warning' : 'muted')">{{ $lesson->progress() }}%</x-ui.badge></dd></div>
    <div class="is-wide"><dt>{{ __('ui.description') }}</dt><dd>{!! nl2br(e($lesson->description ?: '—')) !!}</dd></div>
</x-ui.detail>
@endsection
