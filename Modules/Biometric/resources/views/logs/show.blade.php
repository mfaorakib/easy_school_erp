@extends('layouts.admin')
@section('title', __('ui.logs'))

@section('content')
<x-ui.page-head :title="$log->punch_time->format('Y-m-d H:i:s')" :subtitle="__('ui.logs')" :back="route('biometric.logs.index')" />

<x-ui.detail :items="[
    __('ui.biometric_devices') => $log->device?->name,
    'Device User ID' => $log->device_user_id,
    __('ui.name') => $log->enrollable?->full_name ?? __('ui.unmapped'),
    __('ui.punch_time') => $log->punch_time->format('Y-m-d H:i:s'),
    __('a8.verify_mode') => $log->verify_mode,
    __('a8.punch_type') => $log->punch_type,
    __('ui.status') => $log->attendance_written_at ? __('ui.applied').' ('.$log->attendance_written_at->format('Y-m-d H:i').')' : __('ui.pending'),
    __('a8.imported_at') => $log->created_at?->format('Y-m-d H:i:s'),
]" />
@endsection
