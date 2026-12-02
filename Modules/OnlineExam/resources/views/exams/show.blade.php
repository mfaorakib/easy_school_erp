@extends('layouts.admin')
@section('title', __('ui.online_exam'))

@section('content')
<x-ui.page-head :title="$exam->title" :subtitle="__('ui.online_exam')" :back="route('onlineexam.exams.index')">
    @can('online_exam.edit')
        <a href="{{ route('onlineexam.exams.questions', $exam) }}" class="btn btn-ghost"><i class="fa-solid fa-list-check" aria-hidden="true"></i>{{ __('ui.assign_questions') }}</a>
        <a href="{{ route('onlineexam.exams.edit', $exam) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
    @can('online_exam.view')
        <a href="{{ route('onlineexam.results.index', ['exam_id' => $exam->id]) }}" class="btn btn-ghost"><i class="fa-solid fa-square-poll-vertical" aria-hidden="true"></i>{{ __('ui.results') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.classes') }} / {{ __('ui.sections') }}</dt><dd>{{ $exam->schoolClass?->name }} / {{ $exam->section?->name }}</dd></div>
    <div><dt>{{ __('ui.subjects') }}</dt><dd>{{ $exam->subject?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.date') }}</dt><dd>{{ $exam->exam_date ? $exam->exam_date->format('d M Y') : '—' }}</dd></div>
    <div><dt>{{ __('a6.time') }}</dt><dd>{{ \App\Support\ExamTime::range($exam->start_time, $exam->end_time) }}</dd></div>
    <div><dt>{{ __('a6.duration') }}</dt><dd>{{ \App\Support\ExamTime::duration($exam->duration_minutes ? (int) $exam->duration_minutes : null) }}</dd></div>
    <div><dt>{{ __('ui.total_marks') }}</dt><dd>{{ $totalMarks + 0 }}</dd></div>
    <div><dt>{{ __('ui.questions') }}</dt><dd>{{ $questionCount }}</dd></div>
    <div><dt>{{ __('a6.attempts') }}</dt><dd>{{ $exam->attempts_count }}</dd></div>
    <div><dt>{{ __('ui.auto_mark') }}</dt><dd><x-ui.badge :status="$exam->auto_mark ? 'yes' : 'no'" :label="$exam->auto_mark ? __('a6.yes') : __('a6.no')" /></dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$exam->is_published ? 'published' : 'draft'" :label="$exam->is_published ? __('ui.published') : __('a6.draft')" /></dd></div>
    @if($exam->instruction)
        <div class="is-wide"><dt>{{ __('ui.instruction') }}</dt><dd>{{ $exam->instruction }}</dd></div>
    @endif
</x-ui.detail>

<x-ui.table :paginator="$questions" :title="__('ui.questions')">
    <x-slot:head>
        <th>{{ __('ui.question') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th class="col-num">{{ __('ui.marks') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($questions as $q)
        <x-ui.tr :loop="$loop" :row="$q">
            <td>{{ \Illuminate\Support\Str::limit($q->question, 90) }}</td>
            <td><x-ui.badge tone="info" :label="__('a6.type_'.$q->type)" /></td>
            <td class="col-num">{{ $q->marks + 0 }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('onlineexam.questions.show', $q)" view-can="online_exam.view" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
