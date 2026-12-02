{{-- Icon shortcut to another page. tone: primary | info | warning | success | danger. --}}
@props(['href', 'icon', 'label', 'tone' => 'primary'])
<a href="{{ $href }}" {{ $attributes->class(['tile', 'tone-'.$tone]) }}>
    <i class="fa-solid fa-{{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span>
</a>
