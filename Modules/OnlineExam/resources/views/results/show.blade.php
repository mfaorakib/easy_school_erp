@extends('layouts.admin')
@section('title', __('ui.results'))

@section('content')
@php
    $key = $attempt->statusKey();
    $examTotal = $attempt->exam ? $attempt->exam->totalMarks() : 0;
@endphp
<x-ui.page-head :title="($attempt->student?->full_name ?? '—').' — '.($attempt->exam?->title ?? '—')" :subtitle="__('ui.results')" :back="route('onlineexam.results.index')" />

<x-ui.detail>
    <div><dt>{{ __('ui.students') }}</dt><dd>{{ $attempt->student?->full_name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.exams') }}</dt><dd>{{ $attempt->exam?->title ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.total_marks') }}</dt><dd>{{ $attempt->isSubmitted() ? ($attempt->total_marks + 0).' / '.($examTotal + 0) : '—' }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd>
        <x-ui.badge :tone="['in_progress' => 'info', 'awaiting' => 'warning', 'marked' => 'success'][$key]"
                    :label="['in_progress' => __('a6.status_in_progress'), 'awaiting' => __('ui.awaiting_marking'), 'marked' => __('a6.status_marked')][$key]" />
    </dd></div>
    <div><dt>{{ __('a6.started_at') }}</dt><dd>{{ $attempt->startedAt()->format('d M Y, h:i A') }}</dd></div>
    <div><dt>{{ __('a6.submitted_at') }}</dt><dd>{{ $attempt->submitted_at ? $attempt->submitted_at->format('d M Y, h:i A') : '—' }}</dd></div>
</x-ui.detail>

@can('online_exam.edit')
<x-form :action="route('onlineexam.results.mark', $attempt)" method="PUT" :card="false" :grid="false" :submit="__('ui.mark_answer')" :cancel="route('onlineexam.results.index')">
    <x-ui.table :title="__('ui.questions')">
        <x-slot:head>
            <th>{{ __('ui.questions') }}</th>
            <th>{{ __('ui.your_answer') }}</th>
            <th>{{ __('ui.status') }}</th>
            <th class="col-num">{{ __('ui.marks') }}</th>
        </x-slot:head>
        @foreach($attempt->answers as $answer)
            @php $question = $answer->question; @endphp
            <x-ui.tr :loop="$loop">
                <td>
                    <div class="ui-cell-title">{{ $question->question }}</div>
                    <div class="ui-cell-sub">{{ __('a6.type_'.$question->type) }} · {{ __('ui.marks') }}: {{ $question->marks + 0 }}</div>
                </td>
                <td>
                    @if($question->isMcq())
                        @php
                            $selected = $answer->selected_options ?: [];
                            $titles = $question->options->whereIn('id', $selected)->pluck('title')->all();
                        @endphp
                        {{ $titles ? implode(', ', $titles) : '—' }}
                    @elseif($question->isTrueFalse())
                        {{ $answer->bool_answer === null ? '—' : ($answer->bool_answer ? __('ui.true') : __('ui.false')) }}
                    @else
                        {{ $answer->text_answer ?: '—' }}
                    @endif
                </td>
                <td>
                    @if($answer->is_correct === true)
                        <x-ui.badge tone="success" :label="__('a6.correct')" />
                    @elseif($answer->is_correct === false)
                        <x-ui.badge tone="danger" :label="__('a6.wrong')" />
                    @elseif($answer->obtain_marks === null)
                        <x-ui.badge tone="warning" :label="__('ui.awaiting_marking')" />
                    @else
                        —
                    @endif
                </td>
                <td class="col-num">
                    @if($question->isFill() || $answer->obtain_marks === null)
                        <x-form.input :name="'marks['.$answer->id.']'" type="number" step="0.5" min="0" :max="$question->marks + 0"
                                      :value="$answer->obtain_marks === null ? '' : $answer->obtain_marks + 0" :suffix="'/ '.($question->marks + 0)" />
                    @else
                        {{ $answer->obtain_marks + 0 }} / {{ $question->marks + 0 }}
                    @endif
                </td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
</x-form>
@else
<x-ui.table :title="__('ui.questions')">
    <x-slot:head>
        <th>{{ __('ui.questions') }}</th>
        <th>{{ __('ui.your_answer') }}</th>
        <th class="col-num">{{ __('ui.marks') }}</th>
    </x-slot:head>
    @foreach($attempt->answers as $answer)
        <x-ui.tr :loop="$loop">
            <td>{{ $answer->question->question }}</td>
            <td>{{ $answer->text_answer ?: '—' }}</td>
            <td class="col-num">{{ $answer->obtain_marks === null ? '—' : $answer->obtain_marks + 0 }} / {{ $answer->question->marks + 0 }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endcan
@endsection
