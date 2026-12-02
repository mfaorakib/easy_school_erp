@extends('layouts.admin')
@section('title', $paper->name)

@section('content')
<x-ui.page-head :title="$paper->name" :subtitle="__('ui.qb_papers')" :back="route('qb.papers.index')">
    @can('qbank.view')
        <a href="{{ route('qb.papers.print', $paper) }}" target="_blank" rel="noopener" class="btn btn-ghost"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('ui.print') }}</a>
        <a href="{{ route('qb.papers.pdf', $paper) }}" target="_blank" rel="noopener" class="btn"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('ui.download_pdf') }}</a>
    @endcan
    @can('qbank.edit')
        <a href="{{ route('qb.papers.edit', $paper) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.classes') }}</dt><dd>{{ $paper->schoolClass->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.subjects') }}</dt><dd>{{ $paper->subject->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.date') }}</dt><dd>{{ $paper->exam_date ? $paper->exam_date->format('d M Y') : '—' }}</dd></div>
    <div><dt>{{ __('ui.qb_total_marks') }}</dt><dd>{{ $paper->total_marks }}</dd></div>
    <div><dt>{{ __('ui.qb_duration') }}</dt><dd>{{ $paper->duration_minutes ? $paper->duration_minutes.' '.__('ui.qb_minutes') : '—' }}</dd></div>
    <div><dt>{{ __('ui.qb_questions') }}</dt><dd>{{ $questionCount }}</dd></div>
    @if($paper->instructions)
        <div class="is-wide"><dt>{{ __('ui.qb_instructions') }}</dt><dd style="font-weight:500">{{ $paper->instructions }}</dd></div>
    @endif
</x-ui.detail>

<x-ui.table :paginator="$questions" :title="__('ui.qb_questions')">
    <x-slot:head>
        <th>{{ __('ui.question') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th class="col-num">{{ __('ui.qb_marks') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($questions as $q)
        <x-ui.tr :loop="$loop">
            <td>{{ \Illuminate\Support\Str::limit($q->question_text, 100) }}</td>
            <td><x-ui.badge tone="info" :label="strtoupper(str_replace('_', '/', $q->type))" /></td>
            <td class="col-num">{{ $paper->marksFor($q) }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('qb.questions.show', $q)" view-can="qbank.view" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
