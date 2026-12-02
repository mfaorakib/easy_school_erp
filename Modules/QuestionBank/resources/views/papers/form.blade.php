@extends('layouts.admin')
@section('title', $paper->exists ? __('ui.edit') : __('ui.qb_create_paper'))

@section('content')
<x-ui.page-head :title="$paper->exists ? __('ui.edit').' — '.$paper->name : __('ui.qb_create_paper')"
                :back="$paper->exists ? route('qb.papers.show', $paper) : route('qb.papers.index')" />

@unless($paper->exists)
    {{-- Step 1: which class and subject (a GET form: it only filters what step 2 offers). --}}
    <x-form method="GET" :action="route('qb.papers.create')" :submit="__('ui.search')">
        <x-form.select name="class_id" :label="__('ui.classes')" :options="$classes" :value="$classId" required col="6" />
        <x-form.select name="subject_id" :label="__('ui.subjects')" :options="$subjects" :value="$subjectId" required col="6" />
    </x-form>
@endunless

@if($classId && $subjectId)
@php
    $mode = old('mode', 'manual');
    $picked = $paper->exists
        ? (old('question_ids') !== null ? array_map('intval', (array) old('question_ids')) : $pickedQuestions)
        : array_map('intval', (array) old('question_ids', []));
    $pickedChapters = array_map('intval', (array) old('chapter_ids', []));
    $questionOptions = $questions->mapWithKeys(fn ($q) => [
        $q->id => ($q->chapter->name ?? '').' · '.\Illuminate\Support\Str::limit($q->question_text, 90).' ['.$q->marks.']',
    ])->all();
    $marksById = $questions->mapWithKeys(fn ($q) => [$q->id => (int) $q->marks])->all();
    $chapterOptions = $chapters->mapWithKeys(fn ($c) => [$c->id => $c->name.' ('.$c->questions_count.' '.__('ui.qb_questions').')'])->all();
@endphp

<x-form :action="$paper->exists ? route('qb.papers.update', $paper) : route('qb.papers.store')"
        :method="$paper->exists ? 'PUT' : 'POST'" :model="$paper"
        :cancel="$paper->exists ? route('qb.papers.show', $paper) : route('qb.papers.index')">

    @unless($paper->exists)
        <input type="hidden" name="class_id" value="{{ $classId }}">
        <input type="hidden" name="subject_id" value="{{ $subjectId }}">
    @endunless

    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" placeholder="e.g. Half-Yearly Exam 2026 — Physics" />

    <x-form.input name="exam_date" type="date" :label="__('ui.date').' ('.__('ui.optional').')'" min="2000-01-01" max="2100-12-31"
                  :value="$paper->exam_date?->format('Y-m-d')" col="4" />
    <x-form.input name="total_marks" type="number" :label="__('ui.qb_total_marks')" min="1" max="1000" step="1" required id="qb-total-marks" col="4" />
    <x-form.input name="duration_minutes" type="number" :label="__('ui.qb_duration')" min="1" max="600" step="1" :suffix="__('ui.qb_minutes')" col="4" />

    <x-form.textarea name="instructions" :label="__('ui.qb_instructions')" rows="2" maxlength="5000" />

    @unless($paper->exists)
        <x-form.radio name="mode" :label="__('ui.qb_build_mode')" :value="$mode"
                      :options="['manual' => __('ui.qb_manual'), 'auto' => __('ui.qb_auto')]" />
    @endunless

    {{-- Everything inside a mode panel is switched off (and so NOT submitted)
         while the other mode is chosen - see qbToggleMode(). --}}
    <div class="es-field col-12" id="qb-mode-manual">
        @if($questions->isEmpty())
            <x-ui.empty :text="__('ui.qb_no_approved_questions')" />
        @else
            <x-form.checkbox-group name="question_ids[]" :label="__('ui.qb_questions')" :options="$questionOptions" :value="$picked" cols="1" filter />
            <div id="qb-marks-sum" style="margin-top:.5rem;font-weight:600"></div>
        @endif
    </div>

    @unless($paper->exists)
    <div class="es-field col-12" id="qb-mode-auto" hidden>
        <x-form.checkbox-group name="chapter_ids[]" :label="__('ui.qb_chapters')" :options="$chapterOptions" :value="$pickedChapters" cols="2" />
        <x-form.select name="auto_difficulty" :label="__('ui.qb_difficulty')" :blank="false" :value="old('auto_difficulty', 'mixed')"
                       :options="['mixed' => __('ui.qb_mixed'), 'easy' => __('ui.qb_easy'), 'medium' => __('ui.qb_medium'), 'hard' => __('ui.qb_hard')]" />
    </div>
    @endunless
</x-form>

<script>
var qbMarks = @json($marksById);

// Turns the manual / auto panels on and off. A hidden panel is also DISABLED,
// because a disabled control is not submitted: auto mode never posts the manual
// question boxes, and manual mode never posts chapters or a difficulty.
function qbToggleMode() {
    var checked = document.querySelector('input[name="mode"]:checked');
    var mode = checked ? checked.value : 'manual';
    [['manual', 'qb-mode-manual'], ['auto', 'qb-mode-auto']].forEach(function (panel) {
        var active = mode === panel[0];
        var el = document.getElementById(panel[1]);
        if (!el) { return; }
        el.hidden = !active;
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
        sum += qbMarks[box.value] || 0;
    });
    var total = parseInt(totalEl.value, 10);
    var msg = @json(__('a6.selected_marks')) + ': ' + sum;
    if (!isNaN(total)) {
        msg += ' / ' + total + (sum === total ? ' ✔' : sum < total ? ' (' + (total - sum) + ' ' + @json(__('a6.short')) + ')' : ' (' + (sum - total) + ' ' + @json(__('a6.over')) + ')');
    }
    out.textContent = msg;
    out.style.color = (!isNaN(total) && sum === total) ? 'green' : '';
}

document.addEventListener('change', function (e) {
    if (e.target.name === 'mode') { qbToggleMode(); }
    else if (e.target.name === 'question_ids[]') { qbUpdateMarks(); }
});
document.addEventListener('input', function (e) { if (e.target.id === 'qb-total-marks') { qbUpdateMarks(); } });
document.addEventListener('DOMContentLoaded', qbToggleMode);
</script>
@endif
@endsection
