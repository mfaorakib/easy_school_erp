@extends('layouts.admin')
@section('title', __('ui.items'))

@section('content')
<x-ui.page-head :title="__('ui.items')">
    <x-ui.btn-add :href="route('inventory.items.create')" can="inventory.create" />
</x-ui.page-head>

<x-ui.table :paginator="$items" search trash selectable
            :bulk="route('inventory.items.bulk')" bulk-can="inventory.delete">
    <x-slot:filters>
        <x-form.select name="category_id" :options="$categories" :value="request('category_id')" :placeholder="__('a7.all_categories')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.category') }}</th>
        <th>{{ __('ui.unit') }}</th>
        <th class="col-num">{{ __('a7.stock') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($items as $item)
        <x-ui.tr :loop="$loop" :row="$item">
            <td><div class="ui-cell-title">{{ $item->name }}</div></td>
            <td>{{ $item->category?->name ?? '—' }}</td>
            <td>{{ $item->unit ?: '—' }}</td>
            <td class="col-num"><x-ui.badge :tone="$item->stock > 0 ? 'success' : 'danger'">{{ $item->stock }}</x-ui.badge></td>
            <td><x-ui.badge :status="$item->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('inventory.items.show', $item)" view-can="inventory.view"
                    :edit="route('inventory.items.edit', $item)" edit-can="inventory.edit"
                    :delete="route('inventory.items.destroy', $item)" delete-can="inventory.delete"
                    :restore="route('inventory.items.restore', $item->id)"
                    :force="route('inventory.items.force', $item->id)"
                    :trashed="$item->trashed()" :name="$item->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
