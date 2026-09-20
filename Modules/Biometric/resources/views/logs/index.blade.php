@extends('layouts.admin')
@section('title', __('ui.logs'))

@section('content')
<div class="page-head"><h1>{{ __('ui.biometric_devices') }} — {{ __('ui.logs') }}</h1>
    <a href="{{ route('biometric.devices.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

<div class="card">
    <form method="GET" action="{{ route('biometric.logs.index') }}" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
        <select name="device_id" onchange="this.form.submit()">
            <option value="">{{ __('ui.biometric_devices') }}: {{ __('ui.all') }}</option>
            @foreach($devices as $d)<option value="{{ $d->id }}" {{ (string) $deviceId === (string) $d->id ? 'selected' : '' }}>{{ $d->name }}</option>@endforeach
        </select>
        <input type="date" name="date" value="{{ $date }}" onchange="this.form.submit()">
    </form>
</div>

<div class="card">
    @if($logs->isEmpty())
        <div class="empty">{{ __('ui.no_records') }}</div>
    @else
    <div class="overflow-x-auto">
    <table>
        <thead><tr><th>{{ __('ui.biometric_devices') }}</th><th>Device User ID</th><th>{{ __('ui.name') }}</th><th>{{ __('ui.punch_time') }}</th><th>{{ __('ui.status') }}</th></tr></thead>
        <tbody>
        @foreach($logs as $log)
            <tr>
                <td>{{ $log->device->name ?? '—' }}</td>
                <td><code>{{ $log->device_user_id }}</code></td>
                <td>{{ $log->enrollable->full_name ?? __('ui.unmapped') }}</td>
                <td>{{ $log->punch_time->format('Y-m-d H:i:s') }}</td>
                <td><span class="badge">{{ $log->attendance_written_at ? __('ui.applied') : __('ui.pending') }}</span></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div style="margin-top:1rem">{{ $logs->links() }}</div>
    @endif
</div>
@endsection
