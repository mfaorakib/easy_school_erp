@extends('layouts.admin')
@section('title', __('ui.menus'))

@php $problem = $item->problem(); @endphp

@section('content')
<x-ui.page-head :title="$item->label" :subtitle="__('ui.menus')" :back="route('builder.menus.index')">
    @can('builder.settings.manage')
        <a href="{{ route('builder.menus.edit', $item) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.label') => $item->label,
    __('a10.menu') => $item->menu?->location === 'footer' ? __('ui.footer') : __('ui.header'),
    __('ui.pages') => $item->pageAny && ! $item->pageAny->trashed() ? $item->pageAny->title : null,
    __('ui.link') => $item->url,
    __('a10.parent') => $item->parent?->label,
    __('a10.new_tab') => $item->open_new_tab ? __('a10.yes') : __('a10.no'),
]">
    @if($problem)
        <div class="is-wide"><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge tone="warning">⚠ {{ $problem }} — {{ __('a10.not_shown') }}</x-ui.badge></dd></div>
    @endif
</x-ui.detail>
@endsection
