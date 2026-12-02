@extends('layouts.admin')
@section('title', __('a7.receive_stock'))

@section('content')
<x-ui.page-head :title="__('a7.receive_stock')" :subtitle="__('a7.receive_sub')">
    <x-ui.btn-add :href="route('inventory.receive.create')" :label="__('a7.receive_stock')" can="inventory.create" />
</x-ui.page-head>

<x-ui.table :paginator="$receives" search trash>
    <x-slot:filters>
        <x-form.select name="item_id" :options="$itemOptions" :value="request('item_id')" :placeholder="__('a7.all_items')" />
        <x-form.input type="date" name="from" :value="request('from')" :title="__('ui.from_date')" />
        <x-form.input type="date" name="to" :value="request('to')" :title="__('ui.to_date')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a7.voucher_item') }}</th>
        <th>{{ __('a7.store') }}</th>
        <th>{{ __('ui.supplier') }}</th>
        <th class="col-num">{{ __('ui.quantity') }}</th>
        <th class="col-num">{{ __('a7.unit_price') }}</th>
        <th class="col-num">{{ __('ui.total') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($receives as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td>
                <div class="ui-cell-title">{{ $r->item?->name ?? '—' }}</div>
                @if($r->voucher_no)<div class="ui-cell-sub">{{ $r->voucher_no }}</div>@endif
            </td>
            <td>{{ $r->store?->name ?? '—' }}</td>
            <td>{{ $r->supplier?->name ?? '—' }}</td>
            <td class="col-num">
                {{ $r->quantity }}
                @if($r->returned_quantity > 0)<div class="ui-cell-sub">{{ __('a7.n_returned', ['n' => $r->returned_quantity]) }}</div>@endif
            </td>
            <td class="col-num">{{ number_format((float) $r->unit_price, 2) }}</td>
            <td class="col-num">{{ number_format((float) $r->quantity * (float) $r->unit_price, 2) }}</td>
            <td>{{ $r->received_on?->format('d M Y') }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('inventory.receive.show', $r)" view-can="inventory.view"
                    :edit="route('inventory.receive.edit', $r)" edit-can="inventory.edit"
                    :delete="route('inventory.receive.destroy', $r)" delete-can="inventory.delete"
                    :restore="route('inventory.receive.restore', $r->id)"
                    :force="route('inventory.receive.force', $r->id)"
                    :trashed="$r->trashed()" :name="$r->voucher_no ?: $r->item?->name">
                    @unless($r->trashed())
                        <a href="{{ route('inventory.receive.voucher', $r) }}" target="_blank" rel="noopener" class="ui-act is-extra" title="{{ __('a7.voucher') }}" aria-label="{{ __('a7.voucher') }}"><i class="fa-solid fa-print" aria-hidden="true"></i><span>{{ __('a7.voucher') }}</span></a>
                    @endunless
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
