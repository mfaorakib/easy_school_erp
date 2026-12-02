@extends('layouts.admin')
@section('title', __('ui.enquiries'))

@section('content')
<x-ui.page-head :title="__('ui.enquiries')">
    <x-ui.btn-add :href="route('frontoffice.enquiries.create')" can="front_office.create" />
</x-ui.page-head>

<x-ui.table :paginator="$enquiries" search trash selectable
            :bulk="route('frontoffice.enquiries.bulk')" bulk-can="front_office.delete">
    <x-slot:filters>
        <x-form.select name="status" :value="request('status')" :placeholder="__('a8.all_statuses')"
                       :options="['active' => __('ui.active_lead'), 'won' => __('ui.won'), 'lost' => __('ui.lost')]" />
        <x-form.select name="class_id" :options="$classes" :value="request('class_id')" :placeholder="__('a8.all_classes')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.mobile') }}</th>
        <th>{{ __('ui.classes') }}</th>
        <th>{{ __('a8.enquiry_date') }}</th>
        <th>{{ __('ui.next_follow_up') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($enquiries as $e)
        <x-ui.tr :loop="$loop" :row="$e">
            <td><div class="ui-cell-title">{{ $e->name }}</div>@if($e->email)<div class="ui-cell-sub">{{ $e->email }}</div>@endif</td>
            <td>{{ $e->phone ?: '—' }}</td>
            <td>{{ $e->schoolClass?->name ?: '—' }}</td>
            <td>{{ $e->enquiry_date?->format('d M Y') }}</td>
            <td>{{ $e->next_follow_up_date?->format('d M Y') ?: '—' }}</td>
            <td><x-ui.badge :tone="$e->status === 'won' ? 'success' : ($e->status === 'lost' ? 'danger' : 'info')" :label="$e->status === 'won' ? __('ui.won') : ($e->status === 'lost' ? __('ui.lost') : __('ui.active_lead'))" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('frontoffice.enquiries.show', $e)" view-can="front_office.view"
                    :edit="route('frontoffice.enquiries.edit', $e)" edit-can="front_office.edit"
                    :delete="route('frontoffice.enquiries.destroy', $e)" delete-can="front_office.delete"
                    :restore="route('frontoffice.enquiries.restore', $e->id)"
                    :force="route('frontoffice.enquiries.force', $e->id)"
                    :trashed="$e->trashed()" :name="$e->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
