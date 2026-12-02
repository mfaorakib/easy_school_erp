@extends('layouts.admin')
@section('title', __('ui.notice_board'))

@section('content')
<x-ui.page-head :title="__('ui.notice_board')">
    @can('communication.notices')
        <a href="{{ route('communication.notices.index') }}" class="btn btn-ghost"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i>{{ __('ui.notices') }}</a>
    @endcan
    @can('communication.events')
        <a href="{{ route('communication.events.index') }}" class="btn btn-ghost"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i>{{ __('ui.events') }}</a>
    @endcan
</x-ui.page-head>

<div class="card">
    <h3 style="margin-top:0">{{ __('ui.notices') }}</h3>
    @if($notices->isEmpty())
        <x-ui.empty :text="__('ui.no_records')" icon="fa-bullhorn" />
    @else
        @foreach($notices as $notice)
            <div class="ui-board-item" style="padding:.75rem 0;border-bottom:1px solid var(--border)">
                <div class="ui-cell-title">{{ $notice->title }}</div>
                <div class="ui-cell-sub">{{ $notice->notice_date?->format('d M Y') }}</div>
                <div style="margin:.35rem 0 0">
                    @foreach(($notice->audiences ?? []) as $audience)
                        <x-ui.badge tone="info" :label="__('a9.aud_'.$audience)" />
                    @endforeach
                </div>
                @if($notice->description)
                    <p style="margin:.5rem 0 0;white-space:pre-line;overflow-wrap:anywhere">{{ $notice->description }}</p>
                @endif
            </div>
        @endforeach
    @endif
</div>

<x-ui.table :paginator="$events" :title="__('a9.upcoming_events')" :per-page="false">
    <x-slot:head>
        <th>{{ __('a9.title') }}</th>
        <th>{{ __('a9.start') }}</th>
        <th>{{ __('a9.end') }}</th>
        <th>{{ __('ui.location') }}</th>
    </x-slot:head>
    @foreach($events as $event)
        <x-ui.tr :loop="$loop" :row="$event">
            <td><div class="ui-cell-title">{{ $event->title }}</div></td>
            <td>{{ $event->start_date?->format('d M Y') }}</td>
            <td>{{ $event->end_date?->format('d M Y') ?? '—' }}</td>
            <td>{{ $event->location ?: '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
