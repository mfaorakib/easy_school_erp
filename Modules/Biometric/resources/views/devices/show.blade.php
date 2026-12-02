@extends('layouts.admin')
@section('title', __('ui.biometric_devices'))

@section('content')
<x-ui.page-head :title="$device->name" :subtitle="__('ui.biometric_devices')" :back="route('biometric.devices.index')">
    @can('biometric.edit')
        <a href="{{ route('biometric.devices.edit', $device) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
        <form method="POST" action="{{ route('biometric.devices.test', $device) }}" style="display:inline">@csrf<button class="btn btn-ghost"><i class="fa-solid fa-plug" aria-hidden="true"></i>{{ __('ui.test_connection') }}</button></form>
        <form method="POST" action="{{ route('biometric.devices.sync', $device) }}" style="display:inline">@csrf<button class="btn btn-ghost"><i class="fa-solid fa-rotate" aria-hidden="true"></i>{{ __('ui.sync_now') }}</button></form>
    @endcan
</x-ui.page-head>

@if ($errors->has('connection'))
    <div class="es-form-errors" role="alert" style="margin-bottom:1rem"><strong><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> {{ __('ui.connection_failed') }}</strong><ul><li>{{ $errors->first('connection') }}</li></ul></div>
@endif

<x-ui.detail :items="[
    __('ui.name') => $device->name,
    __('ui.location') => $device->location,
    'IP : '.__('ui.port') => $device->ip_address.':'.$device->port,
    __('ui.sync_every_minutes') => $device->sync_interval_minutes,
    __('ui.status') => $device->is_active ? __('ui.active') : __('ui.inactive'),
    __('a8.mappings') => $device->enrollments_count,
    __('ui.last_sync') => $device->last_synced_at ? $device->last_synced_at->diffForHumans().' ['.$device->last_sync_status.']' : __('ui.never_synced'),
    __('a8.last_sync_message') => $device->last_sync_message,
]" />

<x-ui.table :paginator="$logs" :title="__('ui.logs')" :empty="__('ui.no_records')" :per-page="false">
    <x-slot:toolbar>
        <a class="btn btn-sm btn-ghost" href="{{ route('biometric.logs.index', ['device_id' => $device->id]) }}">{{ __('ui.view_all') }}</a>
    </x-slot:toolbar>
    <x-slot:head>
        <th>Device User ID</th>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.punch_time') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($logs as $log)
        <x-ui.tr :loop="$loop" :row="$log">
            <td><code>{{ $log->device_user_id }}</code></td>
            <td>{{ $log->enrollable?->full_name ?? __('ui.unmapped') }}</td>
            <td>{{ $log->punch_time->format('Y-m-d H:i:s') }}</td>
            <td><x-ui.badge :tone="$log->attendance_written_at ? 'success' : 'warning'" :label="$log->attendance_written_at ? __('ui.applied') : __('ui.pending')" /></td>
            <td class="ui-actions-cell"><x-ui.row-actions :view="route('biometric.logs.show', $log)" view-can="biometric.view" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
