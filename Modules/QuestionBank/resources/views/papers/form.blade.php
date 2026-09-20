@extends('layouts.admin')
@section('title', __('ui.qb_create_paper'))

@section('content')
<div class="page-head"><h1>{{ __('ui.qb_create_paper') }}</h1>
    <a href="{{ route('qb.papers.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

<div class="card form-full">
    <form method="GET" action="{{ route('qb.papers.create') }}">
        <label>{{ __('ui.classes') }} *</label>
        <select name="class_id" required>
            <option value="">—</option>
            @foreach($classes as $c)<option value="{{ $c->id }}" {{ (string) $classId === (string) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>@endforeach
        </select>
        <label style="margin-top:.75rem">{{ __('ui.subjects') }} *</label>
        <select name="subject_id" required>
            <option value="">—</option>
            @foreach($subjects as $s)<option value="{{ $s->id }}" {{ (string) $subjectId === (string) $s->id ? 'selected' : '' }}>{{ $s->name }}</option>@endforeach
        </select>
        <div style="margin-top:1rem"><button class="btn">{{ __('ui.search') }}</button></div>
    </form>
</div>

@if($classId && $subjectId)
<div class="card form-full">
    <form method="POST" action="{{ route('qb.papers.store') }}">
        @csrf
        <input type="hidden" name="class_id" value="{{ $classId }}">
        <input type="hidden" name="subject_id" value="{{ $subjectId }}">

        <label>{{ __('ui.name') }} *</label>
        <input name="name" required placeholder="e.g. Half-Yearly Exam 2026 — Physics">
        @error('name')<small class="badge btn-danger">{{ $message }}</small>@enderror

        <div class="grid" style="margin-top:.75rem">
            <div><label>{{ __('ui.date') }} ({{ __('ui.optional') }})</label>
                <input type="date" name="exam_date" value="{{ old('exam_date') }}">
                @error('exam_date')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.qb_total_marks') }} *</label>
                <input type="number" name="total_marks" min="1" max="1000" required>
                @error('total_marks')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.qb_duration') }}</label>
                <input type="number" name="duration_minutes" min="1" max="600" placeholder="{{ __('ui.optional') }}">
            </div>
        </div>

        <label style="margin-top:.75rem">{{ __('ui.qb_instructions') }}</label>
        <textarea name="instructions" rows="2"></textarea>

        <label style="margin-top:1rem;display:block">{{ __('ui.qb_build_mode') }}</label>
        <div style="display:flex;gap:1.5rem;margin-top:.35rem">
            <label style="display:flex;gap:.4rem;align-items:center"><input type="radio" name="mode" value="manual" checked onchange="qbToggleMode()"> {{ __('ui.qb_manual') }}</label>
            <label style="display:flex;gap:.4rem;align-items:center"><input type="radio" name="mode" value="auto" onchange="qbToggleMode()"> {{ __('ui.qb_auto') }}</label>
        </div>

        <div id="qb-mode-manual" style="margin-top:1rem">
            @if($questions->isEmpty())
                <div class="empty">{{ __('ui.qb_no_approved_questions') }}</div>
            @else
            <div class="overflow-x-auto" style="max-height:360px;overflow-y:auto;border:1px solid #e5e7eb;border-radius:.5rem;padding:.5rem">
                @foreach($questions->groupBy('qb_chapter_id') as $chapterQuestions)
                    <div style="font-weight:600;margin:.5rem 0 .25rem">{{ $chapterQuestions->first()->chapter->name ?? '' }}</div>
                    @foreach($chapterQuestions as $q)
                        <label style="display:flex;gap:.5rem;align-items:flex-start;margin:.25rem 0" class="qb-manual-field">
                            <input type="checkbox" name="question_ids[]" value="{{ $q->id }}">
                            <span>{{ \Illuminate\Support\Str::limit($q->question_text, 100) }} <span class="badge">{{ $q->marks }} {{ __('ui.qb_marks') }}</span></span>
                        </label>
                    @endforeach
                @endforeach
            </div>
            @endif
        </div>

        <div id="qb-mode-auto" style="margin-top:1rem;display:none">
            <label>{{ __('ui.qb_chapters') }} *</label>
            @foreach($chapters as $c)
                <label style="display:flex;gap:.5rem;align-items:center;margin:.25rem 0" class="qb-auto-field">
                    <input type="checkbox" name="chapter_ids[]" value="{{ $c->id }}" disabled>
                    {{ $c->name }} <span class="badge">{{ $c->questions_count }} {{ __('ui.qb_questions') }}</span>
                </label>
            @endforeach
            <label style="margin-top:.5rem">{{ __('ui.qb_difficulty') }}</label>
            <select name="auto_difficulty" class="qb-auto-field" disabled>
                <option value="mixed">{{ __('ui.qb_mixed') }}</option>
                <option value="easy">{{ __('ui.qb_easy') }}</option>
                <option value="medium">{{ __('ui.qb_medium') }}</option>
                <option value="hard">{{ __('ui.qb_hard') }}</option>
            </select>
        </div>

        <div style="margin-top:1.25rem"><button class="btn">{{ __('ui.create') }}</button></div>
    </form>
</div>
@endif

<script>
function qbToggleMode() {
    var mode = document.querySelector('input[name="mode"]:checked').value;
    document.getElementById('qb-mode-manual').style.display = mode === 'manual' ? '' : 'none';
    document.getElementById('qb-mode-auto').style.display = mode === 'auto' ? '' : 'none';
    document.querySelectorAll('.qb-auto-field').forEach(function (el) { el.disabled = mode !== 'auto'; });
}
</script>
@endsection
