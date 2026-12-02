@extends('layouts.admin')
@php $typeLabel = $type === 'income' ? __('ui.income') : __('ui.expense'); @endphp
@section('title', $typeLabel)

@section('content')
<x-ui.page-head :title="($transaction->exists ? __('ui.edit') : __('ui.add')).' — '.$typeLabel" :back="route('accounting.transactions.index', ['type' => $type])" />

<x-form :action="$transaction->exists ? route('accounting.transactions.update', $transaction) : route('accounting.transactions.store')"
        :method="$transaction->exists ? 'PUT' : 'POST'" :model="$transaction" :files="true"
        :cancel="route('accounting.transactions.index', ['type' => $type])">
    <input type="hidden" name="type" value="{{ $type }}">

    <x-form.select name="account_head_id" :label="__('ui.head')" :options="$heads" required col="6" />
    <x-form.input name="title" :label="__('a3.title')" required maxlength="255" col="6" />
    <x-form.input name="amount" :label="__('ui.amount')" type="number" step="0.01" min="0.01" max="99999999.99" required col="3" />
    <x-form.input name="transaction_date" :label="__('a3.date')" type="date" required col="3"
                  min="2000-01-01" :max="now()->toDateString()"
                  :value="optional($transaction->transaction_date)->format('Y-m-d') ?: now()->toDateString()" />
    <x-form.select name="payment_method" :label="__('ui.payment_method')" :options="$methods" :blank="false" required col="3"
                   :value="$transaction->payment_method ?: 'cash'" />
    <x-form.select name="bank_account_id" :label="__('a3.account')" :options="$banks" :placeholder="'— '.__('ui.cash').' —'" col="3" />
    <x-form.input name="reference" :label="__('ui.reference')" maxlength="255" />
    <x-form.textarea name="note" :label="__('a3.note')" maxlength="1000" />
    <x-form.file name="attachment" :label="__('a3.attachment')" accept="image/*,.pdf"
                 :current="$transaction->attachmentUrl()" />
</x-form>
@endsection
