@extends('layouts.admin')
@section('title', __('ui.item_stores'))

@section('content')
<x-ui.page-head :title="__('ui.item_stores')">
    <x-ui.btn-add :href="route('inventory.stores.create')" can="inventory.create" />
</x-ui.page-head>

<x-ui.table :paginator="$stores" search trash selectable
            :bulk="route('inventory.stores.bulk')" bulk-can="inventory.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a7.code') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($stores as $s)
        <x-ui.tr :loop="$loop" :row="$s">
            <td><div class="ui-cell-title">{{ $s->name }}</div></td>
            <td>{{ $s->code ?: '—' }}</td>
            <td><x-ui.badge :status="$s->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('inventory.stores.show', $s)" view-can="inventory.view"
                    :edit="route('inventory.stores.edit', $s)" edit-can="inventory.edit"
                    :delete="route('inventory.stores.destroy', $s)" delete-can="inventory.delete"
                    :restore="route('inventory.stores.restore', $s->id)"
                    :force="route('inventory.stores.force', $s->id)"
                    :trashed="$s->trashed()" :name="$s->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
