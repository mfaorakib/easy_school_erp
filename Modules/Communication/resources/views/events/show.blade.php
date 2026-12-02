@extends('layouts.admin')
@section('title', __('ui.events'))

@section('content')
<x-ui.page-head :title="$event->title" :subtitle="__('ui.events')" :back="route('communication.events.index')">
    @can('communication.events')
        <a href="{{ route('communication.events.edit', $event) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('a9.title') => $event->title,
    __('a9.start_date') => $event->start_date?->format('d M Y'),
    __('a9.end_date') => $event->end_date?->format('d M Y'),
    __('ui.location') => $event->location,
]">
    <div class="is-wide"><dt>{{ __('ui.description') }}</dt><dd style="white-space:pre-line">{{ $event->description ?: '—' }}</dd></div>
</x-ui.detail>
@endsection
