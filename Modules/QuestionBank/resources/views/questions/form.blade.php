@extends('layouts.admin')
@section('title', __('ui.qb_questions'))

@section('content')
<div class="page-head"><h1>{{ $question->exists ? __('ui.edit') : __('ui.add') }} — {{ __('ui.qb_questions') }}</h1>
    <a href="{{ route('qb.questions.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

<div class="card form-full">
    <form method="POST" action="{{ $question->exists ? route('qb.questions.update', $question) : route('qb.questions.store') }}">
        @csrf @if($question->exists) @method('PUT') @endif

        <label>{{ __('ui.qb_chapters') }} *</label>
        <select name="qb_chapter_id" required>
            <option value="">—</option>
            @foreach($chapters as $c)
                <option value="{{ $c->id }}" {{ old('qb_chapter_id', $question->qb_chapter_id) == $c->id ? 'selected' : '' }}>
                    {{ $c->schoolClass->name ?? '' }} — {{ $c->subject->name ?? '' }} — {{ $c->name }}
                </option>
            @endforeach
        </select>
        @error('qb_chapter_id')<small class="badge btn-danger">{{ $message }}</small>@enderror

        <label style="margin-top:.75rem">{{ __('ui.type') }} *</label>
        <select name="type" id="qb-type" required onchange="qbToggleType()">
            <option value="mcq" {{ old('type', $question->type) === 'mcq' ? 'selected' : '' }}>MCQ</option>
            <option value="true_false" {{ old('type', $question->type) === 'true_false' ? 'selected' : '' }}>{{ __('ui.true_false') }}</option>
            <option value="theory" {{ old('type', $question->type) === 'theory' ? 'selected' : '' }}>{{ __('ui.theory') }}</option>
        </select>

        <label style="margin-top:.75rem">{{ __('ui.question') }} *</label>
        <textarea name="question_text" rows="3" required>{{ old('question_text', $question->question_text) }}</textarea>
        @error('question_text')<small class="badge btn-danger">{{ $message }}</small>@enderror

        <div id="qb-block-mcq" style="margin-top:.75rem">
            <label>{{ __('ui.qb_options') }} * ({{ __('ui.qb_mark_correct') }})</label>
            @php($existingOptions = $question->relationLoaded('options') ? $question->options : collect())
            @for($i = 0; $i < 4; $i++)
                <div style="display:flex;gap:.5rem;align-items:center;margin-top:.35rem">
                    <input type="radio" name="correct_option_index" value="{{ $i }}" {{ old('correct_option_index', optional($existingOptions->firstWhere('is_correct', true))->position) == $i ? 'checked' : '' }}>
                    <input name="options[]" value="{{ old('options.'.$i, optional($existingOptions->get($i))->option_text) }}" placeholder="{{ __('ui.qb_option') }} {{ $i + 1 }}" style="flex:1">
                </div>
            @endfor
            @error('options')<small class="badge btn-danger">{{ $message }}</small>@enderror
            @error('correct_option_index')<small class="badge btn-danger">{{ $message }}</small>@enderror
        </div>

        <div id="qb-block-true_false" style="margin-top:.75rem">
            <label>{{ __('ui.answer') }} *</label>
            <select name="answer_text" class="qb-answer-field">
                <option value="true" {{ old('answer_text', $question->answer_text) === 'true' ? 'selected' : '' }}>True</option>
                <option value="false" {{ old('answer_text', $question->answer_text) === 'false' ? 'selected' : '' }}>False</option>
            </select>
        </div>

        <div id="qb-block-theory" style="margin-top:.75rem">
            <label>{{ __('ui.answer') }} *</label>
            <textarea name="answer_text" class="qb-answer-field" rows="4">{{ old('answer_text', $question->type === 'theory' ? $question->answer_text : '') }}</textarea>
            @error('answer_text')<small class="badge btn-danger">{{ $message }}</small>@enderror
        </div>

        <div class="grid" style="margin-top:.75rem">
            <div><label>{{ __('ui.qb_marks') }} *</label>
                <input type="number" name="marks" min="1" max="100" value="{{ old('marks', $question->marks ?? 1) }}" required>
                @error('marks')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.qb_difficulty') }} *</label>
                <select name="difficulty" required>
                    @foreach(['easy' => __('ui.qb_easy'), 'medium' => __('ui.qb_medium'), 'hard' => __('ui.qb_hard')] as $val => $label)
                        <option value="{{ $val }}" {{ old('difficulty', $question->difficulty ?? 'medium') === $val ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div style="margin-top:1.25rem"><button class="btn">{{ $question->exists ? __('ui.update') : __('ui.create') }}</button></div>
    </form>
</div>

<script>
function qbToggleType() {
    var type = document.getElementById('qb-type').value;
    ['mcq', 'true_false', 'theory'].forEach(function (t) {
        var block = document.getElementById('qb-block-' + t);
        var active = (t === type);
        block.style.display = active ? '' : 'none';
        // Only the active block's answer field should submit — mcq/true_false/theory
        // share no field names except the two answer_text controls below, which
        // must be mutually exclusive so only one "answer_text" value is posted.
        block.querySelectorAll('.qb-answer-field').forEach(function (el) { el.disabled = !active; });
    });
}
document.addEventListener('DOMContentLoaded', qbToggleType);
</script>
@endsection
