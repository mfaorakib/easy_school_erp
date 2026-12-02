@extends('layouts.admin')
@section('title', $upload->original_filename)

@section('content')
@php $stall = $upload->stalledReason(); @endphp
<x-ui.page-head :title="$upload->original_filename" :subtitle="__('ui.qb_ai_generate')" :back="route('qb.uploads.index')" />

@if($stall)
    <div class="card" role="alert" style="border-color:var(--warning);background:var(--warning-soft);color:var(--text)">
        <strong><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> {{ __('a6.worker_title') }}</strong>
        <p style="margin:.35rem 0 0">{{ __('a6.stalled_'.$stall) }} {{ __('a6.worker_help') }}</p>
    </div>
@endif

<x-ui.detail>
    <div><dt>{{ __('ui.qb_chapters') }}</dt><dd>{{ $upload->schoolClass->name ?? '' }} — {{ $upload->subject->name ?? '' }} — {{ $upload->chapter->name ?? '' }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$upload->status" :label="__('a6.upload_'.$upload->status)" /></dd></div>
    <div><dt>{{ __('ui.type') }}</dt><dd>{{ strtoupper($upload->question_type) }}</dd></div>
    <div><dt>{{ __('ui.qb_how_many') }}</dt><dd>{{ $upload->requested_count }}</dd></div>
    <div><dt>{{ __('ui.qb_difficulty') }}</dt><dd>{{ ucfirst($upload->difficulty) }}</dd></div>
    <div><dt>{{ __('a6.uploaded_at') }}</dt><dd>{{ $upload->created_at?->format('d M Y, h:i A') }}</dd></div>
    @if($upload->status === 'failed')
        <div class="is-wide"><dt>{{ __('a6.failure_reason') }}</dt><dd style="color:var(--danger)">{{ $upload->friendlyError() }}</dd></div>
    @elseif(! in_array($upload->status, ['completed'], true) && ! $stall)
        <div class="is-wide"><dt>{{ __('ui.status') }}</dt><dd style="font-weight:500">{{ __('ui.qb_still_processing') }}</dd></div>
    @endif
</x-ui.detail>

<x-ui.table :paginator="$questions" :title="__('ui.qb_ai_drafts')" :empty="__('a6.no_drafts_yet')">
    <x-slot:head>
        <th>{{ __('ui.question') }}</th>
        <th>{{ __('ui.answer') }}</th>
        <th class="col-num">{{ __('ui.qb_marks') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($questions as $q)
        <x-ui.tr :loop="$loop" :row="$q">
            <td>{{ \Illuminate\Support\Str::limit($q->question_text, 100) }}</td>
            <td>{{ \Illuminate\Support\Str::limit($q->answer_text, 60) }}</td>
            <td class="col-num">{{ $q->marks }}</td>
            <td>
                @if($q->isPendingReview())<x-ui.badge tone="warning" :label="__('ui.pending_review')" />@else<x-ui.badge tone="success" :label="__('ui.approved')" />@endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('qb.questions.show', $q)" view-can="qbank.view" :edit="route('qb.questions.edit', $q)" edit-can="qbank.edit">
                    @if($q->isPendingReview())
                        @can('qbank.edit')
                            <form method="POST" action="{{ route('qb.questions.approve', $q) }}">
                                @csrf
                                <button type="submit" class="ui-act is-extra" title="{{ __('ui.approve') }}" aria-label="{{ __('ui.approve') }}"><i class="fa-solid fa-check" aria-hidden="true"></i><span>{{ __('ui.approve') }}</span></button>
                            </form>
                        @endcan
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
