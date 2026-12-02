@extends('layouts.admin')
@section('title', __('ui.departments'))

@section('content')
<x-ui.page-head :title="__('ui.departments')">
    <x-ui.btn-add :href="route('hr.departments.create')" can="hr.create" />
</x-ui.page-head>

<x-ui.table :paginator="$departments" search trash selectable :bulk="route('hr.departments.bulk')" bulk-can="hr.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.staff') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($departments as $d)
        <x-ui.tr :loop="$loop" :row="$d">
            <td><div class="ui-cell-title">{{ $d->name }}</div></td>
            <td class="col-num">{{ $staffCounts[$d->id] ?? 0 }}</td>
            <td><x-ui.badge :status="$d->is_active ? 'active' : 'inactive'" :label="$d->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('hr.departments.show', $d)" view-can="hr.view"
                    :edit="route('hr.departments.edit', $d)" edit-can="hr.edit"
                    :delete="route('hr.departments.destroy', $d)" delete-can="hr.delete"
                    :restore="route('hr.departments.restore', $d->id)"
                    :force="route('hr.departments.force', $d->id)"
                    :trashed="$d->trashed()" :name="$d->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
