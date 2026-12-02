@extends('layouts.admin')
@section('title', __('ui.logs'))

@section('content')
<x-ui.page-head :title="__('ui.biometric_devices').' — '.__('ui.logs')" :subtitle="__('a8.logs_sub')" :back="route('biometric.devices.index')" />

<x-ui.table :paginator="$logs" :search="__('a8.search_logs_ph')">
    <x-slot:filters>
        <x-form.select name="device_id" :options="$devices" :value="$deviceId" :placeholder="__('a8.all_devices')" />
        <x-form.select name="status" :value="request('status')" :placeholder="__('a8.all_statuses')"
                       :options="['applied' => __('ui.applied'), 'pending' => __('ui.pending')]" />
        <x-form.input type="date" name="date" :value="$date" aria-label="{{ __('ui.date') }}" title="{{ __('ui.date') }}" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.biometric_devices') }}</th>
        <th>Device User ID</th>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.punch_time') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($logs as $log)
        <x-ui.tr :loop="$loop" :row="$log">
            <td>{{ $log->device->name ?? '—' }}</td>
            <td><code>{{ $log->device_user_id }}</code></td>
            <td>{{ $log->enrollable->full_name ?? __('ui.unmapped') }}</td>
            <td>{{ $log->punch_time->format('Y-m-d H:i:s') }}</td>
            <td><x-ui.badge :tone="$log->attendance_written_at ? 'success' : 'warning'" :label="$log->attendance_written_at ? __('ui.applied') : __('ui.pending')" /></td>
            <td class="ui-actions-cell"><x-ui.row-actions :view="route('biometric.logs.show', $log)" view-can="biometric.view" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
