@extends('layouts.admin')
@section('title', __('a5.lesson_topics'))

@section('content')
<x-ui.page-head :title="$topic->title" :subtitle="__('a5.topic')" :back="route('lesson.topics.index', ['lesson_id' => $topic->lesson_id])">
    @can('lesson.edit')
        <a href="{{ route('lesson.topics.edit', $topic) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('a5.title') }}</dt><dd>{{ $topic->title }}</dd></div>
    <div><dt>{{ __('a5.lesson') }}</dt><dd><a href="{{ route('lesson.lessons.show', $topic->lesson_id) }}">{{ optional($topic->lesson)->title ?? '—' }}</a></dd></div>
    <div><dt>{{ __('ui.classes') }}</dt><dd>{{ optional(optional($topic->lesson)->schoolClass)->name ?? '—' }} / {{ optional(optional($topic->lesson)->section)->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.subjects') }}</dt><dd>{{ optional(optional($topic->lesson)->subject)->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :tone="$topic->is_complete ? 'success' : 'warning'">{{ $topic->is_complete ? __('a5.complete') : __('a5.pending') }}</x-ui.badge></dd></div>
    <div><dt>{{ __('a5.completed_on') }}</dt><dd>{{ $topic->completed_on ? $topic->completed_on->format('d M Y') : '—' }}</dd></div>
</x-ui.detail>
@endsection
