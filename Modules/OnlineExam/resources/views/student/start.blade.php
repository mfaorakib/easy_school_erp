@extends('layouts.admin')
@section('title', $exam->title)

@section('content')
<x-ui.page-head :title="$exam->title" :subtitle="__('ui.take_exam')" :back="route('onlineexam.student.index')" />

<x-ui.detail>
    <div><dt>{{ __('ui.subjects') }}</dt><dd>{{ $exam->subject?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.date') }}</dt><dd>{{ $exam->exam_date ? $exam->exam_date->format('d M Y') : '—' }}</dd></div>
    <div><dt>{{ __('a6.time') }}</dt><dd>{{ \App\Support\ExamTime::range($exam->start_time, $exam->end_time) }}</dd></div>
    <div><dt>{{ __('a6.duration') }}</dt><dd>{{ \App\Support\ExamTime::duration($exam->duration_minutes ? (int) $exam->duration_minutes : null, __('a6.no_time_limit')) }}</dd></div>
    <div><dt>{{ __('ui.questions') }}</dt><dd>{{ $exam->questions_count }}</dd></div>
    <div><dt>{{ __('ui.total_marks') }}</dt><dd>{{ $exam->totalMarks() + 0 }}</dd></div>
    @if($exam->instruction)
        <div class="is-wide"><dt>{{ __('ui.instruction') }}</dt><dd style="font-weight:500">{{ $exam->instruction }}</dd></div>
    @endif
</x-ui.detail>

<x-form :action="route('onlineexam.student.start', $exam)" :cancel="route('onlineexam.student.index')" :submit="__('a6.start_exam')">
    <div class="es-field col-12">
        <p style="margin:0">
            @if($exam->duration_minutes)
                {{ __('a6.start_warning_timed', ['minutes' => $exam->duration_minutes]) }}
            @else
                {{ __('a6.start_warning') }}
            @endif
        </p>
    </div>
</x-form>
@endsection
