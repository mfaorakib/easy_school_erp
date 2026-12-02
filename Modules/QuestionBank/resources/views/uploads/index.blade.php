@extends('layouts.admin')
@section('title', __('ui.qb_ai_generate'))

@section('content')
<x-ui.page-head :title="__('ui.qb_ai_generate')">
    @can('qbank.view')
        <a href="{{ route('qb.questions.index') }}" class="btn btn-ghost"><i class="fa-solid fa-circle-question" aria-hidden="true"></i>{{ __('ui.qb_questions') }}</a>
    @endcan
    <x-ui.btn-add :href="route('qb.uploads.create')" can="qbank.create" :label="__('ui.qb_upload_pdf')" icon="fa-upload" />
</x-ui.page-head>

@if($stalled)
    <div class="card" role="alert" style="border-color:var(--warning);background:var(--warning-soft);color:var(--text)">
        <strong><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> {{ __('a6.worker_title') }}</strong>
        <p style="margin:.35rem 0 0">{{ __('a6.worker_help') }}</p>
    </div>
@endif

<x-ui.table :paginator="$uploads" search trash selectable
            :bulk="route('qb.uploads.bulk')" bulk-can="qbank.delete">
    <x-slot:filters>
        <x-form.select name="status" :value="request('status')" :placeholder="__('ui.status')"
                       :options="['pending' => __('a6.upload_pending'), 'processing' => __('a6.upload_processing'), 'completed' => __('a6.upload_completed'), 'failed' => __('a6.upload_failed')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.qb_chapters') }}</th>
        <th>{{ __('ui.file') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-num">{{ __('ui.qb_questions') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($uploads as $u)
        @php $stall = $u->stalledReason(); @endphp
        <x-ui.tr :loop="$loop" :row="$u">
            <td>
                <div class="ui-cell-title">{{ $u->chapter->name ?? '—' }}</div>
                <div class="ui-cell-sub">{{ $u->schoolClass->name ?? '' }} — {{ $u->subject->name ?? '' }}</div>
            </td>
            <td style="overflow-wrap:anywhere">{{ $u->original_filename }}</td>
            <td>{{ strtoupper($u->question_type) }}</td>
            <td>
                <x-ui.badge :status="$u->status" :label="__('a6.upload_'.$u->status)" />
                @if($u->status === 'failed')
                    <div class="ui-cell-sub" style="color:var(--danger)">{{ $u->friendlyError() }}</div>
                @elseif($stall)
                    <div class="ui-cell-sub" style="color:var(--warning)">{{ __('a6.stalled_'.$stall) }}</div>
                @endif
            </td>
            <td class="col-num">{{ $u->questions_count }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('qb.uploads.show', $u)" view-can="qbank.view"
                    :delete="route('qb.uploads.destroy', $u)" delete-can="qbank.delete"
                    :restore="route('qb.uploads.restore', $u->id)"
                    :force="route('qb.uploads.force', $u->id)"
                    :trashed="$u->trashed()" :name="$u->original_filename" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
