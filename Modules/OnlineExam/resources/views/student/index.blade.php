@extends('layouts.admin')
@section('title', __('ui.my_exams'))

@section('content')
<x-ui.page-head :title="__('ui.my_exams')" />

@if(! $student)
    <div class="card"><x-ui.empty :text="__('a6.student_only')" /></div>
@elseif($exams === null)
    <div class="card"><x-ui.empty :text="__('a6.no_enrolment')" /></div>
@else
<x-ui.table :paginator="$exams" search>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th class="col-num">{{ __('ui.marks') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($exams as $exam)
        @php
            $attempt = $attempts[$exam->id] ?? null;
            $window = $exam->windowState();
            $state = match (true) {
                $attempt?->trashed() => 'removed',
                $attempt === null => $window,          // open | upcoming | closed
                default => $attempt->statusKey(),       // in_progress | awaiting | marked
            };
        @endphp
        <x-ui.tr :loop="$loop" :row="$exam">
            <td>
                <div class="ui-cell-title">{{ $exam->title }}</div>
                <div class="ui-cell-sub">{{ $exam->subject?->name ?? '—' }}</div>
            </td>
            <td>
                {{ $exam->exam_date ? $exam->exam_date->format('d M Y') : '—' }}
                @if($exam->start_time)
                    <div class="ui-cell-sub">{{ \App\Support\ExamTime::range($exam->start_time, $exam->end_time, \App\Support\ExamTime::time($exam->start_time)) }}</div>
                @endif
                @if($exam->duration_minutes)
                    <div class="ui-cell-sub">{{ \App\Support\ExamTime::duration((int) $exam->duration_minutes) }}</div>
                @endif
            </td>
            <td class="col-num">{{ $exam->totalMarks() + 0 }}</td>
            <td>
                @switch($state)
                    @case('open')<x-ui.badge tone="success" :label="__('a6.status_open')" />@break
                    @case('upcoming')<x-ui.badge tone="info" :label="__('a6.status_upcoming')" />@break
                    @case('closed')<x-ui.badge tone="danger" :label="__('a6.status_closed')" />@break
                    @case('removed')<x-ui.badge tone="danger" :label="__('a6.status_removed')" />@break
                    @case('in_progress')<x-ui.badge tone="info" :label="__('a6.status_in_progress')" />@break
                    @case('awaiting')<x-ui.badge tone="warning" :label="__('ui.awaiting_marking')" />@break
                    @case('marked')<x-ui.badge tone="success" :label="__('ui.results').': '.($attempt->total_marks + 0)" />@break
                @endswitch
            </td>
            <td class="ui-actions-cell">
                <div class="ui-actions">
                    @if($state === 'open')
                        <a href="{{ route('onlineexam.student.take', $exam) }}" class="btn btn-sm"><i class="fa-solid fa-play" aria-hidden="true"></i>{{ __('ui.take_exam') }}</a>
                    @elseif($state === 'in_progress')
                        <a href="{{ route('onlineexam.student.take', $exam) }}" class="btn btn-sm"><i class="fa-solid fa-forward" aria-hidden="true"></i>{{ __('a6.resume') }}</a>
                    @elseif(in_array($state, ['awaiting', 'marked'], true))
                        <x-ui.row-actions :view="route('onlineexam.student.result', $attempt)" />
                    @else
                        <span class="ui-cell-sub">—</span>
                    @endif
                </div>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endif
@endsection
