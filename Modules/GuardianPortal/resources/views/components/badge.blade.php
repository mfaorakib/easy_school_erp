{{-- Status pill. tone: success | danger | warning | info | primary | neutral. `dot` adds a leading dot. --}}
@props(['tone' => 'neutral', 'dot' => false])
<span {{ $attributes->class(['badge', 'badge-'.$tone, 'badge-dot' => $dot]) }}>{{ $slot }}</span>
