@extends('layouts.admin')
@section('title', __('ui.qb_upload_pdf'))

@section('content')
<div class="page-head"><h1>{{ __('ui.qb_upload_pdf') }}</h1>
    <a href="{{ route('qb.uploads.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

<div class="card form-full">
    <p style="opacity:.75;margin-top:0">{{ __('ui.qb_ai_help') }}</p>
    <form method="POST" action="{{ route('qb.uploads.store') }}" enctype="multipart/form-data">
        @csrf
        <label>{{ __('ui.qb_chapters') }} *</label>
        <select name="qb_chapter_id" required>
            <option value="">—</option>
            @foreach($chapters as $c)
                <option value="{{ $c->id }}" {{ old('qb_chapter_id') == $c->id ? 'selected' : '' }}>
                    {{ $c->schoolClass->name ?? '' }} — {{ $c->subject->name ?? '' }} — {{ $c->name }}
                </option>
            @endforeach
        </select>
        @error('qb_chapter_id')<small class="badge btn-danger">{{ $message }}</small>@enderror
        @if($chapters->isEmpty())<small class="badge btn-danger">{{ __('ui.qb_no_chapters_yet') }}</small>@endif

        <label style="margin-top:.75rem">PDF *</label>
        <input type="file" name="file" accept="application/pdf" required>
        @error('file')<small class="badge btn-danger">{{ $message }}</small>@enderror

        <div class="grid" style="margin-top:.75rem">
            <div><label>{{ __('ui.type') }} *</label>
                <select name="question_type" required>
                    <option value="mixed">{{ __('ui.qb_mixed') }}</option>
                    <option value="mcq">MCQ</option>
                    <option value="theory">{{ __('ui.theory') }}</option>
                </select>
            </div>
            <div><label>{{ __('ui.qb_how_many') }} *</label>
                <input type="number" name="requested_count" min="1" max="30" value="10" required>
            </div>
            <div><label>{{ __('ui.qb_difficulty') }} *</label>
                <select name="difficulty" required>
                    <option value="mixed">{{ __('ui.qb_mixed') }}</option>
                    <option value="easy">{{ __('ui.qb_easy') }}</option>
                    <option value="medium">{{ __('ui.qb_medium') }}</option>
                    <option value="hard">{{ __('ui.qb_hard') }}</option>
                </select>
            </div>
        </div>

        <div style="margin-top:1.25rem"><button class="btn">{{ __('ui.qb_generate') }}</button></div>
    </form>
</div>
@endsection
