{{-- A student's photo, or their initials when there is none. size: sm | (default) | lg --}}
@props(['name', 'photo' => null, 'size' => null, 'ring' => false])
@php
    $url = \Modules\Builder\Services\BuilderService::media($photo);
    $classes = ['avatar', 'avatar-'.$size => (bool) $size, 'avatar-ring' => $ring];
@endphp
@if($url)
    <img src="{{ $url }}" alt="" loading="lazy" {{ $attributes->class($classes) }}>
@else
    <span aria-hidden="true" {{ $attributes->class($classes) }}>{{ \Modules\GuardianPortal\Support\PortalFormat::initials($name) }}</span>
@endif
