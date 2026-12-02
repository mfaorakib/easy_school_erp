@extends('layouts.admin')
@section('title', __('a3.wallet_transactions'))

@section('content')
<x-ui.page-head :title="__('ui.edit').' — '.__('a3.wallet_transactions')" :back="route('wallet.transactions.index')" />

{{-- A posted amount is never changed in place (the balance after every later row depends on it):
     reverse the row and post a new one instead. The note and the date can be corrected. --}}
<x-form :action="route('wallet.transactions.update', $transaction)" method="PUT" :model="$transaction" :cancel="route('wallet.transactions.index')">
    <x-form.input name="wallet_label" :label="__('ui.wallet')" :value="$transaction->wallet?->user?->name" disabled col="4" />
    <x-form.input name="type_label" :label="__('a3.type')" :value="$transaction->type === 'credit' ? __('a3.deposit') : __('a3.withdraw')" disabled col="4" />
    <x-form.input name="amount_label" :label="__('ui.amount')" :value="number_format($transaction->amount, 2)" disabled col="4"
                  :hint="__('a3.amount_locked')" />
    <x-form.input name="transacted_on" :label="__('a3.date')" type="date" required col="4"
                  min="2000-01-01" :max="now()->toDateString()" />
    <x-form.input name="note" :label="__('a3.note')" maxlength="255" col="8" />
</x-form>
@endsection
