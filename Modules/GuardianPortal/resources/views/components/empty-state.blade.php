{{-- Friendly "nothing here yet" block. An optional slot holds a call to action. --}}
@props(['icon' => 'inbox', 'title' => null, 'text' => null])
<div {{ $attributes->class(['empty']) }}>
    <span class="empty-icon" aria-hidden="true"><i class="fa-solid fa-{{ $icon }}"></i></span>
    @if($title)<div class="empty-title">{{ $title }}</div>@endif
    @if($text)<p class="empty-text" style="margin:0">{{ $text }}</p>@endif
    @if(! $slot->isEmpty())<div style="margin-top:.6rem">{{ $slot }}</div>@endif
</div>
