@extends('layouts.admin')
@section('title', __('ui.biometric_enrollments'))

@section('content')
<x-ui.page-head :title="($enrollment->enrollable?->full_name ?? '#'.$enrollment->enrollable_id).' · '.$enrollment->device_user_id" :subtitle="__('ui.biometric_enrollments')" :back="route('biometric.enrollments.index')">
    @can('biometric.edit')
        <a href="{{ route('biometric.enrollments.edit', $enrollment) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.biometric_devices') => $enrollment->device?->name,
    'Device User ID' => $enrollment->device_user_id,
    __('ui.name') => $enrollment->enrollable?->full_name,
    __('ui.type') => str_contains((string) $enrollment->enrollable_type, 'Staff') ? __('ui.staff') : __('ui.student'),
    __('a8.mapped_on') => $enrollment->created_at?->format('d M Y H:i'),
]" />

<x-ui.table :paginator="$logs" :title="__('ui.logs')" :empty="__('ui.no_records')" :per-page="false">
    <x-slot:head>
        <th>{{ __('ui.punch_time') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($logs as $log)
        <x-ui.tr :loop="$loop" :row="$log">
            <td>{{ $log->punch_time->format('Y-m-d H:i:s') }}</td>
            <td><x-ui.badge :tone="$log->attendance_written_at ? 'success' : 'warning'" :label="$log->attendance_written_at ? __('ui.applied') : __('ui.pending')" /></td>
            <td class="ui-actions-cell"><x-ui.row-actions :view="route('biometric.logs.show', $log)" view-can="biometric.view" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
