@extends('layouts.admin')
@section('title', __('ui.wallets'))

@section('content')
<x-ui.page-head :title="($wallet->exists ? __('ui.edit') : __('a3.open_wallet')).' — '.__('ui.wallets')" :back="route('wallet.wallets.index')" />

<x-form :action="$wallet->exists ? route('wallet.wallets.update', $wallet) : route('wallet.wallets.store')"
        :method="$wallet->exists ? 'PUT' : 'POST'" :model="$wallet" :cancel="route('wallet.wallets.index')"
        :submit="$wallet->exists ? __('ui.update') : __('a3.open_wallet')">
    @if($wallet->exists)
        {{-- The owner and the balance are fixed: the balance only moves through the ledger. --}}
        <x-form.input name="owner_label" :label="__('ui.user')" :value="$wallet->user?->name" disabled col="6" />
        <x-form.input name="balance_label" :label="__('ui.balance')" :value="number_format($wallet->balance, 2)" disabled col="6" />
        <x-form.checkbox name="is_active" :label="__('ui.active')" :hint="__('a3.wallet_active_hint')" :checked="$wallet->is_active" />
    @else
        <x-form.select name="user_id" :label="__('ui.user')" :options="$users" required col="12" />
    @endif
</x-form>
@endsection
