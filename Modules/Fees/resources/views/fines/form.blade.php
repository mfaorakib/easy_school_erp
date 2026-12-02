@extends('layouts.admin')
@section('title', __('ui.student_fines'))

@section('content')
<x-ui.page-head :title="__('ui.edit').' — '.__('ui.student_fines')" :subtitle="$fine->receipt_no" :back="route('fees.fines.index')" />

<x-form :action="route('fees.fines.update', $fine)" method="PUT" :model="$fine" :cancel="route('fees.fines.index')">
    <x-form.field name="student" :label="__('ui.student')" col="12">
        <div class="ui-cell-title">{{ $fine->studentLabel() }}</div>
    </x-form.field>
    <x-form.input name="reason" :label="__('ui.reason')" required maxlength="191" col="12" />
    <x-form.input name="amount" type="number" :label="__('ui.amount')" required step="0.01" min="0.01" max="9999999.99" col="4" />
    <x-form.input name="fine_date" type="date" :label="__('a4.fine_date')" required
                  :min="now()->subYears(3)->toDateString()" :max="now()->toDateString()" col="4" />
    <x-form.input name="reference_name" :label="__('p12.reference_name')" maxlength="150"
                  :hint="__('p12.reference_hint')" col="4" />
</x-form>
@endsection
