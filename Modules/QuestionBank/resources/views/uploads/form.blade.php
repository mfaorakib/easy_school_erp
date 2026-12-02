@extends('layouts.admin')
@section('title', __('ui.qb_upload_pdf'))

@section('content')
<x-ui.page-head :title="__('ui.qb_upload_pdf')" :back="route('qb.uploads.index')" />

<x-form :action="route('qb.uploads.store')" :files="true" :cancel="route('qb.uploads.index')" :submit="__('ui.qb_generate')">
    <div class="es-field col-12"><p style="margin:0;opacity:.75">{{ __('ui.qb_ai_help') }}</p></div>

    <x-form.select name="qb_chapter_id" :label="__('ui.qb_chapters')" :options="$chapters" required />
    @if($chapters->isEmpty())
        <div class="es-field col-12"><p class="es-error">{{ __('ui.qb_no_chapters_yet') }}</p></div>
    @endif

    <x-form.file name="file" label="PDF" accept="application/pdf" required :hint="__('a6.pdf_hint')" />

    <x-form.select name="question_type" :label="__('ui.type')" required :blank="false" col="4" :value="old('question_type', 'mixed')"
                   :options="['mixed' => __('ui.qb_mixed'), 'mcq' => 'MCQ', 'theory' => __('ui.theory')]" />
    <x-form.input name="requested_count" type="number" :label="__('ui.qb_how_many')" min="1" max="30" step="1" required value="10" col="4" />
    <x-form.select name="difficulty" :label="__('ui.qb_difficulty')" required :blank="false" col="4" :value="old('difficulty', 'mixed')"
                   :options="['mixed' => __('ui.qb_mixed'), 'easy' => __('ui.qb_easy'), 'medium' => __('ui.qb_medium'), 'hard' => __('ui.qb_hard')]" />
</x-form>
@endsection
