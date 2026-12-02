@extends('layouts.admin')
@section('title', __('ui.complaint_types'))

@section('content')
<x-ui.page-head :title="$type->name" :subtitle="__('ui.complaint_types')" :back="route('frontoffice.complaintTypes.index')">
    @can('front_office.edit')
        <a href="{{ route('frontoffice.complaintTypes.edit', $type) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $type->name,
    __('ui.status') => $type->is_active ? __('ui.active') : __('ui.inactive'),
    __('ui.complaints') => $complaints->total(),
]" />

<x-ui.table :paginator="$complaints" :title="__('ui.complaints')" :empty="__('a8.no_complaints_of_type')" :per-page="false">
    <x-slot:head>
        <th>{{ __('a8.complainant') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.assigned_to') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($complaints as $c)
        <x-ui.tr :loop="$loop" :row="$c">
            <td><div class="ui-cell-title">{{ $c->complainant_name }}</div></td>
            <td>{{ $c->complaint_date?->format('d M Y') }}</td>
            <td>{{ $c->assignee?->displayName() ?: '—' }}</td>
            <td><x-ui.badge :tone="$c->status === 'resolved' ? 'success' : ($c->status === 'in_progress' ? 'warning' : 'danger')" :label="__('ui.'.$c->status)" /></td>
            <td class="ui-actions-cell"><x-ui.row-actions :view="route('frontoffice.complaints.show', $c)" view-can="front_office.view" :name="$c->complainant_name" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
