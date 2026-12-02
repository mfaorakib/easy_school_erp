@extends('layouts.admin')
@section('title', __('ui.asset_categories'))

@section('content')
<x-ui.page-head :title="__('ui.asset_categories')">
    <x-ui.btn-add :href="route('assets.categories.create')" can="assets.masters.create" />
</x-ui.page-head>

<x-ui.table :paginator="$categories" search trash selectable
            :bulk="route('assets.categories.bulk')" bulk-can="assets.masters.delete" :empty="__('ui.no_categories')">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.fixed_assets') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($categories as $c)
        <x-ui.tr :loop="$loop" :row="$c">
            <td><div class="ui-cell-title">{{ $c->name }}</div></td>
            <td class="col-num">{{ $c->assets_count }}</td>
            <td><x-ui.badge :status="$c->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('assets.categories.show', $c)" view-can="assets.masters.view"
                    :edit="route('assets.categories.edit', $c)" edit-can="assets.masters.edit"
                    :delete="route('assets.categories.destroy', $c)" delete-can="assets.masters.delete"
                    :restore="route('assets.categories.restore', $c->id)"
                    :force="route('assets.categories.force', $c->id)"
                    :trashed="$c->trashed()" :name="$c->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
