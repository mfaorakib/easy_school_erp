@extends('layouts.admin')
@section('title', __('ui.pages'))

@section('content')
<x-ui.page-head :title="$page->title" :subtitle="__('ui.pages')" :back="route('builder.pages.index')">
    @can('builder.pages.view')
        <a href="{{ route('builder.blocks.index', $page) }}" class="btn"><i class="fa-solid fa-table-cells-large" aria-hidden="true"></i>{{ __('ui.blocks') }}</a>
    @endcan
    @can('builder.pages.edit')
        <a href="{{ route('builder.pages.edit', $page) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.page_title') => $page->title,
    __('ui.slug') => $page->is_home ? '/' : '/p/'.$page->slug,
    __('ui.blocks') => $page->blocks_count,
    __('a10.meta_description') => $page->meta_description,
]">
    <div>
        <dt>{{ __('ui.status') }}</dt>
        <dd>
            @if($page->is_home)<x-ui.badge tone="info">{{ __('ui.home_page') }}</x-ui.badge>@endif
            <x-ui.badge :tone="$page->is_published ? 'success' : 'warning'">{{ $page->is_published ? __('ui.published') : __('a10.draft') }}</x-ui.badge>
        </dd>
    </div>
    @if($page->is_published)
        <div class="is-wide">
            <dt>{{ __('ui.view_site') }}</dt>
            <dd><a href="{{ $page->is_home ? url('/') : url('/p/'.$page->slug) }}" target="_blank" rel="noopener">{{ $page->is_home ? url('/') : url('/p/'.$page->slug) }}</a></dd>
        </div>
    @endif
</x-ui.detail>
@endsection
