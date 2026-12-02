@extends('layouts.admin')
@section('title', __('ui.generate_payroll'))

@section('content')
<x-ui.page-head :title="__('ui.generate_payroll')" :back="route('payroll.staff.index')" />

<x-ui.detail :items="[
    __('a3.staff_with_template') => $assignedCount,
    __('a3.staff_without_template') => $withoutTemplate,
]" />

<x-form :action="route('payroll.generate.store')" :submit="__('ui.generate_payroll')" :cancel="route('payroll.payslips.index')">
    <x-form.input name="period" type="month" :label="__('ui.period')" required col="4" :value="$period"
                  min="2000-01" :max="now()->format('Y-m')" />
    @if($withoutTemplateButPaid > 0)
        <x-form.checkbox name="include_untemplated" col="8" :checked="false"
                         :label="__('a3.include_untemplated', ['n' => $withoutTemplateButPaid])"
                         :hint="__('a3.include_untemplated_hint')" />
    @endif
    <p class="es-hint" style="grid-column:1/-1;margin:0">{{ __('a3.generate_help') }}</p>
</x-form>
@endsection
