@extends('layouts.admin')
@section('title', $subject->exists ? 'Edit Subject' : 'Add Subject')

@section('content')
<div class="page-head"><h1>{{ $subject->exists ? 'Edit Subject' : 'Add Subject' }}</h1>
    <a href="{{ route('academic.subjects.index') }}" class="btn btn-ghost">Back</a></div>

<div class="card form-full">
    <form method="POST"
          action="{{ $subject->exists ? route('academic.subjects.update', $subject) : route('academic.subjects.store') }}">
        @csrf
        @if($subject->exists) @method('PUT') @endif

        <div class="grid">
            <div>
                <label>Subject name *</label>
                <input name="name" value="{{ old('name', $subject->name) }}" required>
            </div>
            <div>
                <label>Code</label>
                <input name="code" value="{{ old('code', $subject->code) }}">
            </div>
            <div>
                <label>Type *</label>
                <select name="type">
                    <option value="theory" {{ old('type', $subject->type) === 'theory' ? 'selected' : '' }}>Theory</option>
                    <option value="practical" {{ old('type', $subject->type) === 'practical' ? 'selected' : '' }}>Practical</option>
                </select>
            </div>
            <div>
                <label>Pass mark</label>
                <input name="pass_mark" type="number" step="any" value="{{ old('pass_mark', $subject->pass_mark) }}">
            </div>
            <div>
                {{-- Separate from Type above: a subject can be examined as theory
                     AND practical (Physics 75 + 25), which the either/or type
                     cannot express. The exam schedule reads this flag. --}}
                <label>{{ __('ui.has_practical') }}</label>
                <label style="display:flex;gap:.5rem;align-items:center;margin-top:.4rem">
                    <input type="hidden" name="has_practical" value="0">
                    <input type="checkbox" name="has_practical" value="1" style="width:auto"
                           {{ old('has_practical', $subject->has_practical) ? 'checked' : '' }}>
                    <span>{{ __('ui.practical') }}</span>
                </label>
            </div>
        </div>

        <div style="margin-top:1.25rem"><button class="btn">{{ $subject->exists ? 'Update' : 'Create' }}</button></div>
    </form>
</div>
@endsection
