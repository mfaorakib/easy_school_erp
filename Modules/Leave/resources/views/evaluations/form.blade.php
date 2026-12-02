@extends('layouts.admin')
@section('title', __('ui.evaluations'))

@section('content')
@php
    // The saved rows, then blank ones to type into (at least three, always one spare).
    $rows = collect($evaluation->criteria ?? [])->values();
    $count = max(3, $rows->count() + 1);
@endphp
<x-ui.page-head :title="($evaluation->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.evaluations')" :back="route('leave.evaluations.index')" />

<x-form :action="$evaluation->exists ? route('leave.evaluations.update', $evaluation) : route('leave.evaluations.store')"
        :method="$evaluation->exists ? 'PUT' : 'POST'" :model="$evaluation" :cancel="route('leave.evaluations.index')">
    <x-form.select name="staff_id" :label="__('ui.staff')" :options="$teachers" required col="6" />
    <x-form.input name="term" :label="__('ui.term')" maxlength="100" col="3" />
    <x-form.input type="date" name="evaluation_date" :label="__('ui.date')" required
                  :value="old('evaluation_date', optional($evaluation->evaluation_date)->format('Y-m-d') ?: date('Y-m-d'))"
                  min="2000-01-01" :max="date('Y-m-d')" col="3" />
    <x-form.textarea name="remarks" :label="__('a2.remarks')" maxlength="500" rows="2" />

    <x-form.section :title="__('ui.criteria')" :description="__('a2.criteria_hint')" />
    @for($i = 0; $i < $count; $i++)
        <x-form.input name="criteria[{{ $i }}][name]" :label="$i === 0 ? __('ui.name') : null" :aria-label="__('ui.name')" maxlength="120"
                      :placeholder="__('ui.name')" :value="data_get($rows, $i.'.name')" col="8" />
        <x-form.input type="number" name="criteria[{{ $i }}][score]" :label="$i === 0 ? __('ui.score').' (0–10)' : null" :aria-label="__('ui.score')"
                      step="0.5" min="0" max="10" :placeholder="__('ui.score').' /10'" :value="data_get($rows, $i.'.score')" col="4" />
    @endfor
    @error('criteria')<p class="es-error" role="alert" style="grid-column:1/-1">{{ $message }}</p>@enderror
</x-form>
@endsection
