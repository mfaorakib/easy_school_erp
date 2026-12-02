@extends('layouts.admin')
@section('title', __('p6.proxy_class'))

@section('content')
<x-ui.page-head :title="__('ui.edit').' — '.$proxy->slotLabel()" :subtitle="$proxy->date?->format('d M Y').' · '.($proxy->absentTeacher?->displayName() ?? '—')" :back="route('timetable.proxy.show', $proxy)" />

{{-- The slot itself (date, class, period) is fixed: to move a proxy to another class or day, cancel it and assign a new one on the board. --}}
<x-form :action="route('timetable.proxy.update', $proxy)" method="PUT" :model="$proxy" :cancel="route('timetable.proxy.show', $proxy)">
    <x-form.select name="substitute_teacher_id" :label="__('p6.substitute')" :options="$options" :value="$proxy->substitute_teacher_id"
        :hint="__('p6.only_free_hint')" required col="6" />
    <x-form.select name="reason" :label="__('p6.reason')" :options="$reasons" :value="$proxy->reason" :blank="false" required col="6" />
    <x-form.textarea name="notes" :label="__('ui.notes')" maxlength="500" rows="3" />
</x-form>
@endsection
