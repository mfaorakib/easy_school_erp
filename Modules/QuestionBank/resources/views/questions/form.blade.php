@extends('layouts.admin')
@section('title', __('ui.qb_questions'))

@section('content')
@php
    $existingOptions = $question->relationLoaded('options') ? $question->options->values() : collect();
    $slots = max(4, $existingOptions->count(), count((array) old('options', [])));
    $correctIndex = old('correct_option_index', optional($existingOptions->firstWhere('is_correct', true))->position);
    $radioChoices = [];
    foreach (range(0, $slots - 1) as $i) {
        $radioChoices[$i] = __('ui.qb_option').' '.($i + 1);
    }
@endphp

<x-ui.page-head :title="($question->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.qb_questions')" :back="route('qb.questions.index')" />

<x-form :action="$question->exists ? route('qb.questions.update', $question) : route('qb.questions.store')"
        :method="$question->exists ? 'PUT' : 'POST'" :model="$question" :cancel="route('qb.questions.index')">

    <x-form.select name="qb_chapter_id" :label="__('ui.qb_chapters')" :options="$chapters" required col="6" />
    <x-form.select name="type" :label="__('ui.type')" required :blank="false" id="qb-type" col="6"
                   :options="['mcq' => 'MCQ', 'true_false' => __('ui.true_false'), 'theory' => __('ui.theory')]" />

    <x-form.textarea name="question_text" :label="__('ui.question')" required rows="3" maxlength="10000" />

    {{-- MCQ: type the options, then say which one is right (its position on this form). --}}
    <div class="es-field col-12" data-qblock="mcq" style="padding:0">
        <div class="es-form-grid">
            @error('options')<p class="es-error" role="alert" style="grid-column:1 / -1;margin:.6rem 0 0">{{ $message }}</p>@enderror
            @foreach(range(0, $slots - 1) as $i)
                <x-form.input :name="'options['.$i.']'" :label="__('ui.qb_option').' '.($i + 1)" maxlength="255" col="6"
                              :value="(string) ($existingOptions->get($i)?->option_text ?? '')" />
            @endforeach
            <x-form.radio name="correct_option_index" :label="__('ui.qb_options').' — '.__('ui.qb_mark_correct')" :options="$radioChoices" :value="$correctIndex" />
        </div>
    </div>

    <div class="es-field col-12" data-qblock="true_false">
        <x-form.radio name="answer_text" :label="__('ui.answer')" :options="['true' => __('ui.true'), 'false' => __('ui.false')]"
                      :value="$question->type === 'true_false' ? $question->answer_text : ''" />
    </div>

    <div class="es-field col-12" data-qblock="theory">
        <x-form.textarea name="answer_text" :label="__('ui.answer')" rows="4" maxlength="10000"
                         :value="$question->type === 'theory' ? $question->answer_text : ''" />
    </div>

    <x-form.input name="marks" :label="__('ui.qb_marks')" type="number" min="1" max="100" step="1" required :value="$question->marks ?? 1" col="6" />
    <x-form.select name="difficulty" :label="__('ui.qb_difficulty')" required :blank="false" col="6"
                   :options="['easy' => __('ui.qb_easy'), 'medium' => __('ui.qb_medium'), 'hard' => __('ui.qb_hard')]" />
</x-form>

<script>
(function () {
    var typeEl = document.getElementById('qb-type');
    var blocks = document.querySelectorAll('[data-qblock]');
    function toggle() {
        var t = typeEl.value;
        blocks.forEach(function (b) {
            var on = b.getAttribute('data-qblock') === t;
            b.hidden = !on;
            // Only the active type's fields are submitted (true/false and theory share the name "answer_text").
            b.querySelectorAll('input, select, textarea').forEach(function (el) { el.disabled = !on; });
        });
    }
    typeEl.addEventListener('change', toggle);
    toggle();
})();
</script>
@endsection
