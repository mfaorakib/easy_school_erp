{{--
    The "Pinned" block at the top of the sidebar: the pages this user pinned, one click away whatever group is open.

    Rendered here for the first paint; after that the pins script (partials/pins.blade.php) redraws it whenever a page
    is pinned or unpinned, because the sidebar is Turbo-permanent and this file only runs on a full page load.
    Hidden when nothing is pinned. Its links are not part of the accordion groups, and the sidebar search hides the
    whole block while it is filtering (the pages are searched in their real groups).
--}}
<div class="nav-pins-wrap" id="esPinsWrap" @if($pins->isEmpty()) hidden @endif>
    {{-- A button so the icon rail can open this block as a flyout; in the full sidebar it is only a heading. --}}
    <button type="button" class="nav-pins-head" id="esPinsHead" aria-expanded="false"><i class="fa-solid fa-star" aria-hidden="true"></i><span>{{ __('pn.pinned') }}</span></button>
    <nav class="nav nav-pins" id="esPins" aria-label="{{ __('pn.pinned') }}" data-title="{{ __('pn.pinned') }}">
        @foreach($pins as $p)
            <div class="pin-row">
                <a href="{{ $p['url'] }}" class="{{ $p['active'] ? 'active' : '' }}">{{ $p['label'] }}</a>
                <button type="button" class="pin-x" data-pin-toggle="{{ $p['key'] }}" aria-label="{{ __('pn.unpin_named', ['name' => $p['label']]) }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>
        @endforeach
    </nav>
</div>
