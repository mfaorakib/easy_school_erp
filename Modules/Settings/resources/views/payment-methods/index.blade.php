@extends('layouts.admin')
@section('title', __('ui.payment_methods'))

@section('content')
<x-ui.page-head :title="__('ui.payment_methods')">
    <x-ui.btn-add :href="route('settings.paymentMethods.create')" can="settings.manage" />
</x-ui.page-head>

<x-ui.table :paginator="$methods" search trash selectable
            :bulk="route('settings.paymentMethods.bulk')" bulk-can="settings.manage">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.gateway_type') }}</th>
        <th class="col-num">{{ __('ui.position') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($methods as $m)
        <x-ui.tr :loop="$loop" :row="$m">
            <td><div class="ui-cell-title">{{ $m->name }}</div></td>
            <td><x-ui.badge tone="info">{{ $m->driver === 'manual' ? __('ui.manual') : ucfirst($m->driver) }}</x-ui.badge></td>
            <td class="col-num">{{ $m->position }}</td>
            <td><x-ui.badge :status="$m->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('settings.paymentMethods.show', $m)" view-can="settings.view"
                    :edit="route('settings.paymentMethods.edit', $m)" edit-can="settings.manage"
                    :delete="route('settings.paymentMethods.destroy', $m)" delete-can="settings.manage"
                    :restore="route('settings.paymentMethods.restore', $m->id)"
                    :force="route('settings.paymentMethods.force', $m->id)"
                    :trashed="$m->trashed()" :name="$m->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
