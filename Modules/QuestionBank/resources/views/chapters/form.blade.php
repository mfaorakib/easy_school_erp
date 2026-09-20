@extends('layouts.admin')
@section('title', __('ui.qb_chapters'))

@section('content')
<div class="page-head"><h1>{{ $chapter->exists ? __('ui.edit') : __('ui.add') }} — {{ __('ui.qb_chapters') }}</h1>
    <a href="{{ route('qb.chapters.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

<div class="card form-full">
    <form method="POST" action="{{ $chapter->exists ? route('qb.chapters.update', $chapter) : route('qb.chapters.store') }}">
        @csrf @if($chapter->exists) @method('PUT') @endif
        <label>{{ __('ui.classes') }} *</label>
        <select name="class_id" required>
            <option value="">—</option>
            @foreach($classes as $c)<option value="{{ $c->id }}" {{ old('class_id', $chapter->class_id) == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>@endforeach
        </select>
        @error('class_id')<small class="badge btn-danger">{{ $message }}</small>@enderror

        <label style="margin-top:.75rem">{{ __('ui.subjects') }} *</label>
        <select name="subject_id" required>
            <option value="">—</option>
            @foreach($subjects as $s)<option value="{{ $s->id }}" {{ old('subject_id', $chapter->subject_id) == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>@endforeach
        </select>
        @error('subject_id')<small class="badge btn-danger">{{ $message }}</small>@enderror

        <label style="margin-top:.75rem">{{ __('ui.name') }} *</label>
        <input name="name" value="{{ old('name', $chapter->name) }}" required>
        @error('name')<small class="badge btn-danger">{{ $message }}</small>@enderror

        <div style="margin-top:1.25rem"><button class="btn">{{ $chapter->exists ? __('ui.update') : __('ui.create') }}</button></div>
    </form>
</div>
@endsection
