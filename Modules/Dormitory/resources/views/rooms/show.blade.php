@extends('layouts.admin')
@section('title', __('ui.rooms'))

@section('content')
<x-ui.page-head :title="__('a8.room_label', ['no' => $room->room_no])" :subtitle="$room->dormitory?->name" :back="route('dormitory.rooms.index')">
    @can('dormitory.edit')
        <a href="{{ route('dormitory.rooms.edit', $room) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.room_no') => $room->room_no,
    __('ui.dormitory') => $room->dormitory ? $room->dormitory->name.' ('.__('a8.type_'.$room->dormitory->type).')' : null,
    __('ui.type') => $room->type?->name,
    __('ui.capacity') => $room->capacity,
    __('a8.occupied') => $room->allocations_count.' / '.$room->capacity,
    __('a8.cost') => number_format((float) $room->cost, 2),
    __('ui.status') => $room->is_active ? __('ui.active') : __('ui.inactive'),
]" />

<x-ui.table :paginator="$allocations" :title="__('ui.students')" :empty="__('a8.no_students_in_room')" :per-page="false">
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.class') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($allocations as $a)
        @php($rec = $a->student?->liveRecord?->first())
        <x-ui.tr :loop="$loop" :row="$a">
            <td><div class="ui-cell-title">{{ $a->student?->full_name }}</div><div class="ui-cell-sub">{{ $a->student?->admission_no }}</div></td>
            <td>{{ trim(($rec?->schoolClass?->name ?? '').' '.($rec?->section?->name ?? '')) ?: '—' }}</td>
            <td class="ui-actions-cell"><x-ui.row-actions :view="route('dormitory.students.show', $a)" view-can="dormitory.view" :name="$a->student?->full_name" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
