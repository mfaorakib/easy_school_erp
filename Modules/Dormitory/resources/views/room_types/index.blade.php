@extends('layouts.admin')
@section('title', __('ui.room_types'))

@section('content')
<x-ui.page-head :title="__('ui.room_types')">
    <x-ui.btn-add :href="route('dormitory.room-types.create')" can="dormitory.create" />
</x-ui.page-head>

<x-ui.table :paginator="$roomTypes" search trash selectable
            :bulk="route('dormitory.room-types.bulk')" bulk-can="dormitory.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.rooms') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($roomTypes as $rt)
        <x-ui.tr :loop="$loop" :row="$rt">
            <td><div class="ui-cell-title">{{ $rt->name }}</div></td>
            <td class="col-num">{{ $rt->rooms_count }}</td>
            <td><x-ui.badge :status="$rt->is_active ? 'active' : 'inactive'" :label="$rt->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('dormitory.room-types.show', $rt)" view-can="dormitory.view"
                    :edit="route('dormitory.room-types.edit', $rt)" edit-can="dormitory.edit"
                    :delete="route('dormitory.room-types.destroy', $rt)" delete-can="dormitory.delete"
                    :restore="route('dormitory.room-types.restore', $rt->id)"
                    :force="route('dormitory.room-types.force', $rt->id)"
                    :trashed="$rt->trashed()" :name="$rt->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
