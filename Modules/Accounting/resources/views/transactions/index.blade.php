@extends('layouts.admin')
@php $typeLabel = $type === 'income' ? __('ui.income') : __('ui.expense'); @endphp
@section('title', $typeLabel)

@section('content')
<x-ui.page-head :title="$typeLabel">
    <x-ui.btn-add :href="route('accounting.transactions.create', ['type' => $type])" can="accounting.create" />
</x-ui.page-head>

{{-- Filters on academic_year_id, not on the dates beside it: a session is not a
     calendar slice, so last session's fees collected in January still belong to
     last session. --}}
<x-ui.table :paginator="$transactions" search trash>
    <x-slot:filters>
        <input type="hidden" name="type" value="{{ $type }}">
        <x-form.select name="academic_year_id" :options="$years->mapWithKeys(fn ($y) => [$y->id => $y->title.($y->is_active ? ' — '.__('ui.active') : '')])->all()"
                       :value="$yearId" :placeholder="__('a3.all_sessions')" />
        <x-form.input type="date" name="from" :value="$from" :aria-label="__('ui.from')" />
        <x-form.input type="date" name="to" :value="$to" :aria-label="__('ui.to')" />
    </x-slot:filters>
    <x-slot:toolbar>
        <x-ui.badge tone="info" :label="($type === 'income' ? __('ui.total_income') : __('ui.total_expense')).': '.number_format($total, 2)" />
    </x-slot:toolbar>
    <x-slot:head>
        <th>{{ __('a3.date') }}</th>
        <th>{{ __('ui.head') }}</th>
        <th>{{ __('a3.title') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th>{{ __('ui.payment_method') }}</th>
        <th>{{ __('a3.account') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($transactions as $t)
        @php $auto = $t->isAutoPosted(); @endphp
        <x-ui.tr :loop="$loop" :row="$t">
            <td>{{ $t->transaction_date?->format('d M Y') }}</td>
            <td>{{ $t->head?->name ?: '—' }}</td>
            <td>
                <div class="ui-cell-title">{{ $t->title }}</div>
                @if($auto)
                    @php $sourceLabel = $t->source_module ? ucfirst(str_replace(['_receive', '_sell', '_'], ['', '', ' '], $t->source_module)) : __('a3.adjustment'); @endphp
                    <div class="ui-cell-sub"><x-ui.badge tone="info" :label="__('a3.auto')" :title="__('a3.auto_from', ['source' => $sourceLabel])" /> {{ __('a3.edit_at_source') }}</div>
                @endif
            </td>
            <td class="col-num">{{ number_format($t->amount, 2) }}</td>
            <td>{{ $t->payment_method }}</td>
            <td>{{ $t->bankAccount?->bank_name ?: __('ui.cash') }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('accounting.transactions.show', $t)" view-can="accounting.view"
                    :edit="$auto ? null : route('accounting.transactions.edit', $t)" edit-can="accounting.edit"
                    :delete="$auto ? null : route('accounting.transactions.destroy', $t)" delete-can="accounting.delete"
                    :restore="$auto ? null : route('accounting.transactions.restore', $t->id)"
                    :force="$auto ? null : route('accounting.transactions.force', $t->id)"
                    :trashed="$t->trashed()" :name="$t->title" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
