@extends('layouts.admin')
@section('title', __('ui.complaint_types'))

@section('content')
<x-ui.page-head :title="__('ui.complaint_types')">
    <x-ui.btn-add :href="route('frontoffice.complaintTypes.create')" can="front_office.create" />
</x-ui.page-head>

<x-ui.table :paginator="$types" search trash selectable
            :bulk="route('frontoffice.complaintTypes.bulk')" bulk-can="front_office.delete">
    <x-slot:filters>
        <x-form.select name="status" :value="request('status')" :placeholder="__('a8.all_statuses')"
                       :options="['active' => __('ui.active'), 'inactive' => __('ui.inactive')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.complaints') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($types as $type)
        <x-ui.tr :loop="$loop" :row="$type">
            <td><div class="ui-cell-title">{{ $type->name }}</div></td>
            <td class="col-num">{{ $type->complaints_count }}</td>
            <td><x-ui.badge :status="$type->is_active ? 'active' : 'inactive'" :label="$type->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('frontoffice.complaintTypes.show', $type)" view-can="front_office.view"
                    :edit="route('frontoffice.complaintTypes.edit', $type)" edit-can="front_office.edit"
                    :delete="route('frontoffice.complaintTypes.destroy', $type)" delete-can="front_office.delete"
                    :restore="route('frontoffice.complaintTypes.restore', $type->id)"
                    :force="route('frontoffice.complaintTypes.force', $type->id)"
                    :trashed="$type->trashed()" :name="$type->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
