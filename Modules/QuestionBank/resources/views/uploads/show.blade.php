@extends('layouts.admin')
@section('title', $upload->original_filename)

@section('content')
<div class="page-head"><h1>{{ $upload->original_filename }}</h1>
    <a href="{{ route('qb.uploads.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

<div class="card">
    <div class="grid">
        <div><label>{{ __('ui.qb_chapters') }}</label><div>{{ $upload->schoolClass->name ?? '' }} — {{ $upload->subject->name ?? '' }} — {{ $upload->chapter->name ?? '' }}</div></div>
        <div><label>{{ __('ui.status') }}</label><div><span class="badge">{{ ucfirst($upload->status) }}</span></div></div>
        <div><label>{{ __('ui.type') }}</label><div>{{ strtoupper($upload->question_type) }}</div></div>
        <div><label>{{ __('ui.qb_how_many') }}</label><div>{{ $upload->requested_count }}</div></div>
    </div>
    @if($upload->status === 'failed')
        <div style="margin-top:1rem" class="badge btn-danger">{{ $upload->error_message }}</div>
    @elseif($upload->status !== 'completed')
        <div class="empty" style="margin-top:1rem">{{ __('ui.qb_still_processing') }}</div>
    @endif
</div>

@if($questions->isNotEmpty())
<div class="card">
    <h3 style="margin-top:0">{{ __('ui.qb_ai_drafts') }} ({{ $questions->count() }})</h3>
    <div class="overflow-x-auto">
    <table>
        <thead><tr><th>{{ __('ui.question') }}</th><th>{{ __('ui.answer') }}</th><th>{{ __('ui.qb_marks') }}</th><th>{{ __('ui.status') }}</th><th></th></tr></thead>
        <tbody>
        @foreach($questions as $q)
            <tr>
                <td style="max-width:320px">{{ \Illuminate\Support\Str::limit($q->question_text, 100) }}</td>
                <td>{{ \Illuminate\Support\Str::limit($q->answer_text, 60) }}</td>
                <td>{{ $q->marks }}</td>
                <td>
                    @if($q->isPendingReview())<span class="badge" style="background:#fef3c7">{{ __('ui.pending_review') }}</span>@else<span class="badge">{{ __('ui.approved') }}</span>@endif
                </td>
                <td class="actions">
                    @if($q->isPendingReview())
                        <form method="POST" action="{{ route('qb.questions.approve', $q) }}" style="display:inline">@csrf<button class="btn btn-sm">{{ __('ui.approve') }}</button></form>
                    @endif
                    <a href="{{ route('qb.questions.edit', $q) }}" class="btn btn-sm btn-ghost">{{ __('ui.edit') }}</a>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</div>
@endif
@endsection
