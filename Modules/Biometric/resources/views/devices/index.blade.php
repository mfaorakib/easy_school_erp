@extends('layouts.admin')
@section('title', __('ui.biometric_devices'))

@section('content')
<div class="page-head"><h1>{{ __('ui.biometric_devices') }}</h1>
    <div class="actions">
        <a href="{{ route('biometric.enrollments.index') }}" class="btn btn-ghost">{{ __('ui.biometric_enrollments') }}</a>
        <a href="{{ route('biometric.settings.edit') }}" class="btn btn-ghost">{{ __('ui.settings') }}</a>
        <a href="{{ route('biometric.devices.create') }}" class="btn">+ {{ __('ui.add_device') }}</a>
    </div>
</div>

@if ($errors->has('connection'))
    <div class="card" style="border-color:#dc2626"><strong>{{ __('ui.connection_failed') }}:</strong> {{ $errors->first('connection') }}</div>
@endif

<div class="card">
    @if($devices->isEmpty())
        <div class="empty">{{ __('ui.no_devices') }}</div>
    @else
    <div class="overflow-x-auto">
    <table>
        <thead>
            <tr>
                <th>{{ __('ui.name') }}</th>
                <th>{{ __('ui.location') }}</th>
                <th>IP : {{ __('ui.port') }}</th>
                <th>{{ __('ui.status') }}</th>
                <th>{{ __('ui.last_sync') }}</th>
                <th>{{ __('ui.actions') }}</th>
            </tr>
        </thead>
        <tbody>
        @foreach($devices as $d)
            <tr>
                <td><strong>{{ $d->name }}</strong></td>
                <td>{{ $d->location ?? '—' }}</td>
                <td><code>{{ $d->ip_address }}:{{ $d->port }}</code></td>
                <td><span class="badge">{{ $d->is_active ? __('ui.active') : __('ui.inactive') }}</span></td>
                <td>
                    @if($d->last_synced_at)
                        {{ $d->last_synced_at->diffForHumans() }}
                        <div style="font-size:.8em;opacity:.7">
                            [{{ $d->last_sync_status }}] {{ \Illuminate\Support\Str::limit($d->last_sync_message, 60) }}
                        </div>
                    @else
                        {{ __('ui.never_synced') }}
                    @endif
                </td>
                <td class="actions">
                    <form method="POST" action="{{ route('biometric.devices.test', $d) }}" style="display:inline">
                        @csrf<button class="btn btn-sm btn-ghost">{{ __('ui.test_connection') }}</button>
                    </form>
                    <form method="POST" action="{{ route('biometric.devices.sync', $d) }}" style="display:inline">
                        @csrf<button class="btn btn-sm btn-ghost">{{ __('ui.sync_now') }}</button>
                    </form>
                    <a href="{{ route('biometric.logs.index', ['device_id' => $d->id]) }}" class="btn btn-sm btn-ghost">{{ __('ui.logs') }}</a>
                    <a href="{{ route('biometric.devices.edit', $d) }}" class="btn btn-sm btn-ghost">{{ __('ui.edit') }}</a>
                    <form method="POST" action="{{ route('biometric.devices.destroy', $d) }}" onsubmit="return confirm('{{ __('ui.delete') }}?')" style="display:inline">
                        @csrf @method('DELETE')<button class="btn btn-sm btn-danger">{{ __('ui.delete') }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>
@endsection
