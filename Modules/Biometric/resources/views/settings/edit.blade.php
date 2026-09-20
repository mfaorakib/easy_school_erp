@extends('layouts.admin')
@section('title', __('ui.settings'))

@section('content')
<div class="page-head"><h1>{{ __('ui.biometric_devices') }} — {{ __('ui.settings') }}</h1>
    <a href="{{ route('biometric.devices.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

<div class="card form-full">
    <form method="POST" action="{{ route('biometric.settings.update') }}">
        @csrf @method('PUT')
        <p style="opacity:.75;margin-top:0">{{ __('ui.biometric_settings_help') }}</p>
        <div class="grid">
            <div><label>{{ __('ui.staff') }} — {{ __('ui.day_start_time') }} *</label>
                <input type="time" name="staff_day_start" value="{{ old('staff_day_start', $s['staff_day_start'] ?? '09:00') }}" required>
                @error('staff_day_start')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.staff') }} — {{ __('ui.late_grace_minutes') }} *</label>
                <input type="number" name="staff_late_grace_minutes" min="0" max="120" value="{{ old('staff_late_grace_minutes', $s['staff_late_grace_minutes'] ?? 15) }}" required>
                @error('staff_late_grace_minutes')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.student') }} — {{ __('ui.day_start_time') }} *</label>
                <input type="time" name="student_day_start" value="{{ old('student_day_start', $s['student_day_start'] ?? '08:00') }}" required>
                @error('student_day_start')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.student') }} — {{ __('ui.late_grace_minutes') }} *</label>
                <input type="number" name="student_late_grace_minutes" min="0" max="120" value="{{ old('student_late_grace_minutes', $s['student_late_grace_minutes'] ?? 15) }}" required>
                @error('student_late_grace_minutes')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
        </div>
        <div style="margin-top:1.25rem"><button class="btn">{{ __('ui.update') }}</button></div>
    </form>
</div>
@endsection
