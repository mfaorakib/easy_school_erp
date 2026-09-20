@extends('layouts.admin')
@section('title', __('ui.qb_questions'))

@section('content')
<div class="page-head"><h1>{{ __('ui.qb_questions') }}</h1>
    <div class="actions">
        <a href="{{ route('qb.uploads.index') }}" class="btn btn-ghost">{{ __('ui.qb_ai_generate') }}</a>
        <a href="{{ route('qb.questions.create', ['qb_chapter_id' => $chapterId]) }}" class="btn">+ {{ __('ui.add') }}</a>
    </div>
</div>

<div class="card">
    <form method="GET" action="{{ route('qb.questions.index') }}" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
        <select name="qb_chapter_id" onchange="this.form.submit()">
            <option value="">{{ __('ui.qb_chapters') }}: {{ __('ui.all') }}</option>
            @foreach($chapters as $c)<option value="{{ $c->id }}" {{ (string) $chapterId === (string) $c->id ? 'selected' : '' }}>{{ $c->schoolClass->name ?? '' }} — {{ $c->subject->name ?? '' }} — {{ $c->name }}</option>@endforeach
        </select>
        <select name="type" onchange="this.form.submit()">
            <option value="">{{ __('ui.type') }}: {{ __('ui.all') }}</option>
            <option value="mcq" {{ $type === 'mcq' ? 'selected' : '' }}>MCQ</option>
            <option value="true_false" {{ $type === 'true_false' ? 'selected' : '' }}>{{ __('ui.true_false') }}</option>
            <option value="theory" {{ $type === 'theory' ? 'selected' : '' }}>{{ __('ui.theory') }}</option>
        </select>
        <select name="status" onchange="this.form.submit()">
            <option value="">{{ __('ui.status') }}: {{ __('ui.all') }}</option>
            <option value="approved" {{ $status === 'approved' ? 'selected' : '' }}>{{ __('ui.approved') }}</option>
            <option value="pending" {{ $status === 'pending' ? 'selected' : '' }}>{{ __('ui.pending_review') }}</option>
        </select>
    </form>
</div>

<div class="card">
    @if($questions->isEmpty())
        <div class="empty">{{ __('ui.no_records') }}</div>
    @else
    <div class="overflow-x-auto">
    <table>
        <thead>
            <tr>
                <th>{{ __('ui.question') }}</th>
                <th>{{ __('ui.type') }}</th>
                <th>{{ __('ui.qb_marks') }}</th>
                <th>{{ __('ui.qb_difficulty') }}</th>
                <th>{{ __('ui.status') }}</th>
                <th>{{ __('ui.actions') }}</th>
            </tr>
        </thead>
        <tbody>
        @foreach($questions as $q)
            <tr>
                <td style="max-width:360px">{{ \Illuminate\Support\Str::limit($q->question_text, 90) }}</td>
                <td>{{ strtoupper($q->type) }}</td>
                <td>{{ $q->marks }}</td>
                <td>{{ ucfirst($q->difficulty) }}</td>
                <td>
                    @if($q->isPendingReview())
                        <span class="badge" style="background:#fef3c7">{{ __('ui.pending_review') }}</span>
                    @else
                        <span class="badge">{{ __('ui.approved') }}</span>
                    @endif
                </td>
                <td class="actions">
                    @if($q->isPendingReview())
                        <form method="POST" action="{{ route('qb.questions.approve', $q) }}" style="display:inline">
                            @csrf<button class="btn btn-sm">{{ __('ui.approve') }}</button>
                        </form>
                    @endif
                    <a href="{{ route('qb.questions.edit', $q) }}" class="btn btn-sm btn-ghost">{{ __('ui.edit') }}</a>
                    <form method="POST" action="{{ route('qb.questions.destroy', $q) }}" onsubmit="return confirm('{{ __('ui.delete') }}?')" style="display:inline">
                        @csrf @method('DELETE')<button class="btn btn-sm btn-danger">{{ __('ui.delete') }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div style="margin-top:1rem">{{ $questions->links() }}</div>
    @endif
</div>
@endsection
