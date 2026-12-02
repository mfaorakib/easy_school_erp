@extends('layouts.admin')
@section('title', __('ui.designations'))

@section('content')
<x-ui.page-head :title="__('ui.designations')">
    <x-ui.btn-add :href="route('hr.designations.create')" can="hr.create" />
</x-ui.page-head>

<x-ui.table :paginator="$designations" search trash selectable :bulk="route('hr.designations.bulk')" bulk-can="hr.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.staff') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($designations as $d)
        <x-ui.tr :loop="$loop" :row="$d">
            <td><div class="ui-cell-title">{{ $d->title }}</div></td>
            <td class="col-num">{{ $staffCounts[$d->id] ?? 0 }}</td>
            <td><x-ui.badge :status="$d->is_active ? 'active' : 'inactive'" :label="$d->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('hr.designations.show', $d)" view-can="hr.view"
                    :edit="route('hr.designations.edit', $d)" edit-can="hr.edit"
                    :delete="route('hr.designations.destroy', $d)" delete-can="hr.delete"
                    :restore="route('hr.designations.restore', $d->id)"
                    :force="route('hr.designations.force', $d->id)"
                    :trashed="$d->trashed()" :name="$d->title" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
