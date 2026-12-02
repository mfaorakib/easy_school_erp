@extends('layouts.admin')
@section('title', __('ui.transport_routes'))

@section('content')
<x-ui.page-head :title="$route->name" :subtitle="__('ui.transport_routes')" :back="route('transport.routes.index')">
    @can('transport.edit')
        <a href="{{ route('transport.routes.edit', $route) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
        <a href="{{ route('transport.assign-vehicles.edit', $route) }}" class="btn btn-ghost"><i class="fa-solid fa-bus" aria-hidden="true"></i>{{ __('ui.assign_vehicles') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $route->name,
    __('a8.route_path') => ($route->start_point ?: '—').' → '.($route->end_point ?: '—'),
    __('ui.fare') => number_format($route->fare, 2),
    __('ui.vehicles') => $route->vehicles_count,
    __('ui.students') => $route->student_transports_count,
    __('ui.status') => $route->is_active ? __('ui.active') : __('ui.inactive'),
    __('a8.note') => $route->note,
]" />

<x-ui.table :paginator="$vehicles" :title="__('ui.vehicles')" :empty="__('a8.no_vehicles_on_route')" :per-page="false">
    <x-slot:head>
        <th>{{ __('a8.vehicle_no') }}</th>
        <th>{{ __('ui.driver') }}</th>
        <th class="col-num">{{ __('ui.capacity') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($vehicles as $v)
        <x-ui.tr :loop="$loop" :row="$v">
            <td><div class="ui-cell-title">{{ $v->vehicle_no }}</div><div class="ui-cell-sub">{{ $v->model }}</div></td>
            <td>{{ $v->driver_name ?: '—' }}</td>
            <td class="col-num">{{ $v->capacity ?? '—' }}</td>
            <td class="ui-actions-cell"><x-ui.row-actions :view="route('transport.vehicles.show', $v)" view-can="transport.view" :name="$v->vehicle_no" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

<x-ui.table :paginator="$students" :title="__('ui.students')" :empty="__('a8.no_students_on_route')" :per-page="false">
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.class') }}</th>
        <th>{{ __('a8.vehicle') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($students as $a)
        @php($rec = $a->student?->liveRecord?->first())
        <x-ui.tr :loop="$loop" :row="$a">
            <td><div class="ui-cell-title">{{ $a->student?->full_name }}</div><div class="ui-cell-sub">{{ $a->student?->admission_no }}</div></td>
            <td>{{ trim(($rec?->schoolClass?->name ?? '').' '.($rec?->section?->name ?? '')) ?: '—' }}</td>
            <td>{{ $a->vehicle?->vehicle_no ?: '—' }}</td>
            <td class="ui-actions-cell"><x-ui.row-actions :view="route('transport.students.show', $a)" view-can="transport.view" :name="$a->student?->full_name" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
