@extends('layouts.admin')
@section('title', __('ui.biometric_devices'))

@section('content')
<div class="page-head"><h1>{{ $device->exists ? __('ui.edit') : __('ui.add_device') }}</h1>
    <a href="{{ route('biometric.devices.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

<div class="card form-full">
    <form method="POST" action="{{ $device->exists ? route('biometric.devices.update', $device) : route('biometric.devices.store') }}">
        @csrf @if($device->exists) @method('PUT') @endif
        <div class="grid">
            <div><label>{{ __('ui.name') }} *</label>
                <input name="name" maxlength="150" value="{{ old('name', $device->name) }}" required placeholder="e.g. Staff Gate F22">
                @error('name')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.location') }}</label>
                <input name="location" maxlength="150" value="{{ old('location', $device->location) }}">
                @error('location')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>IP Address *</label>
                <input name="ip_address" maxlength="45" value="{{ old('ip_address', $device->ip_address) }}" required placeholder="192.168.1.201">
                @error('ip_address')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.port') }} *</label>
                <input type="number" name="port" min="1" max="65535" value="{{ old('port', $device->port ?? 4370) }}" required>
                @error('port')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>Comm Key</label>
                <input type="number" name="comm_key" min="0" max="4294967295" value="{{ old('comm_key', $device->comm_key ?? 0) }}" placeholder="0">
                @error('comm_key')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.sync_every_minutes') }} *</label>
                <input type="number" name="sync_interval_minutes" min="1" max="1440" value="{{ old('sync_interval_minutes', $device->sync_interval_minutes ?? 15) }}" required>
                @error('sync_interval_minutes')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div style="grid-column:1/-1">
                <label style="display:flex;align-items:center;gap:.4rem">
                    {{-- An unticked checkbox sends nothing, and the controller treats "nothing" as active - so send an explicit 0. --}}
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" {{ old('is_active', $device->is_active ?? true) ? 'checked' : '' }}>
                    {{ __('ui.active') }}
                </label>
            </div>
        </div>
        <div style="margin-top:1.25rem"><button class="btn">{{ $device->exists ? __('ui.update') : __('ui.create') }}</button></div>
    </form>
</div>
@endsection
