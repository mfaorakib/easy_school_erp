@extends('layouts.admin')
@section('title', __('a3.wallet_history'))

@section('content')
<x-ui.page-head :title="__('a3.wallet_history')" />

<x-ui.table :paginator="$transactions" search trash>
    <x-slot:filters>
        <x-form.select name="wallet_id" :options="$wallets" :value="$walletId" :placeholder="__('ui.wallet')" />
        <x-form.select name="type" :value="$type" :placeholder="__('a3.type')"
                       :options="['credit' => __('a3.deposit'), 'debit' => __('a3.withdraw')]" />
        <x-form.input type="date" name="from" :value="$from" :aria-label="__('ui.from')" />
        <x-form.input type="date" name="to" :value="$to" :aria-label="__('ui.to')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a3.date') }}</th>
        <th>{{ __('ui.user') }}</th>
        <th>{{ __('a3.type') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th class="col-num">{{ __('a3.balance_after') }}</th>
        <th>{{ __('a3.note') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($transactions as $t)
        <x-ui.tr :loop="$loop" :row="$t">
            <td>{{ $t->transacted_on?->format('d M Y') }}</td>
            <td>{{ $t->wallet?->user?->name ?? '—' }}</td>
            <td><x-ui.badge :tone="$t->type === 'credit' ? 'success' : 'danger'" :label="$t->type === 'credit' ? __('a3.deposit') : __('a3.withdraw')" /></td>
            <td class="col-num">{{ number_format($t->amount, 2) }}</td>
            <td class="col-num">{{ number_format($t->balance_after, 2) }}</td>
            <td>{{ $t->note ?: '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('wallet.transactions.show', $t)" view-can="wallet.view"
                    :edit="route('wallet.transactions.edit', $t)" edit-can="wallet.edit"
                    :delete="route('wallet.transactions.destroy', $t)" delete-can="wallet.delete"
                    :restore="route('wallet.transactions.restore', $t->id)"
                    :force="route('wallet.transactions.force', $t->id)"
                    :trashed="$t->trashed()" :name="($t->type === 'credit' ? __('a3.deposit') : __('a3.withdraw')).' '.number_format($t->amount, 2)" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
