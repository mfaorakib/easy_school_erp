@extends('layouts.admin')
@section('title', __('a3.wallet_transactions'))

@section('content')
<x-ui.page-head :title="__('a3.wallet_transactions')" />

@can('wallet.manage')
    <div class="card" style="margin-bottom:1rem">
        <h2 style="margin:0">{{ __('ui.deposit_withdraw') }}</h2>
        <x-form :card="false" :action="route('wallet.transactions.store')" :submit="__('a3.post')">
            <x-form.select name="wallet_id" :label="__('ui.wallet')" :options="$wallets" required col="6" />
            <x-form.radio name="type" :label="__('a3.type')" required col="6" :value="'credit'"
                          :options="['credit' => __('a3.deposit'), 'debit' => __('a3.withdraw')]" />
            <x-form.input name="amount" :label="__('ui.amount')" type="number" step="0.01" min="0.01" max="9999999.99" required col="3" />
            <x-form.input name="transacted_on" :label="__('a3.date')" type="date" required col="3"
                          min="2000-01-01" :max="now()->toDateString()" :value="now()->toDateString()" />
            <x-form.input name="note" :label="__('a3.note')" maxlength="255" col="6" />
        </x-form>
    </div>
@endcan

<x-ui.table :paginator="$transactions" search trash :title="__('a3.wallet_transactions')">
    <x-slot:filters>
        <x-form.select name="wallet" :options="$walletFilter" :value="request('wallet')" :placeholder="__('ui.wallet')" />
        <x-form.select name="kind" :value="request('kind')" :placeholder="__('a3.type')"
                       :options="['credit' => __('a3.deposit'), 'debit' => __('a3.withdraw')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a3.date') }}</th>
        <th>{{ __('ui.wallet') }}</th>
        <th>{{ __('a3.type') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th class="col-num">{{ __('a3.balance_after') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($transactions as $t)
        <x-ui.tr :loop="$loop" :row="$t">
            <td>{{ $t->transacted_on?->format('d M Y') }}</td>
            <td>
                <div class="ui-cell-title">{{ $t->wallet?->user?->name ?? '—' }}</div>
                @if($t->note)<div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($t->note, 50) }}</div>@endif
            </td>
            <td><x-ui.badge :tone="$t->type === 'credit' ? 'success' : 'danger'" :label="$t->type === 'credit' ? __('a3.deposit') : __('a3.withdraw')" /></td>
            <td class="col-num">{{ number_format($t->amount, 2) }}</td>
            <td class="col-num"><strong>{{ number_format($t->balance_after, 2) }}</strong></td>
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
