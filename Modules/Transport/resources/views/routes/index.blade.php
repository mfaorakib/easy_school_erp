@extends('layouts.admin')
@section('title', __('ui.transport_routes'))

@section('content')
<x-ui.page-head :title="__('ui.transport_routes')">
    <x-ui.btn-add :href="route('transport.routes.create')" can="transport.create" />
</x-ui.page-head>

<x-ui.table :paginator="$routes" search trash selectable
            :bulk="route('transport.routes.bulk')" bulk-can="transport.delete">
    <x-slot:filters>
        <x-form.select name="status" :value="request('status')" :placeholder="__('a8.all_statuses')"
                       :options="['active' => __('ui.active'), 'inactive' => __('ui.inactive')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a8.route_path') }}</th>
        <th class="col-num">{{ __('ui.fare') }}</th>
        <th class="col-num">{{ __('ui.vehicles') }}</th>
        <th class="col-num">{{ __('ui.students') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($routes as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td><div class="ui-cell-title">{{ $r->name }}</div></td>
            <td>{{ $r->start_point ?: '—' }} → {{ $r->end_point ?: '—' }}</td>
            <td class="col-num">{{ number_format($r->fare, 2) }}</td>
            <td class="col-num">{{ $r->vehicles_count }}</td>
            <td class="col-num">{{ $r->student_transports_count }}</td>
            <td><x-ui.badge :status="$r->is_active ? 'active' : 'inactive'" :label="$r->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('transport.routes.show', $r)" view-can="transport.view"
                    :edit="route('transport.routes.edit', $r)" edit-can="transport.edit"
                    :delete="route('transport.routes.destroy', $r)" delete-can="transport.delete"
                    :restore="route('transport.routes.restore', $r->id)"
                    :force="route('transport.routes.force', $r->id)"
                    :trashed="$r->trashed()" :name="$r->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
