@extends('layouts.admin')
@section('title', __('ui.item_categories'))

@section('content')
<x-ui.page-head :title="__('ui.item_categories')">
    <x-ui.btn-add :href="route('inventory.categories.create')" can="inventory.create" />
</x-ui.page-head>

<x-ui.table :paginator="$categories" search trash selectable
            :bulk="route('inventory.categories.bulk')" bulk-can="inventory.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.items') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($categories as $c)
        <x-ui.tr :loop="$loop" :row="$c">
            <td><div class="ui-cell-title">{{ $c->name }}</div></td>
            <td class="col-num">{{ $c->items_count }}</td>
            <td><x-ui.badge :status="$c->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('inventory.categories.show', $c)" view-can="inventory.view"
                    :edit="route('inventory.categories.edit', $c)" edit-can="inventory.edit"
                    :delete="route('inventory.categories.destroy', $c)" delete-can="inventory.delete"
                    :restore="route('inventory.categories.restore', $c->id)"
                    :force="route('inventory.categories.force', $c->id)"
                    :trashed="$c->trashed()" :name="$c->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
