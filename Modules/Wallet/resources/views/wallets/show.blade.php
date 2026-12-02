@extends('layouts.admin')
@section('title', __('ui.wallets'))

@section('content')
<x-ui.page-head :title="$wallet->user?->name ?? '—'" :subtitle="__('ui.wallets')" :back="route('wallet.wallets.index')">
    @can('wallet.edit')
        <a href="{{ route('wallet.wallets.edit', $wallet) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.user') => $wallet->user?->name,
    __('a3.email_or_username') => $wallet->user?->email ?? $wallet->user?->username,
    __('ui.balance') => number_format($wallet->balance, 2),
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$wallet->is_active ? 'active' : 'inactive'" /></dd></div>
</x-ui.detail>

<x-ui.table :title="__('a3.recent_transactions')">
    <x-slot:head>
        <th>{{ __('a3.date') }}</th>
        <th>{{ __('a3.type') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th class="col-num">{{ __('a3.balance_after') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($recent as $t)
        <x-ui.tr :loop="$loop" :row="$t">
            <td>{{ $t->transacted_on?->format('d M Y') }}</td>
            <td><x-ui.badge :tone="$t->type === 'credit' ? 'success' : 'danger'" :label="$t->type === 'credit' ? __('a3.deposit') : __('a3.withdraw')" /></td>
            <td class="col-num">{{ number_format($t->amount, 2) }}</td>
            <td class="col-num">{{ number_format($t->balance_after, 2) }}</td>
            <td class="ui-actions-cell"><x-ui.row-actions :view="route('wallet.transactions.show', $t)" view-can="wallet.view" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
