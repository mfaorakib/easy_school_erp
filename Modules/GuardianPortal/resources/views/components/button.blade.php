{{-- Button or link styled as one. variant: primary | ghost | danger | light. Pass href for a link. --}}
@props(['variant' => 'primary', 'href' => null, 'icon' => null, 'type' => 'submit', 'size' => null])
@php $classes = ['btn', 'btn-'.$variant => $variant !== 'primary', 'btn-'.$size => (bool) $size]; @endphp
@if($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>@if($icon)<i class="fa-solid fa-{{ $icon }}" aria-hidden="true"></i>@endif{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>@if($icon)<i class="fa-solid fa-{{ $icon }}" aria-hidden="true"></i>@endif{{ $slot }}</button>
@endif
