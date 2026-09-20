@extends('layouts.admin')
@section('title', __('ui.stipend_programs'))

@section('content')
<div class="page-head"><h1>{{ $program->exists ? __('ui.edit') : __('ui.add') }} — {{ __('ui.stipend_programs') }}</h1>
    <a href="{{ route('fees.stipends.programs.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>
<div class="card form-full">
    <form method="POST" action="{{ $program->exists ? route('fees.stipends.programs.update', $program) : route('fees.stipends.programs.store') }}">
        @csrf @if($program->exists) @method('PUT') @endif
        <div class="grid">
            <div><label>{{ __('ui.name') }} *</label>
                <input name="name" value="{{ old('name', $program->name) }}" required>
                @error('name')<span class="error">{{ $message }}</span>@enderror</div>
            <div><label>Code</label>
                <input name="code" value="{{ old('code', $program->code) }}">
                @error('code')<span class="error">{{ $message }}</span>@enderror</div>
            <div><label>{{ __('ui.stipend_source') }} *</label>
                <select name="source">
                    @foreach(Modules\Fees\Models\StipendProgram::SOURCES as $src)
                        <option value="{{ $src }}" {{ old('source', $program->source ?? 'government') === $src ? 'selected' : '' }}>
                            {{ __('ui.stipend_source_'.$src) }}
                        </option>
                    @endforeach
                </select></div>
            <div><label>{{ __('ui.stipend_funder') }}</label>
                <input name="funder" value="{{ old('funder', $program->funder) }}"></div>
            <div><label>{{ __('ui.stipend_default_amount') }} *</label>
                <input name="default_amount" type="number" step="any" min="0" value="{{ old('default_amount', $program->default_amount ?? 0) }}" required>
                @error('default_amount')<span class="error">{{ $message }}</span>@enderror</div>
            <div><label>{{ __('ui.status') }}</label>
                <label style="display:flex;align-items:center;gap:.4rem;font-weight:400">
                    <input type="checkbox" name="is_active" value="1" {{ old('is_active', $program->exists ? $program->is_active : true) ? 'checked' : '' }}>
                    {{ __('ui.active') }}
                </label></div>
        </div>
        <div style="margin-top:1rem"><label>{{ __('ui.description') }}</label>
            <textarea name="description" rows="3">{{ old('description', $program->description) }}</textarea></div>
        <div style="margin-top:1.25rem"><button class="btn">{{ $program->exists ? __('ui.update') : __('ui.create') }}</button></div>
    </form>
</div>
@endsection
