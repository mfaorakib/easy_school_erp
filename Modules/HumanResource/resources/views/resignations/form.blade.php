@extends('layouts.admin')
@section('title', __('ui.resignations'))

@section('content')
<x-ui.page-head :title="($resignation->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.resignations')" :back="route('hr.resignations.index')" />

<x-form :action="$resignation->exists ? route('hr.resignations.update', $resignation) : route('hr.resignations.store')"
        :method="$resignation->exists ? 'PUT' : 'POST'" :model="$resignation" :cancel="route('hr.resignations.index')">
    @if($resignation->exists)
        <x-form.input name="staff_name" :label="__('ui.staff')" :value="optional($resignation->staff)->displayName()" disabled col="6" />
    @else
        <x-form.select name="staff_id" :label="__('ui.staff')" :options="$staffOptions" required col="6" />
    @endif
    <x-form.input type="date" name="intended_last_day" :label="__('ui.intended_last_day')" required
                  :min="date('Y-m-d')" :max="now()->addYear()->toDateString()" col="6" />
    <x-form.textarea name="reason" :label="__('ui.reason')" maxlength="500" rows="3" />
</x-form>
@endsection
