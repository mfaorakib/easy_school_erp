@extends('layouts.admin')
@section('title', __('ui.bank_accounts'))

@section('content')
<x-ui.page-head :title="$account->label()" :subtitle="__('ui.bank_accounts')" :back="route('accounting.banks.index')">
    @can('accounting.edit')
        <a href="{{ route('accounting.banks.edit', $account) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.bank_name') }}</dt><dd>{{ $account->bank_name }}</dd></div>
    <div><dt>{{ __('a3.account_name') }}</dt><dd>{{ $account->account_name ?: '—' }}</dd></div>
    <div><dt>{{ __('a3.account_no') }}</dt><dd>{{ $account->account_number ?: '—' }}</dd></div>
    <div><dt>{{ __('a3.type') }}</dt><dd>{{ $account->account_type ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.opening_balance') }}</dt><dd>{{ number_format($account->opening_balance, 2) }}</dd></div>
    <div><dt>{{ __('a3.current_balance') }}</dt><dd><x-ui.badge :tone="$balance < 0 ? 'danger' : 'info'" :label="number_format($balance, 2)" /></dd></div>
    <div><dt>{{ __('a3.in') }}</dt><dd>{{ number_format($activity['in'], 2) }}</dd></div>
    <div><dt>{{ __('a3.out') }}</dt><dd>{{ number_format($activity['out'], 2) }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$account->is_active ? 'active' : 'inactive'" /></dd></div>
    <div class="is-wide"><dt>{{ __('a3.note') }}</dt><dd>{{ $account->note ?: '—' }}</dd></div>
</x-ui.detail>

<x-ui.table :title="__('a3.recent_transactions')">
    <x-slot:head>
        <th>{{ __('a3.date') }}</th>
        <th>{{ __('ui.head') }}</th>
        <th>{{ __('a3.title') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
    </x-slot:head>
    @foreach($recent as $t)
        <x-ui.tr :loop="$loop" :row="$t">
            <td>{{ $t->transaction_date?->format('d M Y') }}</td>
            <td>{{ $t->head?->name ?: '—' }}</td>
            <td><a href="{{ route('accounting.transactions.show', $t) }}">{{ $t->title }}</a></td>
            <td class="col-num">{{ $t->type === 'income' ? '+' : '−' }}{{ number_format($t->amount, 2) }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
