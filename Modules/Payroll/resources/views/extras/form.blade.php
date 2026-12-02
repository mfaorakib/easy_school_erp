@extends('layouts.admin')
@section('title', __('p8.extra_duties'))

@section('content')
@php $fromSource = $extra->exists && $extra->source_id; @endphp
<x-ui.page-head :title="$extra->exists ? __('p8.edit_extra') : __('p8.add_extra')"
                :back="$extra->exists ? route('payroll.extras.show', $extra) : route('payroll.extras.index')" />

<x-form :action="$extra->exists ? route('payroll.extras.update', $extra) : route('payroll.extras.store')"
        :method="$extra->exists ? 'PUT' : 'POST'" :model="$extra" :cancel="route('payroll.extras.index')">
    <x-form.select name="staff_id" :label="__('ui.staff')" :options="$staffOptions" required col="6" :disabled="$fromSource"
                   :hint="$fromSource ? __('p8.locked_source_row') : null" />
    <x-form.input type="date" name="pay_date" :label="__('ui.date')" required min="2000-01-01" :max="now()->toDateString()" col="3" />
    <x-form.select name="kind" :label="__('p8.kind')" :options="$kinds" :blank="false" required col="3" :disabled="$fromSource" />

    <x-form.input name="description" :label="__('ui.description')" maxlength="255" col="12" />

    <x-form.input name="quantity" :label="__('ui.quantity')" type="number" step="0.01" min="0.01" max="99999" required col="4" :hint="__('p8.quantity_hint')" />
    <x-form.input name="rate" :label="__('p8.rate')" type="number" step="0.01" min="0" max="9999999.99" col="4"
                  :hint="__('p8.rate_blank_hint')" />
    <x-form.input name="amount" :label="__('p8.amount_override')" type="number" step="0.01" min="0.01" max="9999999.99" col="4"
                  :value="$extra->amount_overridden ? $extra->amount : null" :hint="__('p8.amount_override_hint')" />
    <x-form.input name="override_reason" :label="__('p8.override_reason')" maxlength="255" col="12" :value="$extra->override_reason" />

    <div class="es-field col-12">
        <p class="es-hint">{{ __('p8.rate_card_now') }}:
            {{ __('p8.kind_exam_duty') }} {{ number_format($rates['exam_duty_invigilator'], 2) }} /
            {{ __('p8.kind_proxy_class') }} {{ number_format($rates['proxy_class'], 2) }} /
            {{ __('p8.kind_notebook_check') }} {{ number_format($rates['notebook_check'], 2) }} /
            {{ __('p8.kind_extra_class') }} {{ number_format($rates['extra_class'], 2) }} /
            {{ __('p8.kind_overtime') }} {{ number_format($rates['overtime'], 2) }}</p>
    </div>
</x-form>
@endsection
