@extends('layouts.admin')
@section('title', __('p8.extra_rates'))

@section('content')
<x-ui.page-head :title="__('p8.extra_rates')" :subtitle="__('p8.extra_rates_sub')" :back="route('payroll.extras.index')" />

<x-form :action="route('payroll.extra-rates.update')" method="PUT" :cancel="route('payroll.extras.index')">
    <x-form.section :title="__('p8.rates_section')" />
    @foreach($names as $name)
        <x-form.input :name="$name" :label="__('p8.rate_'.$name)" type="number" step="0.01" min="0" :max="$max" required col="4"
                      :value="$rates[$name]" prefix="৳" :hint="__('p8.rate_unit_'.$name)" />
    @endforeach

    <x-form.section :title="__('p8.notebook_basis')" />
    <x-form.radio name="notebook_basis" :label="__('p8.notebook_basis_label')" :value="$basis"
                  :options="['record' => __('p8.basis_record'), 'student' => __('p8.basis_student')]" />
    <div class="es-field col-12"><p class="es-hint">{{ __('p8.rates_zero_note') }}</p></div>
</x-form>
@endsection
