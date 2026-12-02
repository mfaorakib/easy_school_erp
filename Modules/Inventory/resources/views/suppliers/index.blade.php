@extends('layouts.admin')
@section('title', __('ui.suppliers'))

@section('content')
<x-ui.page-head :title="__('ui.suppliers')">
    <x-ui.btn-add :href="route('inventory.suppliers.create')" can="inventory.create" />
</x-ui.page-head>

<x-ui.table :paginator="$suppliers" search trash selectable
            :bulk="route('inventory.suppliers.bulk')" bulk-can="inventory.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.phone') }}</th>
        <th>{{ __('ui.email') }}</th>
        <th>{{ __('a7.contact_person') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($suppliers as $s)
        <x-ui.tr :loop="$loop" :row="$s">
            <td><div class="ui-cell-title">{{ $s->name }}</div></td>
            <td>{{ $s->phone ?: '—' }}</td>
            <td>{{ $s->email ?: '—' }}</td>
            <td>{{ $s->contact_person ?: '—' }}</td>
            <td><x-ui.badge :status="$s->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('inventory.suppliers.show', $s)" view-can="inventory.view"
                    :edit="route('inventory.suppliers.edit', $s)" edit-can="inventory.edit"
                    :delete="route('inventory.suppliers.destroy', $s)" delete-can="inventory.delete"
                    :restore="route('inventory.suppliers.restore', $s->id)"
                    :force="route('inventory.suppliers.force', $s->id)"
                    :trashed="$s->trashed()" :name="$s->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
