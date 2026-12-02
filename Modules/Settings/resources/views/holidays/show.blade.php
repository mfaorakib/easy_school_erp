@extends('layouts.admin')
@section('title', __('ui.holidays'))

@section('content')
<x-ui.page-head :title="$holiday->title" :subtitle="__('ui.holidays')" :back="route('settings.holidays.index')">
    @can('settings.manage')
        <a href="{{ route('settings.holidays.edit', $holiday) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $holiday->title,
    __('a10.from') => $holiday->from_date?->format('d M Y'),
    __('a10.to') => $holiday->to_date?->format('d M Y'),
    __('a10.days') => $holiday->days(),
    __('ui.description') => $holiday->description,
]" />
@endsection
