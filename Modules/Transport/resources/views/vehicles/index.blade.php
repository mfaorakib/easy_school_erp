@extends('layouts.admin')
@section('title', __('ui.vehicles'))

@section('content')
<x-ui.page-head :title="__('ui.vehicles')">
    <x-ui.btn-add :href="route('transport.vehicles.create')" can="transport.create" />
</x-ui.page-head>

<x-ui.table :paginator="$vehicles" search trash selectable
            :bulk="route('transport.vehicles.bulk')" bulk-can="transport.delete">
    <x-slot:filters>
        <x-form.select name="status" :value="request('status')" :placeholder="__('a8.all_statuses')"
                       :options="['active' => __('ui.active'), 'inactive' => __('ui.inactive')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a8.vehicle_no') }}</th>
        <th>{{ __('a8.model') }}</th>
        <th>{{ __('ui.driver') }}</th>
        <th class="col-num">{{ __('ui.capacity') }}</th>
        <th class="col-num">{{ __('a8.seats_taken') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($vehicles as $v)
        <x-ui.tr :loop="$loop" :row="$v">
            <td><div class="ui-cell-title">{{ $v->vehicle_no }}</div></td>
            <td>{{ $v->model ?: '—' }}</td>
            <td>
                <div class="ui-cell-title">{{ $v->driver_name ?: '—' }}</div>
                @if($v->driver_phone)<div class="ui-cell-sub">{{ $v->driver_phone }}</div>@endif
            </td>
            <td class="col-num">{{ $v->capacity ?? '—' }}</td>
            <td class="col-num">{{ $v->student_transports_count }}</td>
            <td><x-ui.badge :status="$v->is_active ? 'active' : 'inactive'" :label="$v->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('transport.vehicles.show', $v)" view-can="transport.view"
                    :edit="route('transport.vehicles.edit', $v)" edit-can="transport.edit"
                    :delete="route('transport.vehicles.destroy', $v)" delete-can="transport.delete"
                    :restore="route('transport.vehicles.restore', $v->id)"
                    :force="route('transport.vehicles.force', $v->id)"
                    :trashed="$v->trashed()" :name="$v->vehicle_no" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
