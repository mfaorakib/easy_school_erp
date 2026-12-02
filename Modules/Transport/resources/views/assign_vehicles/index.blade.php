@extends('layouts.admin')
@section('title', __('ui.assign_vehicles'))

@section('content')
<x-ui.page-head :title="__('ui.assign_vehicles')" :subtitle="__('a8.assign_vehicles_sub')">
    <x-ui.btn-add :href="route('transport.assign-vehicles.create')" can="transport.edit" />
</x-ui.page-head>

<x-ui.table :paginator="$routes" :search="__('a8.search_route_vehicle')">
    <x-slot:filters>
        <x-form.select name="assigned" :value="request('assigned')" :placeholder="__('a8.all_routes')"
                       :options="['yes' => __('a8.with_vehicles'), 'no' => __('a8.without_vehicles')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a8.route') }}</th>
        <th class="col-num">{{ __('ui.fare') }}</th>
        <th>{{ __('ui.vehicles') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($routes as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td><div class="ui-cell-title">{{ $r->name }}</div><div class="ui-cell-sub">{{ $r->start_point ?: '—' }} → {{ $r->end_point ?: '—' }}</div></td>
            <td class="col-num">{{ number_format($r->fare, 2) }}</td>
            <td>
                @forelse($r->vehicles as $v)
                    <x-ui.badge tone="info">{{ $v->vehicle_no }}@if($v->driver_name) — {{ $v->driver_name }}@endif</x-ui.badge>
                @empty
                    <span class="ui-cell-sub">{{ __('a8.none') }}</span>
                @endforelse
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('transport.routes.show', $r)" view-can="transport.view"
                    :edit="route('transport.assign-vehicles.edit', $r)" edit-can="transport.edit" :name="$r->name">
                    @if($r->vehicles_count > 0 && auth()->user()?->can('transport.edit'))
                        <form method="POST" action="{{ route('transport.assign-vehicles.destroy', $r) }}"
                              data-confirm="{{ __('a8.confirm_clear_vehicles', ['name' => $r->name]) }}" data-confirm-ok="{{ __('a8.clear') }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="ui-act is-delete" title="{{ __('a8.clear_vehicles') }}" aria-label="{{ __('a8.clear_vehicles') }}"><i class="fa-solid fa-link-slash" aria-hidden="true"></i><span>{{ __('a8.clear_vehicles') }}</span></button>
                        </form>
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
