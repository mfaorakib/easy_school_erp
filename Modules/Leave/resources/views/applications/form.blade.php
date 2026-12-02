@extends('layouts.admin')
@section('title', __('ui.leave_applications'))

@section('content')
<x-ui.page-head :title="$application->exists ? __('ui.edit').' — '.__('ui.leave_applications') : __('ui.apply_leave')" :back="route('leave.applications.index')" />

<x-form :action="$application->exists ? route('leave.applications.update', $application) : route('leave.applications.store')"
        :method="$application->exists ? 'PUT' : 'POST'" :model="$application" :cancel="route('leave.applications.index')"
        :submit="$application->exists ? __('ui.update') : __('ui.apply_leave')">
    @if($application->exists)
        <x-form.input name="staff_name" :label="__('ui.staff')" :value="optional($application->staff)->displayName()" disabled col="6" />
    @else
        <x-form.select name="staff_id" :label="__('ui.staff')" :options="$staff" :value="$staff->count() === 1 ? $staff->keys()->first() : null" required col="6" />
    @endif
    <x-form.select name="leave_type_id" :label="__('ui.leave_types')" :options="$types" required col="6" />
    <x-form.input type="date" name="from_date" :label="__('ui.from_date')" required
                  :value="old('from_date', optional($application->from_date)->format('Y-m-d') ?: date('Y-m-d'))"
                  :min="$application->exists ? null : now()->subDays(\Modules\Leave\Services\LeaveService::MAX_BACKDATE_DAYS)->toDateString()" :max="now()->addYear()->toDateString()" col="6" />
    <x-form.input type="date" name="to_date" :label="__('ui.to_date')" required
                  :min="$application->exists ? null : now()->subDays(\Modules\Leave\Services\LeaveService::MAX_BACKDATE_DAYS)->toDateString()" :max="now()->addYear()->toDateString()" col="6" />
    <x-form.textarea name="reason" :label="__('ui.reason')" maxlength="500" rows="4" />
</x-form>
@endsection
