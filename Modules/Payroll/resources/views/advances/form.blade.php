@extends('layouts.admin')
@section('title', __('ui.salary_advances'))

@section('content')
<x-ui.page-head :title="__('ui.edit').' — '.__('ui.salary_advances')" :subtitle="$advance->staff?->displayName()" :back="route('payroll.advances.show', $advance)" />

<x-form :action="route('payroll.advances.update', $advance)" method="PUT" :model="$advance" :cancel="route('payroll.advances.show', $advance)">
    @if($advance->status === 'pending')
        <x-form.input name="amount" :label="__('ui.amount')" type="number" step="0.01" min="1" max="9999999.99" required col="4" />
    @else
        <x-form.input name="amount_label" :label="__('ui.amount')" :value="number_format($advance->amount, 2)" disabled col="4"
                      :hint="__('a3.advance_amount_locked')" />
    @endif
    <x-form.textarea name="reason" :label="__('ui.reason')" maxlength="500" col="12" />
    @if($advance->status !== 'pending')
        <x-form.input name="review_note" :label="__('a3.review_note')" maxlength="255" />
    @endif
</x-form>
@endsection
