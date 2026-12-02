@extends('layouts.admin')
@section('title', __('ui.results'))

@section('content')
@php $key = $attempt->statusKey(); @endphp
<x-ui.page-head :title="$attempt->exam?->title ?? __('ui.results')" :subtitle="__('ui.results')" :back="route('onlineexam.student.index')" />

<x-ui.detail>
    <div><dt>{{ __('ui.total_marks') }}</dt><dd>{{ ($attempt->total_marks + 0) }} / {{ $attempt->exam ? $attempt->exam->totalMarks() + 0 : 0 }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd>
        <x-ui.badge :tone="['in_progress' => 'info', 'awaiting' => 'warning', 'marked' => 'success'][$key]"
                    :label="['in_progress' => __('a6.status_in_progress'), 'awaiting' => __('ui.awaiting_marking'), 'marked' => __('a6.status_marked')][$key]" />
    </dd></div>
    <div><dt>{{ __('a6.submitted_at') }}</dt><dd>{{ $attempt->submitted_at ? $attempt->submitted_at->format('d M Y, h:i A') : '—' }}</dd></div>
</x-ui.detail>

<x-ui.table :title="__('ui.questions')">
    <x-slot:head>
        <th>{{ __('ui.question') }}</th>
        <th>{{ __('ui.your_answer') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-num">{{ __('ui.marks') }}</th>
    </x-slot:head>
    @foreach($attempt->answers as $answer)
        @php $q = $answer->question; @endphp
        <x-ui.tr :loop="$loop">
            <td>
                <div class="ui-cell-title">{{ $q?->question }}</div>
                <div class="ui-cell-sub">{{ $q ? __('a6.type_'.$q->type) : '' }}</div>
            </td>
            <td>
                @if($q && $q->isMcq())
                    {{ $q->options->whereIn('id', collect($answer->selected_options ?? []))->pluck('title')->implode(', ') ?: '—' }}
                @elseif($q && $q->isTrueFalse())
                    {{ ! is_null($answer->bool_answer) ? ($answer->bool_answer ? __('ui.true') : __('ui.false')) : '—' }}
                @else
                    {{ $answer->text_answer ?: '—' }}
                @endif
            </td>
            <td>
                @if(is_null($answer->obtain_marks))
                    <x-ui.badge tone="warning" :label="__('ui.awaiting_marking')" />
                @elseif($answer->is_correct)
                    <x-ui.badge tone="success" :label="__('a6.correct')" />
                @else
                    <x-ui.badge tone="danger" :label="__('a6.wrong')" />
                @endif
            </td>
            <td class="col-num">{{ is_null($answer->obtain_marks) ? '—' : $answer->obtain_marks + 0 }} / {{ $q ? $q->marks + 0 : 0 }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
