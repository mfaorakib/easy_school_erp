@extends('layouts.admin')
@section('title', __('ui.notice_board'))

@section('content')
<x-ui.page-head :title="$notice->title" :subtitle="__('ui.notice_board')" :back="route('communication.notices.index')">
    @can('communication.notices')
        <a href="{{ route('communication.notices.edit', $notice) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

@php
    $state = ! $notice->is_published ? 'draft'
        : ($notice->publish_date && $notice->publish_date->isFuture() ? 'scheduled' : 'published');
@endphp
<x-ui.detail :items="[
    __('a9.title') => $notice->title,
    __('a9.notice_date') => $notice->notice_date?->format('d M Y'),
    __('a9.publish_date') => $notice->publish_date?->format('d M Y'),
    __('a9.posted_by') => $notice->author?->name,
]">
    <div><dt>{{ __('ui.audience') }}</dt><dd>@foreach($notice->audiences ?? [] as $audience)<x-ui.badge tone="info" :label="__('a9.aud_'.$audience)" /> @endforeach</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$state" :label="__('a9.state_'.$state)" /></dd></div>
    <div class="is-wide"><dt>{{ __('ui.description') }}</dt><dd style="white-space:pre-line">{{ $notice->description ?: '—' }}</dd></div>
</x-ui.detail>
@endsection
