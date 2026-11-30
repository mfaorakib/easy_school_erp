@extends('layouts.admin')
@section('title', __('ui.add_mapping'))

@section('content')
<div class="page-head"><h1>{{ __('ui.add_mapping') }}</h1>
    <a href="{{ route('biometric.enrollments.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

<div class="card form-full">
    <form method="GET" action="{{ route('biometric.enrollments.create') }}">
        <div class="grid">
            <div><label>{{ __('ui.biometric_devices') }} *</label>
                <select name="device_id" required>
                    <option value="">—</option>
                    @foreach($devices as $d)<option value="{{ $d->id }}" {{ (string) $deviceId === (string) $d->id ? 'selected' : '' }}>{{ $d->name }}</option>@endforeach
                </select>
            </div>
            <div><label>Device User ID *</label>
                <input name="device_user_id" value="{{ $deviceUserId }}" required>
            </div>
            <div><label>{{ __('ui.type') }}</label>
                <select name="type">
                    <option value="student" {{ $type === 'student' ? 'selected' : '' }}>{{ __('ui.student') }}</option>
                    <option value="staff" {{ $type === 'staff' ? 'selected' : '' }}>{{ __('ui.staff') }}</option>
                </select>
            </div>
            <div><label>{{ __('ui.search') }}</label>
                <input name="q" value="{{ $q }}" placeholder="{{ __('ui.name') }} / ID">
            </div>
        </div>
        <div style="margin-top:1rem"><button class="btn">{{ __('ui.search') }}</button></div>
    </form>
</div>

@if($q !== '')
<div class="card">
    @if($results->isEmpty())
        <div class="empty">{{ __('ui.no_records') }}</div>
    @else
    <div class="overflow-x-auto">
    <table>
        <thead><tr><th>{{ __('ui.name') }}</th><th>ID</th><th></th></tr></thead>
        <tbody>
        @foreach($results as $r)
            <tr>
                <td>{{ $r->full_name }}</td>
                <td>{{ $type === 'staff' ? $r->staff_no : $r->admission_no }}</td>
                <td>
                    <form method="POST" action="{{ route('biometric.enrollments.store') }}">
                        @csrf
                        <input type="hidden" name="biometric_device_id" value="{{ $deviceId }}">
                        <input type="hidden" name="device_user_id" value="{{ $deviceUserId }}">
                        <input type="hidden" name="enrollable_type" value="{{ $type }}">
                        <input type="hidden" name="enrollable_id" value="{{ $r->id }}">
                        <button class="btn btn-sm">{{ __('ui.map') }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
    @error('biometric_device_id')<div class="badge btn-danger">{{ $message }}</div>@enderror
    @error('device_user_id')<div class="badge btn-danger">{{ $message }}</div>@enderror
    @error('enrollable_id')<div class="badge btn-danger">{{ $message }}</div>@enderror
    @error('enrollable_type')<div class="badge btn-danger">{{ $message }}</div>@enderror
</div>
@endif
@endsection
