@extends('layouts.admin')
@section('title', __('ui.leave_types'))

@section('content')
<x-ui.page-head :title="__('ui.leave_types')">
    <x-ui.btn-add :href="route('leave.types.create')" can="leave.types.manage" />
</x-ui.page-head>

<x-ui.table :paginator="$types" search trash selectable :bulk="route('leave.types.bulk')" bulk-can="leave.types.manage">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.days_allowed') }}</th>
        <th>{{ __('a2.for_students') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($types as $t)
        <x-ui.tr :loop="$loop" :row="$t">
            <td><div class="ui-cell-title">{{ $t->name }}</div></td>
            <td class="col-num">{{ $t->days_allowed }}</td>
            <td><x-ui.badge :tone="$t->for_students ? 'info' : 'muted'" :label="$t->for_students ? __('a2.yes') : __('a2.no')" /></td>
            <td><x-ui.badge :status="$t->is_active ? 'active' : 'inactive'" :label="$t->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('leave.types.show', $t)" view-can="leave.types.manage"
                    :edit="route('leave.types.edit', $t)" edit-can="leave.types.manage"
                    :delete="route('leave.types.destroy', $t)" delete-can="leave.types.manage"
                    :restore="route('leave.types.restore', $t->id)"
                    :force="route('leave.types.force', $t->id)"
                    :trashed="$t->trashed()" :name="$t->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
