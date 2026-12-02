@extends('layouts.admin')
@section('title', __('ui.student_transport'))

@section('content')
<x-ui.page-head :title="__('ui.student_transport')">
    <x-ui.btn-add :href="route('transport.students.create')" can="transport.edit" />
</x-ui.page-head>

<x-ui.table :paginator="$assignments" search trash selectable
            :bulk="route('transport.students.bulk')" bulk-can="transport.delete"
            :empty="request()->boolean('trashed') ? null : __('a8.no_students_on_transport')">
    <x-slot:filters>
        <x-form.select name="route_id" :options="$routes" :value="request('route_id')" :placeholder="__('a8.all_routes')" />
        <x-form.select name="vehicle_id" :options="$vehicles" :value="request('vehicle_id')" :placeholder="__('a8.all_vehicles')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.class') }}</th>
        <th>{{ __('a8.route') }}</th>
        <th>{{ __('a8.vehicle') }}</th>
        <th class="col-num">{{ __('ui.fare') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($assignments as $a)
        @php($rec = $a->student?->liveRecord?->first())
        <x-ui.tr :loop="$loop" :row="$a">
            <td>
                <div class="ui-cell-main">
                    <span class="ui-avatar">{{ mb_substr((string) $a->student?->full_name, 0, 1) }}</span>
                    <div><div class="ui-cell-title">{{ $a->student?->full_name }}</div><div class="ui-cell-sub">{{ $a->student?->admission_no }}</div></div>
                </div>
            </td>
            <td>{{ trim(($rec?->schoolClass?->name ?? '').' '.($rec?->section?->name ?? '')) ?: '—' }}</td>
            <td>{{ $a->route?->name ?: '—' }}</td>
            <td>@if($a->vehicle)<x-ui.badge tone="info">{{ $a->vehicle->vehicle_no }}</x-ui.badge>@else<span class="ui-cell-sub">{{ __('a8.none') }}</span>@endif</td>
            <td class="col-num">{{ $a->route ? number_format($a->route->fare, 2) : '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('transport.students.show', $a)" view-can="transport.view"
                    :edit="route('transport.students.edit', $a)" edit-can="transport.edit"
                    :delete="route('transport.students.destroy', $a)" delete-can="transport.delete"
                    :restore="route('transport.students.restore', $a->id)"
                    :force="route('transport.students.force', $a->id)"
                    :trashed="$a->trashed()" :name="$a->student?->full_name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
