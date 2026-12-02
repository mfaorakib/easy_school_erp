@extends('layouts.admin')
@section('title', __('ui.fee_masters'))

@section('content')
<x-ui.page-head :title="($master->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.fee_masters')" :back="route('fees.masters.index')" />

<x-form :action="$master->exists ? route('fees.masters.update', $master) : route('fees.masters.store')"
        :method="$master->exists ? 'PUT' : 'POST'" :model="$master" :cancel="route('fees.masters.index')">
    <x-form.section :title="__('a4.fee')" />
    <x-form.select name="fee_group_id" :label="__('a4.group')" :options="$groups" required col="4" />
    <x-form.select name="fee_type_id" :label="__('a4.type')" :options="$types" required col="4" />
    <x-form.select name="class_id" :label="__('ui.classes').' ('.__('ui.optional').')'" :options="$classes" :placeholder="__('a4.any_class')" col="4" />
    <x-form.input name="amount" type="number" :label="__('ui.amount')" required step="0.01" min="0.01" max="9999999.99" col="4" />
    <x-form.input name="due_date" type="date" :label="__('a4.due_date')" min="2000-01-02" max="2099-12-31" col="4" />

    @if($autoLateFine)
        <x-form.section :title="__('a4.late_fine')" :description="__('a4.late_fine_hint')" />
        <x-form.radio name="fine_type" :label="__('a4.fine_type')" required col="6"
                      :options="['none' => __('a4.fine_none'), 'percentage' => __('a4.percentage'), 'fixed' => __('a4.fixed')]"
                      :value="$master->fine_type ?? 'none'" />
        <x-form.input name="fine_value" type="number" :label="__('a4.fine_value')" step="0.01" min="0" max="9999999.99"
                      :hint="__('a4.fine_value_hint')" col="6" />
    @else
        {{-- Automatic late fines are switched off: the fields are hidden, and what is saved on this fee is left as it is. --}}
        <div class="es-field col-12">
            <p class="es-hint"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> {{ __('p12.master_fine_off_note') }}
                @can('fees.masters.edit')<a href="{{ route('fees.rules.edit') }}">{{ __('p12.rules_title') }}</a>@endcan
            </p>
        </div>
    @endif
</x-form>
@endsection
