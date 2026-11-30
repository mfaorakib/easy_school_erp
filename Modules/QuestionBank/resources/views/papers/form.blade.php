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
@php
    $mode = old('mode', 'manual');
    $pickedQuestions = array_map('intval', (array) old('question_ids', []));
    $pickedChapters = array_map('intval', (array) old('chapter_ids', []));
@endphp
<div class="card form-full">
    <form method="POST" action="{{ route('qb.papers.store') }}">
        @csrf
        <input type="hidden" name="class_id" value="{{ $classId }}">
        <input type="hidden" name="subject_id" value="{{ $subjectId }}">

        <label>{{ __('ui.name') }} *</label>
        <input name="name" value="{{ old('name') }}" required maxlength="150" placeholder="e.g. Half-Yearly Exam 2026 — Physics">
        @error('name')<small class="badge btn-danger">{{ $message }}</small>@enderror

        <div class="grid" style="margin-top:.75rem">
            <div><label>{{ __('ui.date') }} ({{ __('ui.optional') }})</label>
                <input type="date" name="exam_date" value="{{ old('exam_date') }}" min="2000-01-01" max="2100-12-31">
                @error('exam_date')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.qb_total_marks') }} *</label>
                <input type="number" name="total_marks" id="qb-total-marks" min="1" max="1000" value="{{ old('total_marks') }}" required oninput="qbUpdateMarks()">
                @error('total_marks')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.qb_duration') }}</label>
                <input type="number" name="duration_minutes" min="1" max="600" value="{{ old('duration_minutes') }}" placeholder="{{ __('ui.optional') }}">
                @error('duration_minutes')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
        </div>

        <label style="margin-top:.75rem">{{ __('ui.qb_instructions') }}</label>
        <textarea name="instructions" rows="2" maxlength="5000">{{ old('instructions') }}</textarea>
        @error('instructions')<small class="badge btn-danger">{{ $message }}</small>@enderror

        <label style="margin-top:1rem;display:block">{{ __('ui.qb_build_mode') }}</label>
        <div style="display:flex;gap:1.5rem;margin-top:.35rem">
            <label style="display:flex;gap:.4rem;align-items:center"><input type="radio" name="mode" value="manual" {{ $mode === 'manual' ? 'checked' : '' }} onchange="qbToggleMode()"> {{ __('ui.qb_manual') }}</label>
            <label style="display:flex;gap:.4rem;align-items:center"><input type="radio" name="mode" value="auto" {{ $mode === 'auto' ? 'checked' : '' }} onchange="qbToggleMode()"> {{ __('ui.qb_auto') }}</label>
        </div>

        {{-- Everything inside a mode panel is switched off (and so NOT submitted)
             while the other mode is chosen - see qbToggleMode(). --}}
        <div id="qb-mode-manual" style="margin-top:1rem">
            @if($questions->isEmpty())
                <div class="empty">{{ __('ui.qb_no_approved_questions') }}</div>
            @else
            <div class="overflow-x-auto" style="max-height:360px;overflow-y:auto;border:1px solid #e5e7eb;border-radius:.5rem;padding:.5rem">
                @foreach($questions->groupBy('qb_chapter_id') as $chapterQuestions)
                    <div style="font-weight:600;margin:.5rem 0 .25rem">{{ $chapterQuestions->first()->chapter->name ?? '' }}</div>
                    @foreach($chapterQuestions as $q)
                        <label style="display:flex;gap:.5rem;align-items:flex-start;margin:.25rem 0">
                            <input type="checkbox" class="qb-manual-field" name="question_ids[]" value="{{ $q->id }}" data-marks="{{ $q->marks }}" {{ in_array($q->id, $pickedQuestions, true) ? 'checked' : '' }} onchange="qbUpdateMarks()">
                            <span>{{ \Illuminate\Support\Str::limit($q->question_text, 100) }} <span class="badge">{{ $q->marks }} {{ __('ui.qb_marks') }}</span></span>
                        </label>
                    @endforeach
                @endforeach
            </div>
            <div id="qb-marks-sum" style="margin-top:.5rem;font-weight:600"></div>
            @endif
            @error('question_ids')<small class="badge btn-danger">{{ $message }}</small>@enderror
            @error('question_ids.*')<small class="badge btn-danger">{{ $message }}</small>@enderror
        </div>

        <div id="qb-mode-auto" style="margin-top:1rem;display:none">
            <label>{{ __('ui.qb_chapters') }} *</label>
            @foreach($chapters as $c)
                <label style="display:flex;gap:.5rem;align-items:center;margin:.25rem 0">
                    <input type="checkbox" class="qb-auto-field" name="chapter_ids[]" value="{{ $c->id }}" {{ in_array($c->id, $pickedChapters, true) ? 'checked' : '' }}>
                    {{ $c->name }} <span class="badge">{{ $c->questions_count }} {{ __('ui.qb_questions') }}</span>
                </label>
            @endforeach
            @error('chapter_ids')<small class="badge btn-danger">{{ $message }}</small>@enderror
            @error('chapter_ids.*')<small class="badge btn-danger">{{ $message }}</small>@enderror
            <label style="margin-top:.5rem">{{ __('ui.qb_difficulty') }}</label>
            <select name="auto_difficulty" class="qb-auto-field">
                @foreach(['mixed' => __('ui.qb_mixed'), 'easy' => __('ui.qb_easy'), 'medium' => __('ui.qb_medium'), 'hard' => __('ui.qb_hard')] as $val => $label)
                    <option value="{{ $val }}" {{ old('auto_difficulty', 'mixed') === $val ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div style="margin-top:1.25rem"><button class="btn">{{ __('ui.create') }}</button></div>
    </form>
</div>
@endif

<script>
// Turns the manual / auto panels on and off. A hidden panel is also DISABLED,
// because a disabled control is not submitted: auto mode never posts the manual
// question boxes, and manual mode never posts chapters or a difficulty.
function qbToggleMode() {
    var checked = document.querySelector('input[name="mode"]:checked');
    if (!checked) { return; }
    var mode = checked.value;
    [['manual', 'qb-mode-manual'], ['auto', 'qb-mode-auto']].forEach(function (panel) {
        var active = mode === panel[0];
        var el = document.getElementById(panel[1]);
        if (!el) { return; }
        el.style.display = active ? '' : 'none';
        el.querySelectorAll('input, select, textarea').forEach(function (field) { field.disabled = !active; });
    });
    qbUpdateMarks();
}

// Running total of the ticked questions against the paper's total marks.
function qbUpdateMarks() {
    var out = document.getElementById('qb-marks-sum');
    var totalEl = document.getElementById('qb-total-marks');
    if (!out || !totalEl) { return; }
    var sum = 0;
    document.querySelectorAll('input[name="question_ids[]"]:checked').forEach(function (box) {
        sum += parseInt(box.getAttribute('data-marks'), 10) || 0;
    });
    var total = parseInt(totalEl.value, 10);
    var msg = 'Selected: ' + sum + ' marks';
    if (!isNaN(total)) {
        msg += ' / ' + total + (sum === total ? ' ✔' : sum < total ? ' (' + (total - sum) + ' short)' : ' (' + (sum - total) + ' over)');
    }
    out.textContent = msg;
    out.style.color = (!isNaN(total) && sum === total) ? 'green' : '';
}

document.addEventListener('DOMContentLoaded', qbToggleMode);
</script>
@endsection
