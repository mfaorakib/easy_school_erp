@extends('layouts.admin')
@section('title', __('ui.account_heads'))

@section('content')
<x-ui.page-head :title="$head->name" :subtitle="__('ui.account_heads')" :back="route('accounting.heads.index')">
    @can('accounting.edit')
        <a href="{{ route('accounting.heads.edit', $head) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $head->name }}</dd></div>
    <div><dt>{{ __('a3.type') }}</dt><dd><x-ui.badge :tone="$head->type === 'income' ? 'success' : 'warning'" :label="$head->type === 'income' ? __('ui.income') : __('ui.expense')" /></dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$head->is_active ? 'active' : 'inactive'" /></dd></div>
    <div><dt>{{ __('a3.transactions') }}</dt><dd>{{ $head->transactions_count }}</dd></div>
    <div class="is-wide"><dt>{{ __('ui.description') }}</dt><dd>{{ $head->description ?: '—' }}</dd></div>
</x-ui.detail>

<x-ui.table :title="__('a3.recent_transactions')" :serial="true">
    <x-slot:head>
        <th>{{ __('a3.date') }}</th>
        <th>{{ __('a3.title') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th>{{ __('a3.account') }}</th>
    </x-slot:head>
    @foreach($recent as $t)
        <x-ui.tr :loop="$loop" :row="$t">
            <td>{{ $t->transaction_date?->format('d M Y') }}</td>
            <td><a href="{{ route('accounting.transactions.show', $t) }}">{{ $t->title }}</a></td>
            <td class="col-num">{{ number_format($t->amount, 2) }}</td>
            <td>{{ $t->bankAccount?->bank_name ?: __('ui.cash') }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
