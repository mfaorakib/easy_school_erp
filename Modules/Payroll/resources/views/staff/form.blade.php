@extends('layouts.admin')
@section('title', __('ui.staff_salaries'))

@section('content')
<x-ui.page-head :title="($assignment->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.staff_salaries')" :back="route('payroll.staff.index')" />

<x-form :action="$assignment->exists ? route('payroll.staff.update', $assignment) : route('payroll.staff.store')"
        :method="$assignment->exists ? 'PUT' : 'POST'" :model="$assignment" :cancel="route('payroll.staff.index')"
        :submit="__('ui.assign')">
    @if($assignment->exists)
        <x-form.input name="staff_label" :label="__('ui.staff')" :value="$assignment->staff?->displayName()" disabled col="6" />
    @else
        <x-form.select name="staff_id" :label="__('ui.staff')" :options="$staffOptions" required col="6" />
    @endif
    <x-form.select name="salary_template_id" :label="__('ui.template')" :options="$templates" required col="6" />
</x-form>
@endsection
