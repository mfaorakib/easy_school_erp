@extends('layouts.admin')
@section('title', __('ui.wallet_report'))

@section('content')
<x-ui.page-head :title="__('ui.wallet_report')" :subtitle="$from.' → '.$to">
    @include('reports::partials.export', ['route' => 'reports.wallet.export', 'params' => ['from' => $from, 'to' => $to]])
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.credit') => number_format($data['total_credit'], 2),
    __('ui.debit') => number_format($data['total_debit'], 2),
]" />

<x-ui.table :paginator="$transactions">
    <x-slot:filters>
        <x-form.input type="date" name="from" :value="$from" :aria-label="__('ui.from_date')" />
        <x-form.input type="date" name="to" :value="$to" :aria-label="__('ui.to_date')" />
        <x-form.select name="type" :value="request('type')" :placeholder="__('a4.type').': '.__('ui.all')"
                       :options="['credit' => __('ui.credit'), 'debit' => __('ui.debit')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('a4.user') }}</th>
        <th>{{ __('a4.type') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th class="col-num">{{ __('a4.balance_after') }}</th>
        <th>{{ __('a4.note') }}</th>
    </x-slot:head>
    @foreach($transactions as $t)
        <x-ui.tr :loop="$loop">
            <td>{{ $t->transacted_on?->format('d M Y') }}</td>
            <td><div class="ui-cell-title">{{ optional(optional($t->wallet)->user)->name ?? '—' }}</div></td>
            <td><x-ui.badge :tone="$t->type === 'credit' ? 'success' : 'danger'" :label="$t->type === 'credit' ? __('ui.credit') : __('ui.debit')" /></td>
            <td class="col-num">{{ number_format($t->amount, 2) }}</td>
            <td class="col-num">{{ number_format($t->balance_after, 2) }}</td>
            <td>{{ $t->note ?: '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
