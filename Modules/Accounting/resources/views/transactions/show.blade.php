@extends('layouts.admin')
@php $typeLabel = $transaction->type === 'income' ? __('ui.income') : __('ui.expense'); @endphp
@section('title', $typeLabel)

@section('content')
<x-ui.page-head :title="$transaction->title" :subtitle="$typeLabel" :back="route('accounting.transactions.index', ['type' => $transaction->type])">
    @if(! $transaction->isAutoPosted())
        @can('accounting.edit')
            <a href="{{ route('accounting.transactions.edit', $transaction) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
        @endcan
    @endif
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('a3.date') }}</dt><dd>{{ $transaction->transaction_date?->format('d M Y') }}</dd></div>
    <div><dt>{{ __('ui.head') }}</dt><dd>{{ $transaction->head?->name ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.amount') }}</dt><dd>{{ number_format($transaction->amount, 2) }}</dd></div>
    <div><dt>{{ __('ui.payment_method') }}</dt><dd>{{ $transaction->payment_method }}</dd></div>
    <div><dt>{{ __('a3.account') }}</dt><dd>{{ $transaction->bankAccount?->label() ?: __('ui.cash') }}</dd></div>
    <div><dt>{{ __('ui.reference') }}</dt><dd>{{ $transaction->reference ?: '—' }}</dd></div>
    <div><dt>{{ __('a3.recorded_by') }}</dt><dd>{{ $transaction->creator?->name ?: '—' }}</dd></div>
    @if($transaction->isAutoPosted())
        <div><dt>{{ __('a3.source') }}</dt><dd><x-ui.badge tone="info" :label="$transaction->source_module ? ucfirst(str_replace('_', ' ', $transaction->source_module)) : __('a3.adjustment')" /></dd></div>
    @endif
    @if($transaction->parent)
        <div><dt>{{ __('a3.corrects') }}</dt><dd><a href="{{ route('accounting.transactions.show', $transaction->parent) }}">{{ $transaction->parent->title }}</a></dd></div>
    @endif
    @if($transaction->adjustment_reason)
        <div class="is-wide"><dt>{{ __('ui.reason') }}</dt><dd>{{ $transaction->adjustment_reason }}</dd></div>
    @endif
    <div class="is-wide"><dt>{{ __('a3.note') }}</dt><dd>{{ $transaction->note ?: '—' }}</dd></div>
    @if($transaction->attachment_path)
        <div class="is-wide"><dt>{{ __('a3.attachment') }}</dt><dd><a href="{{ $transaction->attachmentUrl() }}" target="_blank" rel="noopener">{{ $transaction->attachmentName() }}</a></dd></div>
    @endif
</x-ui.detail>

@if($transaction->adjustments->isNotEmpty())
    <x-ui.table :title="__('a3.adjustments')">
        <x-slot:head>
            <th>{{ __('a3.date') }}</th>
            <th>{{ __('a3.title') }}</th>
            <th class="col-num">{{ __('ui.amount') }}</th>
        </x-slot:head>
        @foreach($transaction->adjustments as $adj)
            <x-ui.tr :loop="$loop" :row="$adj">
                <td>{{ $adj->transaction_date?->format('d M Y') }}</td>
                <td><a href="{{ route('accounting.transactions.show', $adj) }}">{{ $adj->title }}</a></td>
                <td class="col-num">{{ number_format($adj->amount, 2) }}</td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
@endif
@endsection
