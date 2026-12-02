@extends('layouts.admin')
@section('title', __('ui.student_leave'))

@section('content')
<x-ui.page-head :title="__('ui.edit').' — '.__('ui.student_leave')" :back="route('leave.student.index')" />

<x-form :action="route('leave.student.update', $application)" method="PUT" :model="$application" :cancel="route('leave.student.index')">
    <x-form.input name="student_name" :label="__('a2.student')" :value="optional($application->student)->full_name" disabled col="6" />
    <x-form.select name="leave_type_id" :label="__('ui.leave_types')" :options="$types" required col="6" />
    <x-form.input type="date" name="from_date" :label="__('ui.from_date')" required col="6" />
    <x-form.input type="date" name="to_date" :label="__('ui.to_date')" required col="6" />
    <x-form.textarea name="reason" :label="__('ui.reason')" required maxlength="1000" rows="3" />
</x-form>
@endsection
