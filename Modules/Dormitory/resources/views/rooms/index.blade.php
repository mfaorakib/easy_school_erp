@extends('layouts.admin')
@section('title', __('ui.rooms'))

@section('content')
<x-ui.page-head :title="__('ui.rooms')">
    <x-ui.btn-add :href="route('dormitory.rooms.create')" can="dormitory.create" />
</x-ui.page-head>

<x-ui.table :paginator="$rooms" search trash selectable
            :bulk="route('dormitory.rooms.bulk')" bulk-can="dormitory.delete">
    <x-slot:filters>
        <x-form.select name="dormitory_id" :options="$dormitories" :value="request('dormitory_id')" :placeholder="__('a8.all_dormitories')" />
        <x-form.select name="room_type_id" :options="$roomTypes" :value="request('room_type_id')" :placeholder="__('a8.all_types')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.room_no') }}</th>
        <th>{{ __('ui.dormitory') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th class="col-num">{{ __('ui.capacity') }}</th>
        <th>{{ __('a8.occupied') }}</th>
        <th class="col-num">{{ __('a8.cost') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($rooms as $room)
        <x-ui.tr :loop="$loop" :row="$room">
            <td><div class="ui-cell-title">{{ $room->room_no }}</div></td>
            <td>
                <div class="ui-cell-title">{{ $room->dormitory?->name ?: '—' }}</div>
                @if($room->dormitory)<div class="ui-cell-sub">{{ __('a8.type_'.$room->dormitory->type) }}</div>@endif
            </td>
            <td>{{ $room->type?->name ?: '—' }}</td>
            <td class="col-num">{{ $room->capacity }}</td>
            <td><x-ui.badge :tone="$room->allocations_count >= $room->capacity ? 'danger' : 'success'" :label="$room->allocations_count.' / '.$room->capacity" /></td>
            <td class="col-num">{{ number_format((float) $room->cost, 2) }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('dormitory.rooms.show', $room)" view-can="dormitory.view"
                    :edit="route('dormitory.rooms.edit', $room)" edit-can="dormitory.edit"
                    :delete="route('dormitory.rooms.destroy', $room)" delete-can="dormitory.delete"
                    :restore="route('dormitory.rooms.restore', $room->id)"
                    :force="route('dormitory.rooms.force', $room->id)"
                    :trashed="$room->trashed()" :name="__('a8.room_label', ['no' => $room->room_no])" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
