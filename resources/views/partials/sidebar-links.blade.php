{{--
    The links of one sidebar group: daily work first, then a collapsed "Setup" heading holding the rest.

    $links     the group's links, daily first (SidebarNav::renderableSubgroups)
    $setupFrom index in $links where the setup links begin, or null when the group is not split

    The Setup block opens by itself when the page you are on is inside it, so the menu still "sticks"
    to where you are. While the sidebar search is filtering it is forced open (see .nav-filtering in the
    layout styles) so a match inside it is never hidden. Toggled inline, like the hamburger, because the
    sidebar is Turbo-permanent and its one-time script should not need to know about every block.
--}}
@php
    $__daily = $setupFrom === null ? $links : array_slice($links, 0, $setupFrom);
    $__setup = $setupFrom === null ? [] : array_slice($links, $setupFrom);
    $__setupActive = collect($__setup)->contains(fn ($l) => ! empty($l[3] ?? false));
@endphp
@foreach($__daily as [$__slug, $label, $url, $active, $__perm, $__keywords])
    <a href="{{ $url }}" class="{{ $active ? 'active' : '' }}" data-keywords="{{ $__keywords }}">{{ $label }}</a>
@endforeach
@if($__setup)
    <div class="nav-setup {{ $__setupActive ? 'open' : '' }}">
        <button type="button" class="nav-setup-toggle" aria-expanded="{{ $__setupActive ? 'true' : 'false' }}"
                onclick="var p=this.parentElement;var o=p.classList.toggle('open');this.setAttribute('aria-expanded',o?'true':'false')">
            <i class="fa-solid fa-gear" aria-hidden="true"></i><span>{{ __('nv.setup') }}</span>
            <span class="nav-setup-n">{{ count($__setup) }}</span>
            <i class="acc-caret fa-solid fa-chevron-right" aria-hidden="true"></i>
        </button>
        <div class="nav-setup-body">
            @foreach($__setup as [$__slug, $label, $url, $active, $__perm, $__keywords])
                <a href="{{ $url }}" class="{{ $active ? 'active' : '' }}" data-keywords="{{ $__keywords }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>
@endif
