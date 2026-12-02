@extends('layouts.admin')
@section('title', __('ui.call_log'))

@section('content')
<x-ui.page-head :title="__('ui.call_log')">
    <x-ui.btn-add :href="route('frontoffice.callLogs.create')" can="front_office.create" />
</x-ui.page-head>

<x-ui.table :paginator="$logs" search trash selectable
            :bulk="route('frontoffice.callLogs.bulk')" bulk-can="front_office.delete">
    <x-slot:filters>
        <x-form.select name="call_type" :value="request('call_type')" :placeholder="__('a8.all_call_types')"
                       :options="['incoming' => __('ui.incoming'), 'outgoing' => __('ui.outgoing')]" />
        <x-form.input type="date" name="from" :value="is_string(request('from')) ? request('from') : ''" aria-label="{{ __('ui.from') }}" title="{{ __('ui.from') }}" />
        <x-form.input type="date" name="to" :value="is_string(request('to')) ? request('to') : ''" aria-label="{{ __('ui.to') }}" title="{{ __('ui.to') }}" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.mobile') }}</th>
        <th>{{ __('ui.call_type') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th class="col-num">{{ __('ui.duration') }}</th>
        <th>{{ __('ui.next_follow_up') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($logs as $l)
        <x-ui.tr :loop="$loop" :row="$l">
            <td><div class="ui-cell-title">{{ $l->name }}</div></td>
            <td>{{ $l->phone }}</td>
            <td><x-ui.badge :tone="$l->call_type === 'incoming' ? 'info' : 'muted'" :label="$l->call_type === 'incoming' ? __('ui.incoming') : __('ui.outgoing')" /></td>
            <td>{{ $l->call_date?->format('d M Y') }}</td>
            <td class="col-num">{{ $l->durationLabel() }}</td>
            <td>{{ $l->next_follow_up_date?->format('d M Y') ?: '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('frontoffice.callLogs.show', $l)" view-can="front_office.view"
                    :edit="route('frontoffice.callLogs.edit', $l)" edit-can="front_office.edit"
                    :delete="route('frontoffice.callLogs.destroy', $l)" delete-can="front_office.delete"
                    :restore="route('frontoffice.callLogs.restore', $l->id)"
                    :force="route('frontoffice.callLogs.force', $l->id)"
                    :trashed="$l->trashed()" :name="$l->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
