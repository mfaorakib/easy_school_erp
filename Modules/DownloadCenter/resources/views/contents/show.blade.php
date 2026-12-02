@extends('layouts.admin')
@section('title', __('ui.contents'))

@section('content')
@php
    $link = $content->link();
    $state = ! $content->is_published ? 'draft'
        : ($content->publish_date && $content->publish_date->isFuture() ? 'scheduled' : 'published');
@endphp
<x-ui.page-head :title="$content->title" :subtitle="__('ui.contents')" :back="route('downloadcenter.contents.index')">
    @if($link)
        <a href="{{ $link }}" class="btn btn-ghost" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>{{ __('a9.open') }}</a>
    @endif
    @can('download_center.edit')
        <a href="{{ route('downloadcenter.contents.edit', $content) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('a9.title') => $content->title,
    __('ui.type') => $content->type?->name,
    __('ui.classes') => $content->schoolClass?->name ?: __('a9.all'),
    __('ui.sections') => $content->section?->name ?: __('a9.all'),
    __('a9.published_on') => $content->publish_date?->format('d M Y'),
    __('a9.external_url') => $content->external_url,
]">
    <div><dt>{{ __('ui.audience') }}</dt><dd>
        @forelse($content->audiences ?? [] as $audience)<x-ui.badge tone="info" :label="__('a9.aud_'.$audience)" /> @empty<x-ui.badge tone="info" :label="__('a9.aud_all')" />@endforelse
    </dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$state" :label="__('a9.state_'.$state)" /></dd></div>
    <div><dt>{{ __('ui.file') }}</dt><dd>@if($content->hasFile())<a href="{{ route('downloadcenter.files.show', $content) }}" target="_blank" rel="noopener">{{ __('a9.download') }}</a>@else — @endif</dd></div>
    <div class="is-wide"><dt>{{ __('ui.description') }}</dt><dd style="white-space:pre-line">{{ $content->description ?: '—' }}</dd></div>
</x-ui.detail>
@endsection
