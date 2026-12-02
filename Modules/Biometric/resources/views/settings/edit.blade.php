@extends('layouts.admin')
@section('title', __('ui.settings'))

@section('content')
<x-ui.page-head :title="__('ui.biometric_devices').' — '.__('ui.settings')" :subtitle="__('ui.biometric_settings_help')" :back="route('biometric.devices.index')" />

<x-form :action="route('biometric.settings.update')" method="PUT" :cancel="route('biometric.devices.index')" :submit="__('ui.update')">
    <x-form.section :title="__('ui.staff')" />
    <x-form.input type="time" name="staff_day_start" :label="__('ui.day_start_time')" :value="$s['staff_day_start'] ?? '09:00'" required col="6" />
    <x-form.input type="number" name="staff_late_grace_minutes" :label="__('ui.late_grace_minutes')" :value="$s['staff_late_grace_minutes'] ?? 15" min="0" max="120" step="1" required col="6" />
    <x-form.section :title="__('ui.student')" />
    <x-form.input type="time" name="student_day_start" :label="__('ui.day_start_time')" :value="$s['student_day_start'] ?? '08:00'" required col="6" />
    <x-form.input type="number" name="student_late_grace_minutes" :label="__('ui.late_grace_minutes')" :value="$s['student_late_grace_minutes'] ?? 15" min="0" max="120" step="1" required col="6" />
</x-form>
@endsection
