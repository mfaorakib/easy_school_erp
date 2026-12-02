@extends('layouts.admin')
@section('title', __('ui.vehicles'))

@section('content')
<x-ui.page-head :title="$vehicle->vehicle_no" :subtitle="__('ui.vehicles')" :back="route('transport.vehicles.index')">
    @can('transport.edit')
        <a href="{{ route('transport.vehicles.edit', $vehicle) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('a8.vehicle_no') => $vehicle->vehicle_no,
    __('a8.model') => $vehicle->model,
    __('a8.driver_name') => $vehicle->driver_name,
    __('a8.driver_phone') => $vehicle->driver_phone,
    __('a8.driver_license') => $vehicle->driver_license,
    __('ui.capacity') => $vehicle->capacity,
    __('a8.seats_taken') => $vehicle->student_transports_count,
    __('ui.status') => $vehicle->is_active ? __('ui.active') : __('ui.inactive'),
]" />

<x-ui.table :paginator="$routes" :title="__('ui.transport_routes')" :empty="__('a8.vehicle_serves_no_route')" :per-page="false">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a8.route_path') }}</th>
        <th class="col-num">{{ __('ui.fare') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($routes as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td><div class="ui-cell-title">{{ $r->name }}</div></td>
            <td>{{ $r->start_point ?: '—' }} → {{ $r->end_point ?: '—' }}</td>
            <td class="col-num">{{ number_format($r->fare, 2) }}</td>
            <td class="ui-actions-cell"><x-ui.row-actions :view="route('transport.routes.show', $r)" view-can="transport.view" :name="$r->name" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

<x-ui.table :paginator="$students" :title="__('ui.students')" :empty="__('a8.no_students_on_vehicle')" :per-page="false">
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.class') }}</th>
        <th>{{ __('a8.route') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($students as $a)
        @php($rec = $a->student?->liveRecord?->first())
        <x-ui.tr :loop="$loop" :row="$a">
            <td><div class="ui-cell-title">{{ $a->student?->full_name }}</div><div class="ui-cell-sub">{{ $a->student?->admission_no }}</div></td>
            <td>{{ trim(($rec?->schoolClass?->name ?? '').' '.($rec?->section?->name ?? '')) ?: '—' }}</td>
            <td>{{ $a->route?->name ?: '—' }}</td>
            <td class="ui-actions-cell"><x-ui.row-actions :view="route('transport.students.show', $a)" view-can="transport.view" :name="$a->student?->full_name" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
