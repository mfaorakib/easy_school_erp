@extends('layouts.admin')
@section('title', __('ui.payslip'))

@section('content')
<x-ui.page-head :title="__('ui.edit').' — '.__('ui.payslip')" :subtitle="($payslip->staff?->displayName() ?? '').' · '.$payslip->period" :back="route('payroll.payslips.show', $payslip)" />

{{-- The amounts are a snapshot of the month the payslip was generated for (and, once paid, are booked in
     Accounting), so they are not editable; the note is. --}}
<x-form :action="route('payroll.payslips.update', $payslip)" method="PUT" :model="$payslip" :cancel="route('payroll.payslips.show', $payslip)">
    <x-form.input name="note" :label="__('a3.note')" maxlength="255" :hint="__('a3.payslip_note_hint')" />
</x-form>
@endsection
