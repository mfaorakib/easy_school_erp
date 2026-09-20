@extends('layouts.admin')
@section('title', __('ui.alumni'))

@section('content')
<div class="page-head"><h1>{{ $alumnus->exists ? __('ui.edit') : __('ui.register_alumni') }}</h1>
    <a href="{{ route('alumni.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

<div class="card form-full">
    <form method="POST" action="{{ $alumnus->exists ? route('alumni.update', $alumnus) : route('alumni.store') }}">
        @csrf @if($alumnus->exists) @method('PUT') @endif
        <div class="grid">
            <div><label>{{ __('ui.student') }}</label>
                <div data-picker="students" data-picker-name="student_id"
                     data-picker-placeholder="Search by name or admission no…"
                     data-picker-value="{{ old('student_id', $alumnus->student_id) }}"
                     data-picker-label="{{ $alumnus->student ? $alumnus->student->full_name.' ('.$alumnus->student->admission_no.')' : '' }}"></div>
                @error('student_id')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.name') }} *</label>
                <input name="name" value="{{ old('name', $alumnus->name) }}" required>
                @error('name')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.email') }}</label>
                <input type="email" name="email" value="{{ old('email', $alumnus->email) }}">
                @error('email')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.phone') }}</label>
                <input name="phone" value="{{ old('phone', $alumnus->phone) }}">
                @error('phone')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.passing_year') }} *</label>
                <input type="number" min="1950" max="{{ date('Y') + 1 }}" name="passing_year" value="{{ old('passing_year', $alumnus->passing_year ?? date('Y')) }}" required>
                @error('passing_year')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.last_class') }}</label>
                <input name="last_class" value="{{ old('last_class', $alumnus->last_class) }}">
                @error('last_class')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.current_occupation') }}</label>
                <input name="current_occupation" value="{{ old('current_occupation', $alumnus->current_occupation) }}">
                @error('current_occupation')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.current_organization') }}</label>
                <input name="current_organization" value="{{ old('current_organization', $alumnus->current_organization) }}">
                @error('current_organization')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>Facebook</label>
                <input type="url" name="facebook_url" value="{{ old('facebook_url', $alumnus->facebook_url) }}" placeholder="https://facebook.com/...">
                @error('facebook_url')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>LinkedIn</label>
                <input type="url" name="linkedin_url" value="{{ old('linkedin_url', $alumnus->linkedin_url) }}" placeholder="https://linkedin.com/in/...">
                @error('linkedin_url')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div style="grid-column:1/-1"><label>{{ __('ui.address') }}</label>
                <textarea name="address" rows="2">{{ old('address', $alumnus->address) }}</textarea>
                @error('address')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div style="grid-column:1/-1"><label>{{ __('ui.bio') }}</label>
                <textarea name="bio" rows="3">{{ old('bio', $alumnus->bio) }}</textarea>
                @error('bio')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div style="grid-column:1/-1">
                <label style="display:flex;align-items:center;gap:.4rem">
                    <input type="checkbox" name="is_active" value="1" {{ old('is_active', $alumnus->is_active ?? true) ? 'checked' : '' }}>
                    {{ __('ui.active') }}
                </label>
            </div>
        </div>
        <div style="margin-top:1.25rem"><button class="btn">{{ $alumnus->exists ? __('ui.update') : __('ui.create') }}</button></div>
    </form>
</div>
@endsection
