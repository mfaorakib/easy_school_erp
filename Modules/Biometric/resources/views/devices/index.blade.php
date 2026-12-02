@extends('layouts.admin')
@section('title', __('ui.biometric_devices'))

@section('content')
<x-ui.page-head :title="__('ui.biometric_devices')">
    <a href="{{ route('biometric.enrollments.index') }}" class="btn btn-ghost">{{ __('ui.biometric_enrollments') }}</a>
    <a href="{{ route('biometric.settings.edit') }}" class="btn btn-ghost">{{ __('ui.settings') }}</a>
    <x-ui.btn-add :href="route('biometric.devices.create')" :label="__('ui.add_device')" can="biometric.create" />
</x-ui.page-head>

@if ($errors->has('connection'))
    <div class="es-form-errors" role="alert" style="margin-bottom:1rem"><strong><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> {{ __('ui.connection_failed') }}</strong><ul><li>{{ $errors->first('connection') }}</li></ul></div>
@endif

<x-ui.table :paginator="$devices" search trash selectable
            :bulk="route('biometric.devices.bulk')" bulk-can="biometric.delete"
            :empty="request()->boolean('trashed') ? null : __('a8.no_devices')">
    <x-slot:filters>
        <x-form.select name="status" :value="request('status')" :placeholder="__('a8.all_statuses')"
                       :options="['active' => __('ui.active'), 'inactive' => __('ui.inactive')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>IP : {{ __('ui.port') }}</th>
        <th class="col-num">{{ __('a8.mappings') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th>{{ __('ui.last_sync') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($devices as $d)
        <x-ui.tr :loop="$loop" :row="$d">
            <td><div class="ui-cell-title">{{ $d->name }}</div><div class="ui-cell-sub">{{ $d->location ?: '—' }}</div></td>
            <td><code>{{ $d->ip_address }}:{{ $d->port }}</code></td>
            <td class="col-num">{{ $d->enrollments_count }}</td>
            <td><x-ui.badge :status="$d->is_active ? 'active' : 'inactive'" :label="$d->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td>
                @if($d->last_synced_at)
                    <div class="ui-cell-title">{{ $d->last_synced_at->diffForHumans() }}</div>
                    <div class="ui-cell-sub">[{{ $d->last_sync_status }}] {{ \Illuminate\Support\Str::limit($d->last_sync_message, 60) }}</div>
                @else
                    <span class="ui-cell-sub">{{ __('ui.never_synced') }}</span>
                @endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('biometric.devices.show', $d)" view-can="biometric.view"
                    :edit="route('biometric.devices.edit', $d)" edit-can="biometric.edit"
                    :delete="route('biometric.devices.destroy', $d)" delete-can="biometric.delete"
                    :restore="route('biometric.devices.restore', $d->id)"
                    :force="route('biometric.devices.force', $d->id)"
                    :trashed="$d->trashed()" :name="$d->name">
                    @if(! $d->trashed())
                        @can('biometric.edit')
                            <form method="POST" action="{{ route('biometric.devices.test', $d) }}">
                                @csrf<button type="submit" class="ui-act is-extra" title="{{ __('ui.test_connection') }}" aria-label="{{ __('ui.test_connection') }}"><i class="fa-solid fa-plug" aria-hidden="true"></i><span>{{ __('ui.test_connection') }}</span></button>
                            </form>
                            <form method="POST" action="{{ route('biometric.devices.sync', $d) }}">
                                @csrf<button type="submit" class="ui-act is-extra" title="{{ __('ui.sync_now') }}" aria-label="{{ __('ui.sync_now') }}"><i class="fa-solid fa-rotate" aria-hidden="true"></i><span>{{ __('ui.sync_now') }}</span></button>
                            </form>
                        @endcan
                        <a href="{{ route('biometric.logs.index', ['device_id' => $d->id]) }}" class="ui-act is-extra" title="{{ __('ui.logs') }}" aria-label="{{ __('ui.logs') }}"><i class="fa-solid fa-list-check" aria-hidden="true"></i><span>{{ __('ui.logs') }}</span></a>
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
