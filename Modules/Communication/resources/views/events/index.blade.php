@extends('layouts.admin')
@section('title', __('ui.events'))

@section('content')
<x-ui.page-head :title="__('ui.events')">
    <x-ui.btn-add :href="route('communication.events.create')" can="communication.events" />
</x-ui.page-head>

<x-ui.table :paginator="$events" :search="__('a9.search_events')" trash selectable
            :bulk="route('communication.events.bulk')" bulk-can="communication.events">
    <x-slot:head>
        <th>{{ __('a9.title') }}</th>
        <th>{{ __('a9.start') }}</th>
        <th>{{ __('a9.end') }}</th>
        <th>{{ __('ui.location') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($events as $event)
        <x-ui.tr :loop="$loop" :row="$event">
            <td><div class="ui-cell-title">{{ $event->title }}</div></td>
            <td>{{ $event->start_date?->format('d M Y') ?? '—' }}</td>
            <td>{{ $event->end_date?->format('d M Y') ?? '—' }}</td>
            <td>{{ $event->location ?: '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('communication.events.show', $event)" view-can="communication.events"
                    :edit="route('communication.events.edit', $event)" edit-can="communication.events"
                    :delete="route('communication.events.destroy', $event)" delete-can="communication.events"
                    :restore="route('communication.events.restore', $event->id)"
                    :force="route('communication.events.force', $event->id)"
                    :trashed="$event->trashed()" :name="$event->title" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
