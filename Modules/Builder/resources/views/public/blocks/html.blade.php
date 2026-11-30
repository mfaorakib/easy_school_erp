{{-- Custom HTML is raw by design: the editor pastes an embed or a tag and it is printed as written. --}}
<div class="wrap {{ $sec['width'] }}">
    {!! $block->get('code') !!}
</div>
