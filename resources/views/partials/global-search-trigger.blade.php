{{-- The top-bar search button. Opens the overlay in partials/global-search.blade.php
     (a delegated click handler there listens for [data-gs-open], so this button
     works from the Turbo-permanent topbar without any binding of its own). --}}
<button type="button" class="gs-trigger" data-gs-open aria-haspopup="dialog"
        aria-label="{{ __('gs.open') }}" title="{{ __('gs.open') }} ({{ __('gs.shortcut') }})">
    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
    <span class="gs-trigger-text">{{ __('gs.open') }}</span>
    <kbd class="gs-kbd" aria-hidden="true">{{ __('gs.shortcut') }}</kbd>
</button>
