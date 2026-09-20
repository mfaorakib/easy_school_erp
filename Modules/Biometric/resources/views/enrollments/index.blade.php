@extends('layouts.admin')
@section('title', __('ui.biometric_enrollments'))

@section('content')
<div class="page-head"><h1>{{ __('ui.biometric_enrollments') }}</h1>
    <div class="actions">
        <a href="{{ route('biometric.devices.index') }}" class="btn btn-ghost">{{ __('ui.biometric_devices') }}</a>
        <a href="{{ route('biometric.enrollments.create') }}" class="btn">+ {{ __('ui.add_mapping') }}</a>
    </div>
</div>

<div class="card">
    <h3 style="margin-top:0">{{ __('ui.unmapped_punches') }}</h3>
    @if($unmapped->isEmpty())
        <div class="empty">{{ __('ui.no_unmapped_punches') }}</div>
    @else
    <div class="overflow-x-auto">
    <table>
        <thead><tr><th>{{ __('ui.biometric_devices') }}</th><th>Device User ID</th><th>{{ __('ui.punches') }}</th><th>{{ __('ui.last_seen') }}</th><th></th></tr></thead>
        <tbody>
        @foreach($unmapped as $row)
            <tr>
                <td>{{ $row->device->name ?? '—' }}</td>
                <td><code>{{ $row->device_user_id }}</code></td>
                <td>{{ $row->punches }}</td>
                <td>{{ \Illuminate\Support\Carbon::parse($row->last_seen)->diffForHumans() }}</td>
                <td><a class="btn btn-sm" href="{{ route('biometric.enrollments.create', ['device_id' => $row->biometric_device_id, 'device_user_id' => $row->device_user_id]) }}">{{ __('ui.map') }}</a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>

<div class="card">
    <h3 style="margin-top:0">{{ __('ui.mapped') }}</h3>
    @if($enrollments->isEmpty())
        <div class="empty">{{ __('ui.no_mappings') }}</div>
    @else
    <div class="overflow-x-auto">
    <table>
        <thead><tr><th>{{ __('ui.biometric_devices') }}</th><th>Device User ID</th><th>{{ __('ui.name') }}</th><th>{{ __('ui.type') }}</th><th></th></tr></thead>
        <tbody>
        @foreach($enrollments as $e)
            <tr>
                <td>{{ $e->device->name ?? '—' }}</td>
                <td><code>{{ $e->device_user_id }}</code></td>
                <td>{{ $e->enrollable->full_name ?? '—' }}</td>
                <td>{{ str_contains($e->enrollable_type, 'Staff') ? __('ui.staff') : __('ui.student') }}</td>
                <td class="actions">
                    <form method="POST" action="{{ route('biometric.enrollments.destroy', $e) }}" onsubmit="return confirm('{{ __('ui.delete') }}?')">
                        @csrf @method('DELETE')<button class="btn btn-sm btn-danger">{{ __('ui.delete') }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div style="margin-top:1rem">{{ $enrollments->links() }}</div>
    @endif
</div>
@endsection
