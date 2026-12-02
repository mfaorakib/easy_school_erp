@extends('layouts.admin')
@section('title', __('ui.asset_locations'))

@section('content')
<x-ui.page-head :title="__('ui.asset_locations')">
    <x-ui.btn-add :href="route('assets.locations.create')" can="assets.masters.create" />
</x-ui.page-head>

<x-ui.table :paginator="$locations" search trash selectable
            :bulk="route('assets.locations.bulk')" bulk-can="assets.masters.delete" :empty="__('ui.no_locations')">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.fixed_assets') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($locations as $l)
        <x-ui.tr :loop="$loop" :row="$l">
            <td><div class="ui-cell-title">{{ $l->name }}</div></td>
            <td class="col-num">{{ $l->assets_count }}</td>
            <td><x-ui.badge :status="$l->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('assets.locations.show', $l)" view-can="assets.masters.view"
                    :edit="route('assets.locations.edit', $l)" edit-can="assets.masters.edit"
                    :delete="route('assets.locations.destroy', $l)" delete-can="assets.masters.delete"
                    :restore="route('assets.locations.restore', $l->id)"
                    :force="route('assets.locations.force', $l->id)"
                    :trashed="$l->trashed()" :name="$l->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
