@extends('layouts.admin')
@section('title', __('a3.wallet_transactions'))

@section('content')
<x-ui.page-head :title="($transaction->type === 'credit' ? __('a3.deposit') : __('a3.withdraw')).' '.number_format($transaction->amount, 2)"
                :subtitle="__('a3.wallet_transactions')" :back="route('wallet.transactions.index')">
    @can('wallet.edit')
        <a href="{{ route('wallet.transactions.edit', $transaction) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('a3.date') => $transaction->transacted_on?->format('d M Y'),
    __('ui.wallet') => $transaction->wallet?->user?->name,
    __('ui.amount') => number_format($transaction->amount, 2),
    __('a3.balance_after') => number_format($transaction->balance_after, 2),
    __('a3.note') => $transaction->note,
]">
    <div><dt>{{ __('a3.type') }}</dt><dd><x-ui.badge :tone="$transaction->type === 'credit' ? 'success' : 'danger'" :label="$transaction->type === 'credit' ? __('a3.deposit') : __('a3.withdraw')" /></dd></div>
</x-ui.detail>
@endsection
