@extends('layouts.admin')
@section('title', __('ui.dormitories'))

@section('content')
<x-ui.page-head :title="$dormitory->name" :subtitle="__('ui.dormitories')" :back="route('dormitory.dormitories.index')">
    @can('dormitory.edit')
        <a href="{{ route('dormitory.dormitories.edit', $dormitory) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $dormitory->name,
    __('ui.type') => __('a8.type_'.$dormitory->type),
    __('ui.address') => $dormitory->address,
    __('ui.rooms') => $dormitory->rooms_count,
    __('ui.status') => $dormitory->is_active ? __('ui.active') : __('ui.inactive'),
    __('a8.note') => $dormitory->note,
]" />

<x-ui.table :paginator="$rooms" :title="__('ui.rooms')" :empty="__('a8.no_rooms_in_dormitory')" :per-page="false">
    <x-slot:head>
        <th>{{ __('ui.room_no') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th class="col-num">{{ __('ui.capacity') }}</th>
        <th>{{ __('a8.occupied') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($rooms as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td><div class="ui-cell-title">{{ $r->room_no }}</div></td>
            <td>{{ $r->type?->name ?: '—' }}</td>
            <td class="col-num">{{ $r->capacity }}</td>
            <td><x-ui.badge :tone="$r->allocations_count >= $r->capacity ? 'danger' : 'success'" :label="$r->allocations_count.' / '.$r->capacity" /></td>
            <td class="ui-actions-cell"><x-ui.row-actions :view="route('dormitory.rooms.show', $r)" view-can="dormitory.view" :name="$r->room_no" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
