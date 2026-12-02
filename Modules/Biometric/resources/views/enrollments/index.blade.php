@extends('layouts.admin')
@section('title', __('ui.biometric_enrollments'))

@section('content')
<x-ui.page-head :title="__('ui.biometric_enrollments')">
    <a href="{{ route('biometric.devices.index') }}" class="btn btn-ghost">{{ __('ui.biometric_devices') }}</a>
    <x-ui.btn-add :href="route('biometric.enrollments.create')" :label="__('ui.add_mapping')" can="biometric.create" />
</x-ui.page-head>

<x-ui.table :paginator="$unmapped" :title="__('ui.unmapped_punches')" :empty="__('ui.no_unmapped_punches')" :per-page="false">
    <x-slot:head>
        <th>{{ __('ui.biometric_devices') }}</th>
        <th>Device User ID</th>
        <th class="col-num">{{ __('ui.punches') }}</th>
        <th>{{ __('ui.last_seen') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($unmapped as $row)
        <x-ui.tr :loop="$loop" :id="$row->device_user_id">
            <td>{{ $row->device->name ?? '—' }}</td>
            <td><code>{{ $row->device_user_id }}</code></td>
            <td class="col-num">{{ $row->punches }}</td>
            <td>{{ \Illuminate\Support\Carbon::parse($row->last_seen)->diffForHumans() }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :name="$row->device_user_id">
                    @can('biometric.create')
                        <a class="ui-act is-extra" href="{{ route('biometric.enrollments.create', ['device_id' => $row->biometric_device_id, 'device_user_id' => $row->device_user_id]) }}" title="{{ __('ui.map') }}"><i class="fa-solid fa-link" aria-hidden="true"></i><span>{{ __('ui.map') }}</span></a>
                    @endcan
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

<x-ui.table :paginator="$enrollments" :title="__('ui.mapped')" :search="__('a8.search_mapping_ph')" trash selectable
            :bulk="route('biometric.enrollments.bulk')" bulk-can="biometric.delete"
            :empty="request()->boolean('trashed') ? null : __('ui.no_mappings')">
    <x-slot:filters>
        <x-form.select name="device_id" :options="$devices" :value="request('device_id')" :placeholder="__('a8.all_devices')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.biometric_devices') }}</th>
        <th>Device User ID</th>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($enrollments as $e)
        <x-ui.tr :loop="$loop" :row="$e">
            <td>{{ $e->device->name ?? '—' }}</td>
            <td><code>{{ $e->device_user_id }}</code></td>
            <td><div class="ui-cell-title">{{ $e->enrollable->full_name ?? '—' }}</div></td>
            <td><x-ui.badge tone="info" :label="str_contains((string) $e->enrollable_type, 'Staff') ? __('ui.staff') : __('ui.student')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('biometric.enrollments.show', $e)" view-can="biometric.view"
                    :edit="route('biometric.enrollments.edit', $e)" edit-can="biometric.edit"
                    :delete="route('biometric.enrollments.destroy', $e)" delete-can="biometric.delete"
                    :restore="route('biometric.enrollments.restore', $e->id)"
                    :force="route('biometric.enrollments.force', $e->id)"
                    :trashed="$e->trashed()" :name="($e->enrollable->full_name ?? '').' · '.$e->device_user_id" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
