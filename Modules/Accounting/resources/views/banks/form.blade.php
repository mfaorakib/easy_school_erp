@extends('layouts.admin')
@section('title', __('ui.bank_accounts'))

@section('content')
<x-ui.page-head :title="($account->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.bank_accounts')" :back="route('accounting.banks.index')" />

<x-form :action="$account->exists ? route('accounting.banks.update', $account) : route('accounting.banks.store')"
        :method="$account->exists ? 'PUT' : 'POST'" :model="$account" :cancel="route('accounting.banks.index')">
    <x-form.input name="bank_name" :label="__('ui.bank_name')" required maxlength="255" col="6" />
    <x-form.input name="account_name" :label="__('a3.account_name')" maxlength="255" col="6" />
    <x-form.input name="account_number" :label="__('a3.account_no')" maxlength="255" col="4" />
    <x-form.input name="account_type" :label="__('a3.type')" maxlength="255" col="4" />
    <x-form.input name="opening_balance" :label="__('ui.opening_balance')" type="number" step="0.01" min="0" max="99999999.99" required col="4"
                  :value="$account->exists ? $account->opening_balance : 0" />
    <x-form.textarea name="note" :label="__('a3.note')" maxlength="1000" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$account->exists ? $account->is_active : true" />
</x-form>
@endsection
