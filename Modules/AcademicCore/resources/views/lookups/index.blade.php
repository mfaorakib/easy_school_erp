@extends('layouts.admin')
@section('title', $title)

@section('content')
<x-ui.page-head :title="$title">
    <x-ui.btn-add :href="route($routeBase.'.create')" can="academic.create" />
</x-ui.page-head>

<x-ui.table :paginator="$items" search trash selectable :bulk="route($routeBase.'.bulk')" bulk-can="academic.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($items as $item)
        <x-ui.tr :loop="$loop" :row="$item">
            <td><div class="ui-cell-title">{{ $item->name }}</div></td>
            <td><x-ui.badge :status="$item->is_active ? 'active' : 'inactive'" :label="$item->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route($routeBase.'.show', $item->id)" view-can="academic.view"
                    :edit="route($routeBase.'.edit', $item->id)" edit-can="academic.edit"
                    :delete="route($routeBase.'.destroy', $item->id)" delete-can="academic.delete"
                    :restore="route($routeBase.'.restore', $item->id)"
                    :force="route($routeBase.'.force', $item->id)"
                    :trashed="$item->trashed()" :name="$item->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
