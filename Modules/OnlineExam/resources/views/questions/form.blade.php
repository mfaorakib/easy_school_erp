@extends('layouts.admin')
@section('title', __('ui.question_bank'))

@section('content')
@php
    // Option rows to show: what was just posted (after a validation error), else the saved options, else four blanks.
    $rows = [];
    if (old('options') !== null) {
        foreach ((array) old('options') as $i => $text) {
            $rows[] = ['i' => $i, 'text' => (string) $text, 'correct' => (string) old('is_correct.'.$i, in_array((string) $i, array_map('strval', (array) old('correct', [])), true) ? '1' : '0') === '1'];
        }
    } elseif ($question->exists && $question->options->isNotEmpty()) {
        foreach ($question->options->values() as $i => $opt) {
            $rows[] = ['i' => $i, 'text' => (string) $opt->title, 'correct' => (bool) $opt->is_correct];
        }
    } else {
        foreach (range(0, 3) as $i) {
            $rows[] = ['i' => $i, 'text' => '', 'correct' => false];
        }
    }
    $nextIndex = collect($rows)->max('i') + 1;
    $type = old('type', $question->type ?: 'mcq');
    $cb = old('correct_bool', $question->exists && $question->type === 'truefalse' ? ($question->correct_bool ? '1' : '0') : null);
@endphp

<x-ui.page-head :title="($question->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.question_bank')" :back="route('onlineexam.questions.index')" />

<style>
    .oe-opts{ display:grid; gap:.5rem; margin-top:.4rem; }
    .oe-opt{ display:grid; grid-template-columns:minmax(0,1fr) auto auto; gap:.5rem .8rem; align-items:center; }
    .oe-opt .es-field{ margin:0; }
    .oe-opt .es-check{ margin:0; white-space:nowrap; }
    .oe-opt .btn{ min-height:2.4rem; }
    @media (max-width:520px){ .oe-opt{ grid-template-columns:minmax(0,1fr) auto; } .oe-opt .es-check{ grid-column:1; } }
</style>

<x-form :action="$question->exists ? route('onlineexam.questions.update', $question) : route('onlineexam.questions.store')"
        :method="$question->exists ? 'PUT' : 'POST'" :model="$question" :cancel="route('onlineexam.questions.index')">

    <x-form.select name="question_group_id" :label="__('ui.question_groups')" :options="$groups" col="4" />
    <x-form.select name="class_id" :label="__('ui.classes')" :options="$classes" :placeholder="__('ui.all')" col="4" />
    <x-form.select name="section_id" :label="__('ui.sections')" :options="$sections" :placeholder="__('ui.all')" col="4" />

    <x-form.select name="type" :label="__('ui.type')" required :blank="false" id="oe-type" col="4"
                   :options="['mcq' => __('ui.mcq'), 'truefalse' => __('ui.true_false'), 'fill' => __('ui.fill_blank')]" />
    <x-form.select name="difficulty" :label="__('ui.difficulty')" required :blank="false" col="4"
                   :options="['easy' => __('ui.qb_easy'), 'medium' => __('ui.qb_medium'), 'hard' => __('ui.qb_hard')]" />
    <x-form.input name="marks" :label="__('ui.marks')" type="number" step="0.01" min="0" max="100" required :value="$question->marks ?? 1" col="4" />

    <x-form.textarea name="question" :label="__('ui.question')" required rows="3" maxlength="5000" />

    {{-- MCQ: several options, any number of them correct (ticked = correct). --}}
    <div class="es-field col-12" data-qblock="mcq">
        <label>{{ __('a6.options') }} <span class="es-req" aria-hidden="true">*</span></label>
        <p class="es-hint">{{ __('a6.options_hint') }}</p>
        @error('options')<p class="es-error" role="alert">{{ $message }}</p>@enderror
        <div class="oe-opts" id="oe-opts" data-next="{{ $nextIndex }}">
            @foreach($rows as $row)
                <div class="oe-opt">
                    <x-form.input :name="'options['.$row['i'].']'" maxlength="500" :value="$row['text']" :placeholder="__('ui.qb_option')" />
                    <x-form.checkbox :name="'is_correct['.$row['i'].']'" :label="__('a6.correct')" :checked="$row['correct']" />
                    <button type="button" class="btn btn-sm btn-ghost" data-oe-remove aria-label="{{ __('kit.remove') }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                </div>
            @endforeach
        </div>
        <button type="button" class="btn btn-sm btn-ghost" id="oe-add-option" style="margin-top:.6rem"><i class="fa-solid fa-plus" aria-hidden="true"></i>{{ __('a6.add_option') }}</button>
        <template id="oe-opt-tpl">
            <div class="oe-opt">
                <x-form.input name="options[__IDX__]" maxlength="500" value="" :placeholder="__('ui.qb_option')" />
                <x-form.checkbox name="is_correct[__IDX__]" :label="__('a6.correct')" :checked="false" />
                <button type="button" class="btn btn-sm btn-ghost" data-oe-remove aria-label="{{ __('kit.remove') }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>
        </template>
    </div>

    <div class="es-field col-12" data-qblock="truefalse">
        <x-form.radio name="correct_bool" :label="__('ui.correct_answer')" :options="['1' => __('ui.true'), '0' => __('ui.false')]" :value="$cb" />
    </div>

    <div class="es-field col-12" data-qblock="fill">
        <x-form.textarea name="answer_text" :label="__('ui.correct_answer')" rows="2" maxlength="5000" />
    </div>

    @if($question->exists)
        <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$question->is_active" />
    @endif
</x-form>

<script>
(function () {
    var typeEl = document.getElementById('oe-type');
    var blocks = document.querySelectorAll('[data-qblock]');
    var list = document.getElementById('oe-opts');

    function toggle() {
        var t = typeEl.value;
        blocks.forEach(function (b) {
            var on = b.getAttribute('data-qblock') === t;
            b.hidden = !on;
            // A switched-off block must not be submitted (its fields belong to another type).
            b.querySelectorAll('input, select, textarea').forEach(function (el) { el.disabled = !on; });
        });
    }

    document.getElementById('oe-add-option').addEventListener('click', function () {
        var idx = parseInt(list.getAttribute('data-next'), 10) || list.children.length;
        list.setAttribute('data-next', idx + 1);
        var html = document.getElementById('oe-opt-tpl').innerHTML.replace(/__IDX__/g, idx);
        list.insertAdjacentHTML('beforeend', html);
    });

    list.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-oe-remove]');
        if (!btn) { return; }
        if (list.children.length <= 2) { return; }   // an MCQ needs at least two options
        btn.closest('.oe-opt').remove();
    });

    typeEl.addEventListener('change', toggle);
    toggle();
})();
</script>
@endsection
