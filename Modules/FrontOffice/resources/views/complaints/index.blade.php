@extends('layouts.admin')
@section('title', __('ui.complaints'))

@section('content')
<x-ui.page-head :title="__('ui.complaints')">
    <x-ui.btn-add :href="route('frontoffice.complaints.create')" can="front_office.create" />
</x-ui.page-head>

<x-ui.table :paginator="$complaints" search trash selectable
            :bulk="route('frontoffice.complaints.bulk')" bulk-can="front_office.delete">
    <x-slot:filters>
        <x-form.select name="status" :value="request('status')" :placeholder="__('a8.all_statuses')"
                       :options="['open' => __('ui.open'), 'in_progress' => __('ui.in_progress'), 'resolved' => __('ui.resolved')]" />
        <x-form.select name="complaint_type_id" :options="$types" :value="request('complaint_type_id')" :placeholder="__('a8.all_types')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a8.complainant') }}</th>
        <th>{{ __('ui.mobile') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.assigned_to') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($complaints as $c)
        <x-ui.tr :loop="$loop" :row="$c">
            <td><div class="ui-cell-title">{{ $c->complainant_name }}</div></td>
            <td>{{ $c->phone ?: '—' }}</td>
            <td>{{ $c->type?->name ?: '—' }}</td>
            <td>{{ $c->complaint_date?->format('d M Y') }}</td>
            <td>{{ $c->assignee?->displayName() ?: '—' }}</td>
            <td><x-ui.badge :tone="$c->status === 'resolved' ? 'success' : ($c->status === 'in_progress' ? 'warning' : 'danger')" :label="__('ui.'.$c->status)" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('frontoffice.complaints.show', $c)" view-can="front_office.view"
                    :edit="route('frontoffice.complaints.edit', $c)" edit-can="front_office.edit"
                    :delete="route('frontoffice.complaints.destroy', $c)" delete-can="front_office.delete"
                    :restore="route('frontoffice.complaints.restore', $c->id)"
                    :force="route('frontoffice.complaints.force', $c->id)"
                    :trashed="$c->trashed()" :name="$c->complainant_name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
