{{--
    Headline number. Becomes a link when `href` is given.
    tone colours the icon (and the meter): primary | success | danger | warning | info.
    `meter` (0-100) draws a progress bar under the value.
--}}
@props(['label', 'value', 'hint' => null, 'icon' => 'circle', 'tone' => 'primary', 'href' => null, 'meter' => null, 'small' => false])
@php $tag = $href ? 'a' : 'div'; @endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->class(['stat', 'tone-'.$tone]) }}>
    <div class="stat-head"><span class="stat-icon" aria-hidden="true"><i class="fa-solid fa-{{ $icon }}"></i></span><span>{{ $label }}</span></div>
    <div class="stat-value num {{ $small ? 'sm' : '' }}">{{ $value }}</div>
    @if(! is_null($meter))
        <div class="meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) round(max(0, min(100, $meter))) }}" aria-label="{{ $label }}"><i style="width:{{ max(0, min(100, $meter)) }}%"></i></div>
    @endif
    @if($hint)<div class="stat-hint">{{ $hint }}</div>@endif
    {{ $slot }}
</{{ $tag }}>
