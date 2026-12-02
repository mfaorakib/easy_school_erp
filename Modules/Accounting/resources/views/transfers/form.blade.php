@extends('layouts.admin')
@section('title', __('ui.transfer'))

@section('content')
<x-ui.page-head :title="($transfer->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.transfer')" :back="route('accounting.transfers.index')" />

<x-form :action="$transfer->exists ? route('accounting.transfers.update', $transfer) : route('accounting.transfers.store')"
        :method="$transfer->exists ? 'PUT' : 'POST'" :model="$transfer" :cancel="route('accounting.transfers.index')"
        :submit="$transfer->exists ? __('ui.update') : __('ui.transfer')">
    @if($transfer->exists)
        {{-- The accounts and the amount are fixed once money has moved; only the purpose and the date can be corrected. --}}
        <x-form.input name="from_label" :label="__('ui.from_account')" :value="$transfer->fromAccount?->label()" disabled col="4" />
        <x-form.input name="to_label" :label="__('ui.to_account')" :value="$transfer->toAccount?->label()" disabled col="4" />
        <x-form.input name="amount_label" :label="__('ui.amount')" :value="number_format($transfer->amount, 2)" disabled col="4" />
        <x-form.input name="purpose" :label="__('ui.purpose')" maxlength="255" col="8" />
    @else
        <x-form.select name="from_bank_account_id" :label="__('ui.from_account')" :options="$accounts" required col="6" />
        <x-form.select name="to_bank_account_id" :label="__('ui.to_account')" :options="$accounts" required col="6" />
        <x-form.input name="amount" :label="__('ui.amount')" type="number" step="0.01" min="0.01" max="99999999.99" required col="4" />
        <x-form.input name="purpose" :label="__('ui.purpose')" maxlength="255" col="4" />
    @endif
    <x-form.input name="transfer_date" :label="__('a3.date')" type="date" required col="4"
                  min="2000-01-01" :max="now()->toDateString()"
                  :value="optional($transfer->transfer_date)->format('Y-m-d') ?: now()->toDateString()" />
</x-form>
@endsection
