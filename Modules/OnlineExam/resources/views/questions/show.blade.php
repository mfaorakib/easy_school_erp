@extends('layouts.admin')
@section('title', __('ui.question_bank'))

@section('content')
<x-ui.page-head :title="\Illuminate\Support\Str::limit($question->question, 60)" :subtitle="__('ui.question_bank')" :back="route('onlineexam.questions.index')">
    @can('online_exam.edit')
        <a href="{{ route('onlineexam.questions.edit', $question) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div class="is-wide"><dt>{{ __('ui.question') }}</dt><dd>{{ $question->question }}</dd></div>
    <div><dt>{{ __('ui.type') }}</dt><dd>{{ __('a6.type_'.$question->type) }}</dd></div>
    <div><dt>{{ __('ui.difficulty') }}</dt><dd>{{ __('a6.difficulty_'.$question->difficulty) }}</dd></div>
    <div><dt>{{ __('ui.marks') }}</dt><dd>{{ $question->marks + 0 }}</dd></div>
    <div><dt>{{ __('ui.question_groups') }}</dt><dd>{{ $question->group?->title ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.classes') }}</dt><dd>{{ $question->schoolClass?->name ?? __('ui.all') }}</dd></div>
    <div><dt>{{ __('ui.sections') }}</dt><dd>{{ $question->section?->name ?? __('ui.all') }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$question->is_active ? 'active' : 'inactive'" /></dd></div>
    @if($question->isTrueFalse())
        <div><dt>{{ __('ui.correct_answer') }}</dt><dd>{{ $question->correct_bool ? __('ui.true') : __('ui.false') }}</dd></div>
    @elseif($question->isFill())
        <div class="is-wide"><dt>{{ __('ui.correct_answer') }}</dt><dd>{{ $question->answer_text ?: '—' }}</dd></div>
    @endif
</x-ui.detail>

@if($question->isMcq())
<x-ui.table :title="__('a6.options')" :serial="true">
    <x-slot:head>
        <th>{{ __('a6.option') }}</th>
        <th>{{ __('a6.correct') }}</th>
    </x-slot:head>
    @foreach($question->options as $opt)
        <x-ui.tr :loop="$loop">
            <td>{{ $opt->title }}</td>
            <td>@if($opt->is_correct)<x-ui.badge tone="success" :label="__('a6.correct')" />@else<span class="ui-cell-sub">—</span>@endif</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endif
@endsection
