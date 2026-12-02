@extends('layouts.admin')
@section('title', __('ui.add_mapping'))

@section('content')
<x-ui.page-head :title="$enrollment->exists ? __('ui.edit').' — '.__('ui.biometric_enrollments') : __('ui.add_mapping')" :back="route('biometric.enrollments.index')" />

@php
    $isStaff = old('enrollable_type', str_contains((string) $enrollment->enrollable_type, 'Staff') ? 'staff' : 'student') === 'staff';
    $personId = $enrollment->exists ? $enrollment->enrollable_id : null;
    $personName = $enrollment->exists ? ($enrollment->enrollable?->full_name) : null;
    $studentId = old('student_id', ! $isStaff ? $personId : null);
    $staffId = old('staff_id', $isStaff ? $personId : null);
    $studentName = $studentId ? (\Modules\AcademicCore\Models\Student::find($studentId)?->full_name ?? ($enrollment->exists && ! $isStaff ? $personName : null)) : null;
    $staffName = $staffId ? (\Modules\HumanResource\Models\Staff::find($staffId)?->full_name ?? ($enrollment->exists && $isStaff ? $personName : null)) : null;
@endphp

@if($devices->isEmpty())
    <div class="card"><x-ui.empty :text="__('a8.no_devices')" /></div>
@else
<x-form :action="$enrollment->exists ? route('biometric.enrollments.update', $enrollment) : route('biometric.enrollments.store')"
        :method="$enrollment->exists ? 'PUT' : 'POST'" :cancel="route('biometric.enrollments.index')" :submit="__('ui.map')">
    <x-form.select name="biometric_device_id" :label="__('ui.biometric_devices')" :options="$devices" :value="$enrollment->biometric_device_id" required col="6" />
    <x-form.input name="device_user_id" label="Device User ID" :value="$enrollment->device_user_id" required maxlength="191" col="6" :hint="__('a8.device_user_hint')" />
    <x-form.radio name="enrollable_type" :label="__('ui.type')" :value="$isStaff ? 'staff' : 'student'" required
                  :options="['student' => __('ui.student'), 'staff' => __('ui.staff')]" />
    <x-form.field name="student_id" :label="__('ui.student')" col="6" class="js-person-student">
        <div data-picker="students" data-picker-name="student_id" data-picker-value="{{ $studentId }}" data-picker-label="{{ $studentName }}"
             data-picker-placeholder="{{ __('a8.search_student_ph') }}"></div>
    </x-form.field>
    <x-form.field name="staff_id" :label="__('ui.staff')" col="6" class="js-person-staff">
        <div data-picker="staff" data-picker-name="staff_id" data-picker-value="{{ $staffId }}" data-picker-label="{{ $staffName }}"
             data-picker-placeholder="{{ __('a8.search_staff_ph') }}"></div>
    </x-form.field>
    @error('enrollable_id')<div class="es-field col-12 has-error"><p class="es-error" role="alert">{{ $message }}</p></div>@enderror
</x-form>

{{-- One person picker is shown at a time: the one that matches the chosen type. --}}
<script>
(function () {
    var form = document.querySelector('input[name="enrollable_type"]');
    if (!form) return;
    form = form.closest('form');
    if (!form || form.dataset.personToggle) return;
    form.dataset.personToggle = '1';
    var student = form.querySelector('.js-person-student'), staff = form.querySelector('.js-person-staff');
    function sync() {
        var t = (form.querySelector('input[name="enrollable_type"]:checked') || {}).value || 'student';
        if (student) student.style.display = t === "staff" ? "none" : "";
        if (staff) staff.style.display = t !== "staff" ? "none" : "";
    }
    form.addEventListener('change', function (e) { if (e.target.name === 'enrollable_type') sync(); });
    sync();
})();
</script>
@endif
@endsection
