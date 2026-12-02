@extends('layouts.admin')
@section('title', __('ui.transfers'))

@section('content')
<x-ui.page-head :title="__('ui.transfers')">
    <x-ui.btn-add :href="route('accounting.transfers.create')" can="accounting.create" />
</x-ui.page-head>

<x-ui.table :paginator="$transfers" search trash>
    <x-slot:filters>
        <x-form.select name="academic_year_id" :options="$years->mapWithKeys(fn ($y) => [$y->id => $y->title.($y->is_active ? ' — '.__('ui.active') : '')])->all()"
                       :value="$yearId" :placeholder="__('a3.all_sessions')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a3.date') }}</th>
        <th>{{ __('ui.from_account') }}</th>
        <th>{{ __('ui.to_account') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th>{{ __('ui.purpose') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($transfers as $t)
        <x-ui.tr :loop="$loop" :row="$t">
            <td>{{ $t->transfer_date?->format('d M Y') }}</td>
            <td>{{ $t->fromAccount?->bank_name ?: '—' }}</td>
            <td>{{ $t->toAccount?->bank_name ?: '—' }}</td>
            <td class="col-num">{{ number_format($t->amount, 2) }}</td>
            <td>{{ $t->purpose ?: '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('accounting.transfers.show', $t)" view-can="accounting.view"
                    :edit="route('accounting.transfers.edit', $t)" edit-can="accounting.edit"
                    :delete="route('accounting.transfers.destroy', $t)" delete-can="accounting.delete"
                    :restore="route('accounting.transfers.restore', $t->id)"
                    :force="route('accounting.transfers.force', $t->id)"
                    :trashed="$t->trashed()" :name="__('a3.transfer_name', ['id' => $t->id, 'amount' => number_format((float) $t->amount, 2)])" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
