@extends('layouts.admin')
@section('title', __('ui.assign_shifts'))

@section('content')
<x-ui.page-head :title="__('ui.assign_shifts').' — '.$staff->displayName()" :back="route('leave.shifts.assign')" />

<x-form :action="route('leave.shifts.assign.store')" :cancel="route('leave.shifts.assign')">
    <input type="hidden" name="staff_id" value="{{ $staff->id }}">
    <x-form.input name="staff_name" :label="__('ui.staff')" :value="$staff->displayName()" disabled col="6" />
    <x-form.select name="shift_id" :label="__('a2.shift')" :options="$shifts" :value="optional($assignment)->shift_id"
                   :placeholder="__('a2.no_shift_option')" :hint="__('a2.no_shift_hint')" col="6" />
</x-form>
@endsection
