@extends('layouts.admin')
@section('title', __('ui.qb_questions'))

@section('content')
<x-ui.page-head :title="\Illuminate\Support\Str::limit($question->question_text, 60)" :subtitle="__('ui.qb_questions')" :back="route('qb.questions.index')">
    @if($question->isPendingReview())
        @can('qbank.edit')
            <form method="POST" action="{{ route('qb.questions.approve', $question) }}" style="display:inline">
                @csrf
                <button type="submit" class="btn"><i class="fa-solid fa-check" aria-hidden="true"></i>{{ __('ui.approve') }}</button>
            </form>
        @endcan
    @endif
    @can('qbank.edit')
        <a href="{{ route('qb.questions.edit', $question) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div class="is-wide"><dt>{{ __('ui.question') }}</dt><dd>{{ $question->question_text }}</dd></div>
    <div><dt>{{ __('ui.qb_chapters') }}</dt><dd>{{ $question->chapter?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.classes') }}</dt><dd>{{ $question->schoolClass?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.subjects') }}</dt><dd>{{ $question->subject?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.type') }}</dt><dd>{{ strtoupper(str_replace('_', '/', $question->type)) }}</dd></div>
    <div><dt>{{ __('ui.qb_marks') }}</dt><dd>{{ $question->marks }}</dd></div>
    <div><dt>{{ __('ui.qb_difficulty') }}</dt><dd>{{ ucfirst($question->difficulty) }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd>
        @if($question->isPendingReview())<x-ui.badge tone="warning" :label="__('ui.pending_review')" />@else<x-ui.badge tone="success" :label="__('ui.approved')" />@endif
    </dd></div>
    <div><dt>{{ __('a6.source') }}</dt><dd>{{ $question->source === 'ai' ? __('a6.source_ai') : __('a6.source_manual') }}</dd></div>
    <div class="is-wide"><dt>{{ __('ui.answer') }}</dt><dd>{{ $question->answer_text }}</dd></div>
</x-ui.detail>

@if($question->type === 'mcq')
<x-ui.table :title="__('ui.qb_options')">
    <x-slot:head>
        <th>{{ __('ui.qb_option') }}</th>
        <th>{{ __('a6.correct') }}</th>
    </x-slot:head>
    @foreach($question->options as $opt)
        <x-ui.tr :loop="$loop">
            <td>{{ $opt->option_text }}</td>
            <td>@if($opt->is_correct)<x-ui.badge tone="success" :label="__('a6.correct')" />@else<span class="ui-cell-sub">—</span>@endif</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endif
@endsection
