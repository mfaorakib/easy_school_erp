@extends('layouts.admin')
@section('title', __('ui.payslip').' — '.$staff->displayName())

@section('content')
<style>@media print{.ui-head-actions,.ui-back,.sidebar,header,.topbar,.no-print{display:none !important}}</style>

<x-ui.page-head :title="__('ui.payslip').' — '.$staff->displayName()" :subtitle="__('ui.period').' '.$payslip->period" :back="route('hr.staff.show', ['staff' => $staff, 'tab' => 'earnings', 'year' => $payslip->academic_year_id])">
    <button type="button" class="btn btn-ghost" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('ui.print') }}</button>
</x-ui.page-head>

{{-- The payslip itself is the Payroll module's partial (the single and the bulk payslip use it too), so every figure is the stored one. --}}
@include('payroll::payslips._slip-style')
@include('payroll::payslips._slip', ['payslip' => $payslip])
@endsection
