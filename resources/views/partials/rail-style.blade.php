{{--
    Icon-rail styles. Included in <head> (see layouts/admin.blade.php), NOT at the end of the body with the script:
    the saved collapsed state is applied to <html> before the first paint, and if these rules were parsed later the
    sidebar would paint full-width first and then visibly shrink to the rail. Behaviour lives in partials/rail.blade.php.
--}}
<style>
    .brand-row{ display:flex; align-items:flex-start; justify-content:space-between; gap:.3rem; }
    .brand-row .brand{ flex:1; min-width:0; }
    .rail-toggle{ display:none; }
    /* "Pinned" is a heading in the full sidebar; a button only so the rail can open it. */
    .nav-pins-head{ background:none; border:0; width:100%; text-align:start; font-family:inherit; cursor:default; }

    @media (min-width: 901px){
        .sidebar{ transition:width .16s ease; }
        .rail-toggle{ display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; margin-inline-end:.7rem; flex-shrink:0;
                      background:rgba(255,255,255,.06); border:0; border-radius:8px; color:var(--sidebar-text); cursor:pointer; font-size:.8rem; }
        .rail-toggle:hover{ background:rgba(255,255,255,.14); color:#fff; }
        [dir="rtl"] .rail-toggle i{ transform:scaleX(-1); }
        .rail-ic-expand{ display:none; }

        html.es-rail .rail-ic-collapse{ display:none; }
        html.es-rail .rail-ic-expand{ display:inline; }
        /* The sidebar is position:sticky, which makes it its OWN stacking context: the flyout's z-index only ranks it
           inside the sidebar. So the sidebar itself must sit above the page (the sticky top bar is 30, form widgets
           and tables may be positioned), or the flyout is painted UNDER the content it is meant to overlay. */
        html.es-rail .sidebar{ width:68px; z-index:36; }
        html.es-rail .brand{ display:none; }
        html.es-rail .brand-row{ justify-content:center; padding-bottom:.7rem; }
        html.es-rail .rail-toggle{ margin-inline-end:0; }

        /* Everything becomes an icon (the text is zero-sized; each icon keeps its own size). */
        html.es-rail .nav-toplink{ justify-content:center; font-size:0; gap:0; margin:.15rem .5rem .5rem; padding:.65rem 0; }
        html.es-rail .nav-toplink .acc-icon{ font-size:1.1rem; }
        html.es-rail .nav-search{ justify-content:center; margin:0 .5rem .6rem; padding:.6rem 0; cursor:pointer; }
        html.es-rail .nav-search input, html.es-rail #navSearchClear, html.es-rail .nav-no-results{ display:none !important; }

        html.es-rail .sidebar > .acc-group{ margin:.15rem .5rem; }
        html.es-rail .sidebar > .acc-group > .acc-header{ justify-content:center; padding:.65rem 0; }
        html.es-rail .sidebar > .acc-group > .acc-header .acc-title{ font-size:0; gap:0; }
        html.es-rail .sidebar > .acc-group > .acc-header .acc-icon{ font-size:1.12rem; width:auto; }
        html.es-rail .sidebar > .acc-group > .acc-header .acc-caret{ display:none; }

        html.es-rail .nav-pins-wrap{ margin:.15rem .5rem .5rem; padding:0; border-bottom:0; }
        html.es-rail .nav-pins-head{ justify-content:center; padding:.65rem 0; font-size:0; gap:0; cursor:pointer; border-radius:8px; }
        html.es-rail .nav-pins-head .fa-star{ font-size:1.1rem; }
        html.es-rail .nav-pins-head:hover, html.es-rail .nav-pins-wrap.rail-open .nav-pins-head{ background:rgba(255,255,255,.08); }

        /* The flyout: a full-height panel beside the rail. Hidden until .rail-open. */
        html.es-rail .sidebar > .acc-group > .acc-panel,
        html.es-rail .nav-pins-wrap .nav-pins{
            position:fixed; inset-block:0; inset-inline-start:68px; width:290px; z-index:35; max-height:none; overflow-y:auto;
            background:var(--sidebar); border-inline-end:1px solid rgba(255,255,255,.1); box-shadow:14px 0 34px -14px rgba(0,0,0,.5);
            padding:1rem .5rem 1.5rem; opacity:0; visibility:hidden; transform:translateX(-8px);
            transition:opacity .14s ease, transform .14s ease, visibility .14s;
        }
        html[dir="rtl"].es-rail .sidebar > .acc-group > .acc-panel,
        html[dir="rtl"].es-rail .nav-pins-wrap .nav-pins{ transform:translateX(8px); }
        html.es-rail .sidebar > .acc-group.rail-open > .acc-panel,
        html.es-rail .nav-pins-wrap.rail-open .nav-pins{ opacity:1; visibility:visible; transform:none; }
        html.es-rail .sidebar > .acc-group > .acc-panel::before,
        html.es-rail .nav-pins-wrap .nav-pins::before{ content:attr(data-title); display:block; padding:.2rem .85rem .85rem; font-size:.78rem;
                                                       font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:#e2e8f0; }
    }
</style>
