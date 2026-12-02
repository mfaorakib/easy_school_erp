@extends('layouts.admin')
@section('title', __('ui.holidays'))

@section('content')
<x-ui.page-head :title="__('ui.holidays')">
    <x-ui.btn-add :href="route('settings.holidays.create')" can="settings.manage" />
</x-ui.page-head>

<x-ui.table :paginator="$holidays" search trash selectable
            :bulk="route('settings.holidays.bulk')" bulk-can="settings.manage">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.from_to') }}</th>
        <th class="col-num">{{ __('a10.days') }}</th>
        <th>{{ __('ui.description') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($holidays as $h)
        <x-ui.tr :loop="$loop" :row="$h">
            <td><div class="ui-cell-title">{{ $h->title }}</div></td>
            <td>{{ $h->from_date?->format('d M Y') }} — {{ $h->to_date?->format('d M Y') }}</td>
            <td class="col-num"><x-ui.badge tone="info">{{ $h->days() }}</x-ui.badge></td>
            <td>{{ $h->description ?: '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('settings.holidays.show', $h)" view-can="settings.view"
                    :edit="route('settings.holidays.edit', $h)" edit-can="settings.manage"
                    :delete="route('settings.holidays.destroy', $h)" delete-can="settings.manage"
                    :restore="route('settings.holidays.restore', $h->id)"
                    :force="route('settings.holidays.force', $h->id)"
                    :trashed="$h->trashed()" :name="$h->title" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
