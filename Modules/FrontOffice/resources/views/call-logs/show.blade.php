@extends('layouts.admin')
@section('title', __('ui.call_log'))

@section('content')
<x-ui.page-head :title="$log->name" :subtitle="__('ui.call_log')" :back="route('frontoffice.callLogs.index')">
    @can('front_office.edit')
        <a href="{{ route('frontoffice.callLogs.edit', $log) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $log->name,
    __('ui.mobile') => $log->phone,
    __('ui.call_type') => $log->call_type === 'incoming' ? __('ui.incoming') : __('ui.outgoing'),
    __('ui.date') => $log->call_date?->format('d M Y'),
    __('ui.duration') => $log->call_duration !== null && $log->call_duration !== '' ? $log->durationLabel() : null,
    __('ui.next_follow_up') => $log->next_follow_up_date?->format('d M Y'),
    __('a8.note') => $log->note,
]">
    <div class="is-wide"><dt>{{ __('ui.description') }}</dt><dd>{{ $log->description ?: '—' }}</dd></div>
</x-ui.detail>
@endsection
