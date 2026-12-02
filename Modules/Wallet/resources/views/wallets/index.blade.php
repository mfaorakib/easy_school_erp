@extends('layouts.admin')
@section('title', __('ui.wallets'))

@section('content')
<x-ui.page-head :title="__('ui.wallets')">
    <x-ui.btn-add :href="route('wallet.wallets.create')" :label="__('a3.open_wallet')" can="wallet.create" />
</x-ui.page-head>

<x-ui.table :paginator="$wallets" search trash>
    <x-slot:filters>
        <x-form.select name="status" :value="$status" :placeholder="__('ui.status')"
                       :options="['active' => __('ui.active'), 'inactive' => __('ui.inactive')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.balance') }}</th>
        <th class="col-num">{{ __('ui.transactions') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($wallets as $w)
        <x-ui.tr :loop="$loop" :row="$w">
            <td>
                <div class="ui-cell-title">{{ $w->user?->name ?? '—' }}</div>
                <div class="ui-cell-sub">{{ $w->user?->email ?? $w->user?->username }}</div>
            </td>
            <td class="col-num"><x-ui.badge tone="info" :label="number_format($w->balance, 2)" /></td>
            <td class="col-num">{{ $w->transactions_count }}</td>
            <td><x-ui.badge :status="$w->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('wallet.wallets.show', $w)" view-can="wallet.view"
                    :edit="route('wallet.wallets.edit', $w)" edit-can="wallet.edit"
                    :delete="route('wallet.wallets.destroy', $w)" delete-can="wallet.delete"
                    :restore="route('wallet.wallets.restore', $w->id)"
                    :force="route('wallet.wallets.force', $w->id)"
                    :trashed="$w->trashed()" :name="$w->user?->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
