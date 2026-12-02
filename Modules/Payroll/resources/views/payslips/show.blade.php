@extends('layouts.admin')
@section('title', __('ui.payslip'))

@section('content')
<style>@media print{.ui-head-actions,.ui-back,.sidebar,header,.topbar,.no-print{display:none !important}}</style>

<x-ui.page-head :title="__('ui.payslip').' — '.($payslip->staff?->displayName() ?? '—')" :subtitle="__('ui.period').' '.$payslip->period" :back="route('payroll.payslips.index')">
    <button type="button" class="btn btn-ghost" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('ui.print') }}</button>
    @can('payroll.edit')
        <a href="{{ route('payroll.payslips.edit', $payslip) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

{{-- The payslip itself (school, staff, earnings / deductions, gross / net, status, signatures) is the
     partial the bulk print page also uses, so the single and the bulk payslip can never drift. --}}
@include('payroll::payslips._slip-style')
@include('payroll::payslips._slip', ['payslip' => $payslip])

@if(! $payslip->isPaid())
    @can('payroll.edit')
        <div class="no-print">
            <h2 style="margin:1.25rem 0 .25rem">{{ __('ui.mark_paid') }}</h2>
            <x-form :action="route('payroll.payslips.pay', $payslip)" :submit="__('ui.mark_paid')">
                <x-form.select name="payment_method" :label="__('ui.payment_method')" :blank="false" required col="4" :value="'cash'"
                               :options="['cash' => __('ui.cash'), 'bank' => __('a3.bank'), 'cheque' => __('a3.cheque')]" />
                <x-form.select name="bank_account_id" :label="__('ui.bank_name')" :options="$bankAccounts" :placeholder="'— '.__('a3.only_for_bank').' —'" col="8"
                               :hint="__('a3.bank_required_hint')" />
            </x-form>
        </div>
    @endcan
@endif
@endsection
