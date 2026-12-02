@extends('layouts.admin')
@section('title', __('ui.online_exam').' — '.__('ui.results'))

@section('content')
<x-ui.page-head :title="__('ui.online_exam').' — '.__('ui.results')" />

<x-ui.table :paginator="$attempts" search trash selectable
            :bulk="route('onlineexam.results.bulk')" bulk-can="online_exam.delete">
    <x-slot:filters>
        <x-form.select name="exam_id" :value="request('exam_id')" :placeholder="__('ui.exams')" :options="$exams" />
        <x-form.select name="status" :value="request('status')" :placeholder="__('ui.status')"
                       :options="['in_progress' => __('a6.status_in_progress'), 'awaiting' => __('ui.awaiting_marking'), 'marked' => __('a6.status_marked')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.students') }}</th>
        <th>{{ __('ui.exams') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-num">{{ __('ui.total_marks') }}</th>
        <th>{{ __('a6.submitted_at') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($attempts as $attempt)
        @php
            $exam = $attempt->exam;
            $full = $examTotals->get($attempt->online_exam_id)?->totalMarks();
            $key = $attempt->statusKey();
        @endphp
        <x-ui.tr :loop="$loop" :row="$attempt">
            <td>
                <div class="ui-cell-title">{{ $attempt->student?->full_name ?? '—' }}</div>
                <div class="ui-cell-sub">{{ $attempt->student?->admission_no }}</div>
            </td>
            <td>{{ $exam?->title ?? '—' }}</td>
            <td>
                <x-ui.badge :tone="['in_progress' => 'info', 'awaiting' => 'warning', 'marked' => 'success'][$key]"
                            :label="['in_progress' => __('a6.status_in_progress'), 'awaiting' => __('ui.awaiting_marking'), 'marked' => __('a6.status_marked')][$key]" />
            </td>
            <td class="col-num">{{ $attempt->isSubmitted() ? ($attempt->total_marks + 0).' / '.($full !== null ? $full + 0 : '—') : '—' }}</td>
            <td>{{ $attempt->submitted_at ? $attempt->submitted_at->format('d M Y, h:i A') : '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('onlineexam.results.show', $attempt)" view-can="online_exam.view"
                    :delete="route('onlineexam.results.destroy', $attempt)" delete-can="online_exam.delete"
                    :restore="route('onlineexam.results.restore', $attempt->id)"
                    :force="route('onlineexam.results.force', $attempt->id)"
                    :trashed="$attempt->trashed()" :name="$attempt->student?->full_name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
