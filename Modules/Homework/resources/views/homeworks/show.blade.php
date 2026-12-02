@extends('layouts.admin')
@section('title', __('ui.homework'))

@section('content')
<x-ui.page-head :title="$homework->title" :subtitle="__('ui.homework')" :back="route('homework.homeworks.index')">
    @can('homework.edit')
        <a href="{{ route('homework.homeworks.edit', $homework) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
    @can('homework.evaluate')
        <a href="{{ route('homework.evaluate.index', ['homework_id' => $homework->id]) }}" class="btn btn-ghost"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i>{{ __('ui.homework_evaluation') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $homework->title }}</dd></div>
    <div><dt>{{ __('ui.classes') }}</dt><dd>{{ optional($homework->schoolClass)->name ?? '—' }} / {{ optional($homework->section)->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.subjects') }}</dt><dd>{{ optional($homework->subject)->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.teacher') }}</dt><dd>{{ optional($homework->teacher)->displayName() ?? '—' }}</dd></div>
    <div><dt>{{ __('a5.homework_date') }}</dt><dd>{{ optional($homework->homework_date)->format('d M Y') }}</dd></div>
    <div><dt>{{ __('a5.submission_date') }}</dt><dd>{{ optional($homework->submission_date)->format('d M Y') }}</dd></div>
    <div><dt>{{ __('a5.evaluation_marks') }}</dt><dd>{{ $homework->evaluation_marks !== null ? (0 + $homework->evaluation_marks) : '—' }}</dd></div>
    <div><dt>{{ __('a5.evaluated') }}</dt><dd>{{ $homework->completed_count }} / {{ $homework->students_count }}</dd></div>
    <div class="is-wide"><dt>{{ __('ui.description') }}</dt><dd>{!! nl2br(e($homework->description ?: '—')) !!}</dd></div>
</x-ui.detail>
@endsection
