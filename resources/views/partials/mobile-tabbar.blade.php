{{--
    Phone navigation: a bottom tab bar (Home, this role's three daily jobs, More) in place of the old drawer.

    Shown at <= 900px only; above that the sidebar is the navigation, exactly as before. The sidebar, its
    overlay and the hamburger are hidden on phones: with a tab bar and the "More" page there is no drawer to open.

    data-turbo-permanent (id="esTabbar"): kept across navigations like the sidebar and topbar, so it does not
    blink on every tap. Which tab is current can therefore not be rendered per page; the script below sets it from
    the URL (longest matching path prefix wins) on every Turbo load. The server also marks the right one in the
    first response, so there is no flash on a full page load.
--}}
@php
    $__tabs = app()->makeWith(\App\Support\MobileTabs::class, ['nav' => $sidebarNav])->tabs();
    $__path = '/'.ltrim(request()->path(), '/');
    $__best = null; $__bestLen = -1;
    foreach ($__tabs as $__i => $__t) {
        foreach ($__t['match'] as $__m) {
            if (($__path === $__m || str_starts_with($__path, $__m.'/')) && strlen($__m) > $__bestLen) { $__best = $__i; $__bestLen = strlen($__m); }
        }
    }
@endphp
<style>
    .es-tabbar{ display:none; }
    @media (max-width: 900px){
        /* No drawer on a phone: the tab bar + the More page are the menu. */
        .sidebar, .sidebar-overlay, .hamburger{ display:none !important; }
        .content{ padding-bottom:calc(76px + env(safe-area-inset-bottom, 0px)); }

        .es-tabbar{ position:fixed; inset-inline:0; bottom:0; z-index:45; display:grid; grid-template-columns:repeat({{ count($__tabs) }}, minmax(0,1fr));
                    background:var(--surface); border-top:1px solid var(--border); padding:0 0 env(safe-area-inset-bottom, 0px);
                    box-shadow:0 -8px 24px -16px rgba(16,40,31,.35); }
        .es-tab{ display:flex; flex-direction:column; align-items:center; justify-content:center; gap:2px; min-height:62px; padding:6px 2px;
                 color:var(--muted); font-size:.72rem; font-weight:600; line-height:1.15; text-align:center; min-width:0; }
        .es-tab i{ width:54px; height:30px; border-radius:999px; display:grid; place-items:center; font-size:1.08rem; transition:background .18s, color .18s; }
        .es-tab span{ max-width:100%; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; padding-inline:2px; }
        .es-tab[aria-current="page"]{ color:var(--primary); }
        .es-tab[aria-current="page"] i{ background:var(--primary-soft); }
        .es-tab:active i{ background:var(--surface-2); }
    }
</style>
<nav class="es-tabbar" id="esTabbar" data-turbo-permanent aria-label="{{ __('mt.tabs_label') }}">
    @foreach($__tabs as $__i => $__t)
        <a href="{{ $__t['url'] }}" class="es-tab" data-match="{{ implode('|', $__t['match']) }}" @if($__i === $__best) aria-current="page" @endif>
            <i class="fa-solid {{ $__t['icon'] }}" aria-hidden="true"></i><span>{{ $__t['label'] }}</span>
        </a>
    @endforeach
    <script id="esTabbarScript">
    (function () {
        var bar = document.getElementById('esTabbar');
        if (!bar) return;
        function sync() {
            var path = location.pathname.replace(/\/+$/, '') || '/';
            var best = null, bestLen = -1;
            bar.querySelectorAll('a.es-tab').forEach(function (a) {
                (a.getAttribute('data-match') || '').split('|').forEach(function (m) {
                    if (m && (path === m || path.indexOf(m + '/') === 0) && m.length > bestLen) { best = a; bestLen = m.length; }
                });
            });
            bar.querySelectorAll('a.es-tab').forEach(function (a) {
                if (a === best) { a.setAttribute('aria-current', 'page'); } else { a.removeAttribute('aria-current'); }
            });
        }
        document.addEventListener('turbo:load', sync);
        sync();
    })();
    </script>
</nav>
