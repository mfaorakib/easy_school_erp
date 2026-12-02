@extends('layouts.admin')
@section('title', __('ui.fixed_assets'))

@section('content')
<x-ui.page-head :title="__('ui.fixed_assets')">
    <x-ui.btn-add :href="route('assets.create')" :label="__('ui.register_asset')" can="assets.create" />
</x-ui.page-head>

<x-ui.table :paginator="$assets" search trash selectable
            :bulk="route('assets.bulk')" bulk-can="assets.delete" :empty="__('ui.no_assets')">
    <x-slot:filters>
        <x-form.select name="category_id" :options="$categories" :value="request('category_id')" :placeholder="__('ui.category').': '.__('ui.all')" />
        <x-form.select name="status" :options="$statuses" :value="request('status')" :placeholder="__('ui.status').': '.__('ui.all')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.asset_code') }}</th>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.category') }}</th>
        <th>{{ __('ui.location') }}</th>
        <th class="col-num">{{ __('ui.purchase_cost') }}</th>
        <th class="col-num">{{ __('ui.book_value') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($assets as $a)
        <x-ui.tr :loop="$loop" :row="$a">
            <td><code>{{ $a->asset_code }}</code></td>
            <td>
                <div class="ui-cell-title">{{ $a->name }}</div>
                @if($a->supplier)<div class="ui-cell-sub">{{ $a->supplier }}</div>@endif
            </td>
            <td>{{ $a->category?->name ?? '—' }}</td>
            <td>{{ $a->location?->name ?? '—' }}</td>
            <td class="col-num">{{ number_format((float) $a->purchase_cost, 2) }}</td>
            <td class="col-num">{{ number_format($a->currentBookValue(), 2) }}</td>
            <td><x-ui.badge :tone="$a->status === 'in_use' ? 'success' : ($a->status === 'under_repair' ? 'warning' : 'danger')" :label="$statuses[$a->status] ?? $a->status" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('assets.show', $a)" view-can="assets.view"
                    :edit="route('assets.edit', $a)" edit-can="assets.edit"
                    :delete="route('assets.destroy', $a)" delete-can="assets.delete"
                    :restore="route('assets.restore', $a->id)"
                    :force="route('assets.force', $a->id)"
                    :trashed="$a->trashed()" :name="$a->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
