{{--
    Page title row, with an optional "back" link above it.

        <x-gp::page-header :title="__('ui.results')" :subtitle="$student->full_name" :back="route(...)" :back-label="..."/>
    An `actions` slot puts buttons on the far side of the title.
--}}
@props(['title', 'subtitle' => null, 'back' => null, 'backLabel' => null])
@if($back)
    <a href="{{ $back }}" class="back-link"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>{{ $backLabel ?? __('ui.back') }}</a>
@endif
<div {{ $attributes->class(['page-head']) }}>
    <div style="min-width:0">
        <h1>{{ $title }}</h1>
        @if($subtitle)<div class="sub">{{ $subtitle }}</div>@endif
    </div>
    @isset($actions)
        <div class="head-actions">{{ $actions }}</div>
    @endisset
</div>
