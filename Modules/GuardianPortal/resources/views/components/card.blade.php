{{--
    Surface for a block of content. `title` renders a heading; an `action` slot
    puts a link/button on the far side of it.
--}}
@props(['title' => null])
<section {{ $attributes->class(['card']) }}>
    @if($title)
        <h2 class="card-title"><span>{{ $title }}</span>@isset($action){{ $action }}@endisset</h2>
    @endif
    {{ $slot }}
</section>
