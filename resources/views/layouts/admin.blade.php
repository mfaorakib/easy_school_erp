@php($__rtl = data_get(config('locales.available'), app()->getLocale().'.rtl', false))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $__rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dashboard') — {{ config('app.name') }}</title>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#0d7d5e">
    <link rel="icon" href="{{ asset('icons/icon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/icon-192.png') }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="EasySchool">
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('/sw.js').catch(function () {});
            });
        }
    </script>
    <script>
        // Icon-rail preference (desktop sidebar collapsed to icons). Read here, before the first paint, so a
        // collapsed menu does not flash open and then shrink. See partials/rail.blade.php.
        try { if (localStorage.getItem('es:rail') === '1') document.documentElement.classList.add('es-rail'); } catch (e) {}
    </script>
    <style>
        :root{
            --bg:#fbf8f1; --surface:#fffdf9; --surface-2:#f5efe2; --border:#eee3cf;
            --text:#20291f; --muted:#7d8b7a; --primary:#0d7d5e; --primary-2:#0a6a4f;
            --sidebar:#0f2b26; --sidebar-text:#9fc2b8; --sidebar-active:#d99b2d;
            --danger:#c0362c; --success:#0d7d5e;
            --primary-soft:rgba(13,125,94,.10); --success-soft:rgba(13,125,94,.12);
            --danger-soft:rgba(192,54,44,.12); --warning:#a85a12; --warning-soft:rgba(168,90,18,.12);
            --shadow-sm:0 1px 2px rgba(32,41,31,.06); --shadow-md:0 8px 24px -8px rgba(32,41,31,.18);
            --shadow-lg:0 20px 45px -12px rgba(32,41,31,.30);
        }
        @media (prefers-color-scheme: dark){
            :root:not([data-theme="light"]){ --bg:#0b1512; --surface:#0f2b26; --surface-2:#122f29; --border:#1f4a41;
                   --text:#e7f1ec; --muted:#9fc2b8; --sidebar:#0a1f1b;
                   --primary:#1a9d76; --primary-2:#22b385;
                   --primary-soft:rgba(26,157,118,.18); --success-soft:rgba(26,157,118,.18);
                   --danger-soft:rgba(224,95,84,.18); --warning:#e0a63e; --warning-soft:rgba(224,166,62,.16);
                   --shadow-sm:0 1px 2px rgba(0,0,0,.3); --shadow-md:0 8px 24px -8px rgba(0,0,0,.5);
                   --shadow-lg:0 20px 45px -12px rgba(0,0,0,.6); }
        }
        :root[data-theme="dark"]{
            --bg:#0b1512; --surface:#0f2b26; --surface-2:#122f29; --border:#1f4a41;
            --text:#e7f1ec; --muted:#9fc2b8; --sidebar:#0a1f1b;
            --primary:#1a9d76; --primary-2:#22b385;
            --primary-soft:rgba(26,157,118,.18); --success-soft:rgba(26,157,118,.18);
            --danger-soft:rgba(224,95,84,.18); --warning:#e0a63e; --warning-soft:rgba(224,166,62,.16);
            --shadow-sm:0 1px 2px rgba(0,0,0,.3); --shadow-md:0 8px 24px -8px rgba(0,0,0,.5);
            --shadow-lg:0 20px 45px -12px rgba(0,0,0,.6);
        }
        :root[data-theme="light"]{
            --bg:#fbf8f1; --surface:#fffdf9; --surface-2:#f5efe2; --border:#eee3cf;
            --text:#20291f; --muted:#7d8b7a; --primary:#0d7d5e; --primary-2:#0a6a4f; --sidebar:#0f2b26;
            --primary-soft:rgba(13,125,94,.10); --success-soft:rgba(13,125,94,.12);
            --danger-soft:rgba(192,54,44,.12); --warning:#a85a12; --warning-soft:rgba(168,90,18,.12);
            --shadow-sm:0 1px 2px rgba(32,41,31,.06); --shadow-md:0 8px 24px -8px rgba(32,41,31,.18);
            --shadow-lg:0 20px 45px -12px rgba(32,41,31,.30);
        }
        *{ box-sizing:border-box; }
        body{ margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;
              background:var(--bg); color:var(--text); display:flex; min-height:100vh; }
        a{ color:inherit; text-decoration:none; }

        /* Sidebar */
        .sidebar{ width:250px; background:var(--sidebar); color:var(--sidebar-text);
                  flex-shrink:0; padding:1.25rem 0; position:sticky; top:0; height:100vh; overflow-y:auto; }
        .brand{ display:block; font-size:1.15rem; font-weight:700; color:#fff; padding:0 1.25rem 1.25rem;
                text-decoration:none; transition:color .12s; }
        .brand:hover{ color:var(--sidebar-active); }
        .brand small{ display:block; font-weight:400; font-size:.7rem; color:var(--muted); }
        .nav a{ display:flex; align-items:center; gap:.6rem; padding:.5rem 1.25rem;
                font-size:.88rem; color:var(--sidebar-text); border-left:3px solid transparent;
                border-radius:0 8px 8px 0; margin-inline-end:.5rem; transition:background .12s,color .12s; }
        .nav a:hover{ background:rgba(255,255,255,.06); color:#fff; }
        .nav a.active{ background:rgba(217,155,45,.20); color:#fff; border-left-color:var(--sidebar-active); font-weight:600; }
        [dir="rtl"] .nav a{ border-left:0; border-right:3px solid transparent; border-radius:8px 0 0 8px; }
        [dir="rtl"] .nav a.active{ border-right-color:var(--sidebar-active); }

        /* Top-level plain link (Dashboard — not grouped, matches the single-item convention) */
        .nav-toplink{ display:flex; align-items:center; gap:.55rem; margin:.15rem .6rem .4rem; padding:.55rem .65rem;
                      border-radius:8px; color:#cbd5e1; font-size:.86rem; font-weight:600; }
        .nav-toplink:hover{ background:rgba(255,255,255,.06); color:#fff; }
        .nav-toplink.active{ background:rgba(217,155,45,.20); color:#fff; }

        /* Sidebar quick-search */
        .nav-search{ display:flex; align-items:center; gap:.5rem; margin:0 .6rem .7rem; padding:.5rem .65rem;
                     background:rgba(255,255,255,.06); border:1px solid rgba(255,255,255,.1); border-radius:9px; }
        .nav-search i.fa-magnifying-glass{ color:#9fc2b8; font-size:.8rem; flex-shrink:0; }
        .nav-search input{ flex:1; min-width:0; background:none; border:0; padding:0; color:#fff; font-size:.83rem; }
        .nav-search input::placeholder{ color:#9fc2b8; }
        .nav-search input:focus{ outline:none; box-shadow:none; }
        .nav-search button{ background:none; border:0; color:#9fc2b8; cursor:pointer; padding:0; font-size:.78rem; flex-shrink:0; }
        .nav-search button:hover{ color:#fff; }
        .nav-no-results{ margin:0 .6rem .7rem; padding:.5rem .65rem; color:#9fc2b8; font-size:.8rem; text-align:center; }
        .nav-filtering .acc-group{ display:none; }
        .nav-filtering .acc-group.nav-match{ display:block; }
        .nav-filtering .nav a{ display:none; }
        .nav-filtering .nav a.nav-match{ display:flex; }
        .nav-filtering .acc-group.sub{ display:none; }
        .nav-filtering .acc-group.sub.nav-match{ display:block; }

        /* Accordion nav groups (2 levels: umbrella section > sub-group) */
        .acc-group{ margin:.15rem .6rem; }
        .acc-header{ width:100%; display:flex; align-items:center; justify-content:space-between; gap:.5rem;
                     background:none; border:0; cursor:pointer; text-align:start; color:#94a3b8;
                     padding:.5rem .65rem; border-radius:8px; font-family:inherit;
                     font-size:.68rem; text-transform:uppercase; letter-spacing:.08em; font-weight:600; }
        .acc-header:hover{ background:rgba(255,255,255,.06); color:#fff; }
        .acc-group.is-active > .acc-header{ color:#e2e8f0; background:rgba(217,155,45,.16); }
        .acc-title{ display:flex; align-items:center; gap:.55rem; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .acc-icon{ flex-shrink:0; font-size:.85rem; width:1.1em; text-align:center; }
        /* Per-section icon colour. The section headings are all the same muted
           grey, so with 12 of them the icon is the only thing that tells one
           block from another at a glance -- colour makes that work before the
           label is read. Matched on the icon class rather than a new attribute,
           so the markup does not change and a section the admin re-orders or
           renames keeps its colour.

           The sidebar is the same dark green in both themes, so one palette
           serves both. Hues are spaced apart and kept light enough to stay
           legible on it; the muted default still applies to anything not
           listed, including a custom section's own icon. */
        .acc-icon.fa-school            { color:#7dd3fc; }  /* academic    - sky   */
        .acc-icon.fa-clipboard-check   { color:#c4b5fd; }  /* exams       - violet*/
        .acc-icon.fa-book-open         { color:#fcd34d; }  /* teaching    - amber */
        .acc-icon.fa-users             { color:#f9a8d4; }  /* hr          - pink  */
        .acc-icon.fa-sack-dollar       { color:#86efac; }  /* finance     - green */
        .acc-icon.fa-boxes-stacked     { color:#fdba74; }  /* inventory   - orange*/
        .acc-icon.fa-hands-holding-child{ color:#5eead4; } /* services    - teal  */
        .acc-icon.fa-bullhorn          { color:#fca5a5; }  /* comms       - red   */
        .acc-icon.fa-chart-bar         { color:#a5b4fc; }  /* reports     - indigo*/
        .acc-icon.fa-print             { color:#d8b4fe; }  /* documents   - purple*/
        .acc-icon.fa-globe             { color:#67e8f9; }  /* website     - cyan  */
        .acc-icon.fa-gear              { color:#cbd5e1; }  /* system      - slate */
        .acc-icon.fa-house             { color:var(--sidebar-active); }  /* dashboard */
        /* Second-level icons are coloured too, but each one is tinted toward the
           hue of the section it sits in -- Finance's four sub-groups are all
           greens, Academic's are all blues. Colour then reinforces which block
           a row belongs to instead of competing with the level above it.

           The levels stay distinct without relying on colour: the section
           header is UPPERCASE with wide letter-spacing at 0.65rem indent, the
           sub-group is normal case at 1.65rem. These icons are also a size
           smaller and slightly transparent, so they read as the quieter of the
           two even where the hues are close.

           Listed after the section colours above so these win for the four
           icons that appear at both levels (print, chart-bar, globe,
           boxes-stacked). */
        .acc-icon.sub{ font-size:.78rem; opacity:.82; color:#7f9e94; }
        .acc-group.sub:hover .acc-icon.sub,
        .acc-group.sub.is-active > .acc-header .acc-icon.sub{ opacity:1; }

        /* Academic Affairs - blues */
        .acc-icon.sub.fa-chalkboard-user     { color:#93c5fd; }
        .acc-icon.sub.fa-user-graduate       { color:#7dd3fc; }
        .acc-icon.sub.fa-file-signature      { color:#a5c9f0; }
        .acc-icon.sub.fa-calendar-days       { color:#8ec5e8; }

        /* Examinations - violets */
        .acc-icon.sub.fa-file-pen            { color:#c4b5fd; }
        .acc-icon.sub.fa-laptop-file         { color:#b8a8f5; }
        .acc-icon.sub.fa-file-circle-question{ color:#cdbef8; }

        /* Teaching & Content - ambers */
        .acc-icon.sub.fa-book                { color:#fcd34d; }
        .acc-icon.sub.fa-house-laptop        { color:#f5c860; }
        .acc-icon.sub.fa-cloud-arrow-down    { color:#fbd97a; }

        /* Human Resource - pinks */
        .acc-icon.sub.fa-id-card-clip        { color:#f9a8d4; }
        .acc-icon.sub.fa-plane-departure     { color:#f4a3c4; }
        .acc-icon.sub.fa-money-check-dollar  { color:#f7b2d9; }

        /* Finance & store - greens */
        .acc-icon.sub.fa-money-bill-transfer { color:#86efac; }
        .acc-icon.sub.fa-book-bookmark       { color:#7ce0a6; }
        .acc-icon.sub.fa-wallet              { color:#95f0bb; }
        .acc-icon.sub.fa-couch               { color:#a7e8c0; }
        .acc-icon.sub.fa-boxes-stacked       { color:#fdba74; }

        /* Student Services - teals */
        .acc-icon.sub.fa-book-open-reader    { color:#5eead4; }
        .acc-icon.sub.fa-bus                 { color:#6ee7d7; }
        .acc-icon.sub.fa-bed                 { color:#7fdccb; }
        .acc-icon.sub.fa-face-smile          { color:#8ee6d3; }
        .acc-icon.sub.fa-user-group          { color:#6fd9c4; }

        /* Communication - reds */
        .acc-icon.sub.fa-newspaper           { color:#fca5a5; }
        .acc-icon.sub.fa-comments            { color:#f8b4b4; }
        .acc-icon.sub.fa-bell-concierge      { color:#f6a9a0; }

        /* Documents, reports, website */
        .acc-icon.sub.fa-id-card             { color:#d8b4fe; }
        .acc-icon.sub.fa-print               { color:#e0c2fb; }
        .acc-icon.sub.fa-chart-bar           { color:#a5b4fc; }
        .acc-icon.sub.fa-globe               { color:#67e8f9; }

        /* System - slates */
        .acc-icon.sub.fa-sliders             { color:#cbd5e1; }
        .acc-icon.sub.fa-user-shield         { color:#bcc9da; }
        .acc-icon.sub.fa-fingerprint         { color:#d5dde8; }
        .acc-caret{ flex-shrink:0; font-size:.7rem; line-height:1; transition:transform .2s ease; }
        [dir="rtl"] .acc-caret{ transform:rotate(180deg); }
        .acc-group.open > .acc-header .acc-caret{ transform:rotate(90deg); }
        .acc-panel{ max-height:0; overflow:hidden; opacity:0;
                    transition:max-height .28s ease, opacity .2s ease; }
        .acc-group.open > .acc-panel{ max-height:2400px; opacity:1; }

        /* Nested sub-group (level 2) — indented, quieter typography */
        .acc-group.sub{ margin:.05rem 0; }
        .acc-header.sub{ padding-inline-start:1.65rem; font-size:.76rem; text-transform:none;
                         letter-spacing:.01em; font-weight:600; }
        .acc-header.sub .acc-caret{ font-size:.62rem; }
        .acc-group.sub.is-active > .acc-header.sub{ color:#e2e8f0; background:rgba(217,155,45,.12); }
        .acc-group.sub .nav a{ padding-inline-start:2.35rem; }

        /* "Setup": a group's set-once links (masters, templates, rules) tucked under its daily work, collapsed. */
        .nav-setup-toggle{ width:calc(100% - .5rem); margin-inline-end:.5rem; display:flex; align-items:center; gap:.5rem; background:none; border:0;
                           cursor:pointer; text-align:start; color:#6f8f85; font-family:inherit; font-size:.66rem; font-weight:600;
                           text-transform:uppercase; letter-spacing:.07em; padding:.5rem 1.25rem; border-radius:0 8px 8px 0; }
        [dir="rtl"] .nav-setup-toggle{ border-radius:8px 0 0 8px; }
        .nav-setup-toggle:hover{ background:rgba(255,255,255,.05); color:#cfe3dc; }
        .nav-setup-toggle .fa-gear{ font-size:.7rem; }
        .nav-setup-n{ margin-inline-start:auto; font-size:.64rem; opacity:.7; }
        .nav-setup-toggle .acc-caret{ margin-inline-start:.3rem; }
        .nav-setup.open .nav-setup-toggle .acc-caret{ transform:rotate(90deg); }
        .nav-setup-body{ display:none; }
        .nav-setup.open .nav-setup-body{ display:block; }
        .acc-group.sub .nav-setup-toggle{ padding-inline-start:2.35rem; }
        /* While the sidebar search is filtering, a match inside Setup must show, and the toggle itself is noise. */
        .nav-filtering .nav-setup-toggle{ display:none; }
        .nav-filtering .nav-setup .nav-setup-body{ display:block; }

        /* Main */
        .main{ flex:1; display:flex; flex-direction:column; min-width:0; }
        .topbar{ background:linear-gradient(180deg, var(--surface) 0%, var(--surface-2) 100%);
                 border-bottom:1px solid var(--border); box-shadow:var(--shadow-sm);
                 padding:.75rem 1.5rem; display:flex; align-items:center; justify-content:space-between;
                 position:sticky; top:0; z-index:30; }
        .topbar .title{ font-size:1.15rem; font-weight:700; letter-spacing:-.01em;
                         padding-inline-start:.85rem; border-inline-start:3px solid var(--primary); }
        .content{ padding:1.5rem; flex:1; }
        .userbox{ display:flex; align-items:center; gap:.6rem; font-size:.85rem; color:var(--muted); }
        .userbox-divider{ width:1px; height:22px; background:var(--border); margin:0 .15rem; }
        .avatar{ width:32px; height:32px; border-radius:50%; flex-shrink:0; display:inline-flex;
                  align-items:center; justify-content:center; background:var(--primary); color:#fff;
                  font-size:.82rem; font-weight:700; box-shadow:var(--shadow-sm); }
        img.avatar{ object-fit:cover; }

        /* User menu (avatar dropdown: profile + logout) */
        .user-menu{ position:relative; }
        .userbox-name{ display:flex; align-items:center; gap:.55rem; color:var(--text); font-weight:600;
                        background:none; border:1px solid transparent; border-radius:9px; padding:.3rem .5rem .3rem .3rem;
                        cursor:pointer; font-size:.85rem; font-family:inherit; transition:background .12s,border-color .12s; }
        .userbox-name:hover{ background:var(--surface-2); border-color:var(--border); }
        .user-menu-caret{ font-size:.65rem; color:var(--muted); transition:transform .18s ease; }
        .user-menu.open .userbox-name{ background:var(--surface-2); border-color:var(--border); }
        .user-menu.open .user-menu-caret{ transform:rotate(180deg); }
        .user-menu-panel{ position:absolute; inset-inline-end:0; top:calc(100% + 8px); min-width:220px;
                           background:var(--surface); border:1px solid var(--border); border-radius:12px;
                           box-shadow:var(--shadow-lg); padding:.4rem; opacity:0; visibility:hidden;
                           transform:translateY(-6px); transition:opacity .16s ease,transform .16s ease,visibility .16s; z-index:60; }
        .user-menu.open .user-menu-panel{ opacity:1; visibility:visible; transform:translateY(0); }
        .user-menu-head{ display:flex; align-items:center; gap:.65rem; padding:.55rem .6rem .7rem; border-bottom:1px solid var(--border); margin-bottom:.35rem; }
        .user-menu-who{ min-width:0; display:flex; flex-direction:column; }
        .user-menu-who strong{ font-size:.85rem; color:var(--text); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .user-menu-who small{ font-size:.74rem; color:var(--muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .user-menu-item{ display:flex; align-items:center; gap:.65rem; width:100%; background:none; border:0;
                          color:var(--text); font-size:.85rem; font-family:inherit; text-align:start; cursor:pointer;
                          padding:.55rem .6rem; border-radius:8px; transition:background .12s,color .12s; }
        .user-menu-item i{ width:1.1em; text-align:center; color:var(--muted); }
        .user-menu-item:hover{ background:var(--primary-soft); color:var(--primary); }
        .user-menu-item:hover i{ color:var(--primary); }
        .user-menu-item-danger:hover{ background:var(--danger-soft); color:var(--danger); }
        .user-menu-item-danger:hover i{ color:var(--danger); }
        [dir="rtl"] .user-menu-panel{ inset-inline-end:auto; inset-inline-start:0; }

        /* Language dropdown (same shell as the user menu, narrower) */
        .lang-toggle{ display:flex; align-items:center; gap:.5rem; background:none; border:1px solid var(--border);
                      border-radius:9px; padding:.4rem .65rem; cursor:pointer; font-size:.8rem; font-family:inherit;
                      color:var(--text); font-weight:600; transition:background .12s,border-color .12s; }
        .lang-toggle:hover{ background:var(--surface-2); }
        .lang-toggle i.fa-globe{ color:var(--muted); font-size:.85rem; }
        .user-menu.open .lang-toggle{ background:var(--surface-2); }
        .lang-menu-panel{ min-width:150px; }
        .lang-menu-panel .user-menu-item{ justify-content:space-between; flex-direction:row-reverse; }
        .lang-menu-panel .user-menu-item i.fa-check{ opacity:0; color:var(--primary); width:auto; }
        .lang-menu-panel .user-menu-item.is-selected{ color:var(--primary); font-weight:600; }
        .lang-menu-panel .user-menu-item.is-selected i.fa-check{ opacity:1; }

        /* Components */
        .card{ background:var(--surface); border:1px solid var(--border); border-radius:14px; padding:1.25rem;
               box-shadow:var(--shadow-sm); }
        .card + .card{ margin-top:1rem; }
        /* Form and table width. Cards fill the content column: on a wide monitor a
           form constrained to a fixed pixel width left most of the screen empty,
           and the same fixed width overflowed a phone. Width is now the layout's
           job, not each view's, so the breakpoints below govern every page.
           .form-narrow / .form-wide stay available for a card that genuinely
           reads better constrained. */
        .card.form-narrow{ max-width:min(680px, 100%); }
        .card.form-wide{ max-width:min(1100px, 100%); }
        .card.form-full{ max-width:none; }
        .page-head{ display:flex; align-items:center; justify-content:space-between; margin-bottom:1.25rem; flex-wrap:wrap; gap:.6rem; }
        .page-head h1{ font-size:1.35rem; margin:0; letter-spacing:-.01em; }
        /* A page's own hand-written "Back" link, repositioned left of the
           heading (see esInjectBackButtons in the script below), inside a
           wrapper so page-head's own justify-content:space-between still
           puts existing action buttons (e.g. "+ Add") on the far right,
           untouched. */
        .page-head-title{ display:flex; align-items:center; gap:.7rem; min-width:0; }
        .es-back-btn{ display:inline-flex; align-items:center; gap:.4rem; background:none; border:1px solid var(--border);
                      color:var(--muted); border-radius:9px; padding:.45rem .55rem; font-size:.85rem; cursor:pointer;
                      flex-shrink:0; transition:border-color .12s,color .12s,background .12s; font-family:inherit; }
        .es-back-btn:hover{ border-color:var(--primary); color:var(--primary); background:var(--primary-soft); }
        [dir="rtl"] .es-back-btn i{ transform:scaleX(-1); }
        /* Data tables: a rounded, bordered "grid" that reads as one cohesive
           surface rather than bare rows (the un-styled defaults this
           replaced had no outer edge, a flat header seam against the card's
           rounded corners, and no visual rest state between rows). */
        /* table-layout:fixed divides the width evenly across the columns instead of
           letting content decide. With auto, one long column (an Actions cell full
           of buttons, a Bengali name) took several times the share of a short one --
           on /fees/masters, Actions got 431px while Fine got 139px. Fixed makes the
           grid regular; long values wrap or ellipsize rather than bullying the rest.
           Columns that must not be split evenly opt out with .col-fit (shrink to
           content) or .col-wide (double share). */
        table{ width:100%; border-collapse:separate; border-spacing:0; font-size:.88rem;
               border:1px solid var(--border); border-radius:12px; overflow:hidden;
               table-layout:fixed; }
        th,td{ text-align:start; padding:.75rem .85rem; border-bottom:1px solid var(--border); vertical-align:middle;
               overflow-wrap:anywhere; }
        /* Per-column escape hatches. Under a fixed layout these are real widths,
           not hints, so .col-fit reserves a small fixed size rather than the
           width:1% "shrink to content" trick, which only works under auto. */
        th.col-fit, td.col-fit{ width:110px; white-space:nowrap; }
        th.col-wide, td.col-wide{ width:22%; }
        th.col-sm, td.col-sm{ width:7%; }
        /* The Actions cell holds buttons, not text. Under table-layout:fixed a
           width is taken literally (width:1% really is 1%, not "shrink to fit" as
           it would be under auto), so this column needs a real reservation: enough
           for its buttons, capped so it cannot dominate a wide screen. A fixed
           layout reads widths from the first row, so it goes on the header cell.
           Nearly every table here ends with Actions, so target it positionally
           rather than editing 96 views. :has() is the only one in the codebase;
           where unsupported the header takes an even share -- the pre-existing
           behaviour, not a broken layout. */
        table:has(td.actions) thead th:last-child{ width:clamp(120px, 16%, 260px); }
        th{ font-size:.68rem; text-transform:uppercase; letter-spacing:.07em; color:var(--muted); font-weight:700;
            background:var(--surface-2); white-space:nowrap; }
        thead th:first-child{ border-start-start-radius:12px; }
        thead th:last-child{ border-start-end-radius:12px; }
        tr:last-child td{ border-bottom:0; }
        tbody tr:nth-child(even){ background:color-mix(in srgb, var(--surface-2) 40%, transparent); }
        tbody tr{ transition:background .12s; }
        tbody tr:hover{ background:var(--primary-soft); }
        .btn{ display:inline-flex; align-items:center; gap:.4rem; background:var(--primary); color:#fff; border:0; border-radius:9px;
              padding:.55rem 1rem; font-size:.88rem; font-weight:600; cursor:pointer;
              box-shadow:var(--shadow-sm); transition:background .15s,box-shadow .15s,transform .1s; }
        .btn:hover{ background:var(--primary-2); box-shadow:var(--shadow-md); }
        .btn:active{ transform:translateY(1px); }
        .btn-sm{ padding:.35rem .7rem; font-size:.8rem; }
        .btn-ghost{ background:transparent; border:1px solid var(--border); color:var(--text); box-shadow:none; }
        .btn-ghost:hover{ border-color:var(--primary); color:var(--primary); background:var(--primary-soft); box-shadow:none; }
        .btn-danger{ background:var(--danger); }
        .btn-danger:hover{ background:#b91c1c; }
        label{ display:block; font-size:.82rem; color:var(--muted); margin:.9rem 0 .35rem; }
        input,select,textarea{ width:100%; padding:.55rem .7rem; border:1px solid var(--border);
              border-radius:9px; background:var(--surface-2); color:var(--text); font-size:.9rem;
              transition:border-color .12s,box-shadow .12s; }
        input:focus,select:focus,textarea:focus{ outline:none; border-color:var(--primary); box-shadow:0 0 0 3px var(--primary-soft); }
        .grid{ display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:.75rem 1rem; }
        .actions{ display:flex; gap:.5rem; flex-wrap:wrap; align-items:center; }
        .alert{ padding:.7rem 1rem; border-radius:9px; margin-bottom:1rem; font-size:.88rem; }
        .alert-success{ background:var(--success-soft); color:var(--success); border:1px solid var(--success-soft); }
        .alert-danger{ background:var(--danger-soft); color:var(--danger); border:1px solid var(--danger-soft); }
        .badge{ font-size:.7rem; padding:.25rem .6rem; border-radius:20px; background:var(--surface-2); border:1px solid var(--border);
                display:inline-flex; align-items:center; gap:.35rem; font-weight:600; }
        .empty{ text-align:center; color:var(--muted); padding:2rem; }
        .stat-grid{ display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:1rem; }
        .stat{ background:var(--surface); border:1px solid var(--border); border-radius:14px; padding:1.1rem 1.25rem;
               box-shadow:var(--shadow-sm); transition:box-shadow .15s,transform .12s; }
        .stat:hover{ box-shadow:var(--shadow-md); transform:translateY(-1px); }
        .stat .n{ font-size:1.8rem; font-weight:800; letter-spacing:-.01em; font-variant-numeric:tabular-nums; }
        .stat .l{ font-size:.8rem; color:var(--muted); }

        /* Theme toggle */
        .theme-toggle{ background:none; border:1px solid var(--border); color:var(--text); border-radius:8px;
                       width:34px; height:34px; display:inline-flex; align-items:center; justify-content:center;
                       cursor:pointer; font-size:1rem; flex-shrink:0; transition:border-color .12s,color .12s; }
        .theme-toggle:hover{ border-color:var(--primary); color:var(--primary); }

        /* Notification bell + dropdown */
        .notif-bell{ position:relative; }
        .notif-badge{ position:absolute; top:-4px; inset-inline-end:-4px; min-width:16px; height:16px; padding:0 3px;
                      border-radius:8px; background:var(--danger); color:#fff; font-size:.62rem; font-weight:700;
                      line-height:16px; text-align:center; }
        .notif-panel{ min-width:320px; max-width:min(380px,88vw); padding:0; overflow:hidden; }
        .notif-panel-head{ display:flex; align-items:center; justify-content:space-between; padding:.7rem .9rem;
                            border-bottom:1px solid var(--border); font-size:.88rem; }
        .notif-mark-all{ background:none; border:0; color:var(--primary); font-size:.76rem; font-weight:600; cursor:pointer; padding:0; }
        .notif-mark-all:hover{ text-decoration:underline; }
        .notif-list{ max-height:360px; overflow-y:auto; }
        .notif-item{ display:flex; gap:.65rem; width:100%; text-align:start; background:none; border:0;
                     border-bottom:1px solid var(--border); padding:.7rem .9rem; cursor:pointer; font-family:inherit; }
        .notif-item:last-child{ border-bottom:0; }
        .notif-item:hover{ background:var(--surface-2); }
        .notif-item.is-unread{ background:var(--primary-soft); }
        .notif-item .notif-icon{ width:32px; height:32px; border-radius:50%; flex-shrink:0; display:inline-flex;
                                  align-items:center; justify-content:center; background:var(--surface-2); color:var(--primary); font-size:.85rem; }
        .notif-item.is-unread .notif-icon{ background:var(--primary); color:#fff; }
        .notif-item .notif-body{ min-width:0; flex:1; }
        .notif-item .notif-title{ font-size:.85rem; font-weight:600; color:var(--text); }
        .notif-item .notif-sub{ font-size:.78rem; color:var(--muted); margin-top:.1rem; }
        .notif-item .notif-time{ font-size:.7rem; color:var(--muted); margin-top:.2rem; }

        /* Toast notifications */
        .toast-stack{ position:fixed; top:18px; inset-inline-end:18px; z-index:999; display:flex;
                      flex-direction:column; gap:10px; width:min(360px,90vw); }
        .toast{ display:flex; gap:11px; align-items:flex-start; background:var(--surface); border:1px solid var(--border);
                border-radius:12px; padding:13px 14px; box-shadow:var(--shadow-lg);
                transform:translateX(120%); opacity:0; transition:transform .35s cubic-bezier(.32,.9,.35,1.15),opacity .3s ease; }
        [dir="rtl"] .toast{ transform:translateX(-120%); }
        .toast.show{ transform:translateX(0); opacity:1; }
        .toast-icon{ width:26px; height:26px; border-radius:50%; flex-shrink:0; display:flex; align-items:center;
                     justify-content:center; font-size:.8rem; font-weight:800; }
        .toast-success .toast-icon{ background:var(--success-soft); color:var(--success); }
        .toast-error .toast-icon{ background:var(--danger-soft); color:var(--danger); }
        .toast-body{ flex:1; min-width:0; }
        .toast-title{ font-size:.84rem; font-weight:700; margin-bottom:1px; color:var(--text); }
        .toast-msg{ font-size:.79rem; color:var(--muted); line-height:1.4; }
        .toast-close{ background:none; border:0; color:var(--muted); cursor:pointer; font-size:1.1rem; line-height:1;
                      padding:2px; flex-shrink:0; }
        .toast-close:hover{ color:var(--text); }
        .toast-bar{ height:2.5px; border-radius:2px; background:var(--border); margin-top:8px; overflow:hidden; }
        .toast-bar i{ display:block; height:100%; width:100%; transform-origin:left; animation:esToastShrink 5s linear forwards; }
        .toast-success .toast-bar i{ background:var(--success); }
        .toast-error .toast-bar i{ background:var(--danger); }
        @keyframes esToastShrink{ from{ transform:scaleX(1); } to{ transform:scaleX(0); } }
        @media (prefers-reduced-motion: reduce){ .toast{ transition:none; } .toast-bar i{ animation:none; } }
        @media (max-width:480px){ .toast-stack{ inset-inline:12px; top:12px; width:auto; } }

        /* Turbo Drive navigation progress bar — themed to the app's primary
           colour instead of Turbo's default blue, and given a glow so it
           reads clearly against both the light and dark topbar background.
           Without this it is barely visible against --surface, so a click
           looked unresponsive until the whole page swapped in. */
        .turbo-progress-bar{ height:2.5px; background-color:var(--primary); box-shadow:0 0 6px var(--primary); }

        /* Main content fade: gives the swapped-in page a soft entrance
           instead of popping in instantly, so a Turbo navigation reads as a
           transition rather than a jarring content swap. Kept short enough
           to never feel like a delay, and skipped entirely for users who
           asked for reduced motion. */
        .content{ animation:esContentIn .16s ease-out; }
        @keyframes esContentIn{ from{ opacity:0; transform:translateY(4px); } to{ opacity:1; transform:none; } }
        @media (prefers-reduced-motion: reduce){ .content{ animation:none; } }

        /* Mobile menu controls (hidden on desktop) */
        .hamburger{ display:none; background:none; border:0; color:var(--text); font-size:1.5rem;
                    line-height:1; cursor:pointer; padding:.25rem .5rem; margin-inline-end:.5rem; }
        .sidebar-overlay{ display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:40; }
        .topbar-left{ display:flex; align-items:center; min-width:0; }

        /* ===== Responsive ===== */
        @media (max-width: 900px){
            .sidebar{ position:fixed; inset-block:0; inset-inline-start:0; height:100vh; z-index:50;
                      transform:translateX(-100%); transition:transform .25s ease; }
            [dir="rtl"] .sidebar{ transform:translateX(100%); }
            body.nav-open .sidebar{ transform:none; }
            body.nav-open .sidebar-overlay{ display:block; }
            .hamburger{ display:inline-block; }
            .content{ padding:1rem; }
            .topbar{ padding:.6rem .8rem; gap:.5rem; }
            .topbar .title{ font-size:1rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
            .userbox{ gap:.5rem; }
            .userbox-name span:not(.avatar), .user-menu-caret{ display:none; } /* hide username text/caret, keep avatar */
            .userbox-divider{ display:none; }
            .lang-toggle span{ display:none; }               /* icon-only language picker */
            .lang-toggle .user-menu-caret{ display:none; }
            .card{ overflow-x:auto; -webkit-overflow-scrolling:touch; }   /* wide tables scroll (with momentum) inside the card */
            .page-head{ flex-wrap:wrap; gap:.6rem; }
            .page-head h1{ font-size:1.2rem; }
            /* On a phone the card scrolls horizontally, so there is no fixed width
               to divide up: go back to sizing columns by content (the even split
               that suits a desktop would crush 7 columns into ~74px each and wrap
               every cell into a tall stack). The table grows as wide as its content
               needs and the user swipes. */
            table{ min-width:520px; width:max-content; table-layout:auto; }
            th,td{ padding:.55rem .5rem; }                /* a touch tighter to fit more per screen */
            /* iOS Safari auto-zooms when a focused input's font is under 16px and
               then leaves the page awkwardly enlarged — keep form fields at 16px. */
            input,select,textarea{ font-size:16px; }
            .btn{ min-height:40px; }                      /* comfortable tap target */
            .acc-header, .nav a, .nav-toplink{ padding-top:.6rem; padding-bottom:.6rem; }  /* bigger touch rows */
        }
        @media (max-width: 480px){
            .stat .n{ font-size:1.5rem; }
            .btn{ padding:.5rem .8rem; }
            .stat-grid{ grid-template-columns:repeat(auto-fit,minmax(140px,1fr)); }  /* two-up stat tiles on phones */
        }

        /* ===== Phone shell (QA M-12) =====
           The header must show the page title, "Staff Portal" must not wrap, and every
           control is at least 44px to tap. Additive to the rules above. */
        .theme-toggle[hidden]{ display:none; }   /* the author display rule above would otherwise beat [hidden] */
        .staff-portal-link{ white-space:nowrap; display:inline-flex; align-items:center; gap:.4rem; flex-shrink:0; }
        .user-menu-item.only-phone{ display:none; }
        .logout-overlay{ position:fixed; inset:0; z-index:300; display:none; flex-direction:column; align-items:center; justify-content:center;
                         gap:.8rem; background:rgba(15,23,20,.6); color:#fff; font-weight:600; backdrop-filter:blur(2px); }
        body.is-logging-out .logout-overlay{ display:flex; }
        .logout-overlay i{ font-size:1.8rem; }
        @media (max-width: 900px){
            .topbar-left{ flex:1 1 0; min-width:0; }
            .topbar .title{ flex:1 1 auto; min-width:0; padding-inline-start:.6rem; border-inline-start-width:2px; }
            .userbox{ flex:0 0 auto; }
            .hamburger, .theme-toggle, .lang-toggle, .userbox-name{ min-width:44px; min-height:44px; justify-content:center; }
            .hamburger{ padding:.25rem; margin-inline-end:.25rem; }
            .staff-portal-link{ min-height:44px; min-width:44px; justify-content:center; padding:0 .6rem; }
            .staff-portal-link .sp-label{ display:none; }
            .btn, .btn-sm{ min-height:44px; }
            input:not([type="checkbox"]):not([type="radio"]), select, textarea{ min-height:44px; }
            .nav a, .nav-toplink, .acc-header, .nav-search input{ min-height:44px; }
            .notif-mark-all{ min-height:44px; padding:0 .5rem; }
            .user-menu-item{ min-height:44px; }
        }
        @media (max-width: 600px){
            /* Theme + language move into the avatar menu so the title keeps its room. */
            #themeToggle, #langMenu{ display:none; }
            .user-menu-item.only-phone{ display:flex; }
            .user-menu-panel{ min-width:min(260px, 86vw); }
        }
    </style>
    {{-- Icon rail styles live in <head> so a collapsed menu paints collapsed (see partials/rail-style.blade.php). --}}
    @include('partials.rail-style')
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    {{-- Tailwind utilities, loaded AFTER the inline design system above so the
         mobile-responsive utility classes win same-specificity conflicts. --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-page-title="@yield('title', 'Dashboard')" data-back-label="{{ __('ui.back') }}"
      data-ui="{{ json_encode(['search' => __('kit.search_ph'), 'none' => __('kit.no_results'), 'choose' => __('kit.choose'), 'more' => __('kit.keep_typing'), 'remove' => __('kit.remove'), 'cancel' => __('ui.cancel'), 'confirm' => __('kit.confirm_title'), 'confirm_ok' => __('ui.confirm'), 'sure' => __('kit.sure')], JSON_UNESCAPED_UNICODE) }}"
      data-edit-label="{{ __('ui.edit') }}" data-delete-label="{{ __('ui.delete') }}" data-actions-label="{{ __('ui.actions') }}"
      data-user-photo-url="{{ auth()->user()->photoUrl() }}" data-user-initial="{{ \App\Support\School::initial(auth()->user()->name) }}">
    {{--
        Sidebar structure (which routes/links exist under which sub-group,
        and which sub-groups belong to which of the 10 umbrella sections) now
        lives in App\Support\SidebarNav — a plain PHP service, not inline here
        — so the Sidebar Manager (Settings → Sidebar Manager) can read the
        same structure to offer reordering. This view only asks for the
        DISPLAY order (custom if set, else the built-in default) and renders
        it; it never invents or alters any route.
    --}}
    @php($sidebarNav = app(\App\Support\SidebarNav::class))
    @php($navSections = $sidebarNav->orderedSections())
    {{-- Pinned pages (favourites): read from the same SidebarNav instance, so the menu is only built once per page. --}}
    @php($__menuPins = app()->makeWith(\App\Support\MenuPins::class, ['nav' => $sidebarNav]))
    @php($__pinned = $__menuPins->pinned())
    @php($__pinCurrent = $__menuPins->current())
    {{--
        data-turbo-permanent (id="esSidebar"): Turbo Drive matches elements by
        this id across navigations and keeps this exact DOM node instead of
        replacing it, so the sidebar never flashes/rebuilds/re-executes its
        listeners on a page change — only <main class="content"> (below,
        NOT permanent) is swapped for the new page's content. Every page
        using this layout renders an identical sidebar with the same id, so
        the match always succeeds.
    --}}
    <aside class="sidebar" id="esSidebar" data-turbo-permanent>
        {{-- The school's own name, not a hardcoded one: it is what the printed
             documents already carry, so a school that renames itself does not
             keep seeing the old name here. Links to the dashboard, which is
             what people expect of a sidebar's brand. --}}
        <div class="brand-row">
            <a href="{{ route('dashboard') }}" class="brand">
                {{ \App\Support\School::name() }}
                <small>{{ optional(\Modules\Foundation\Models\AcademicYear::current())->title }}</small>
            </a>
            {{-- Desktop only: collapse the sidebar to an icon rail (or expand it again). Driven by partials/rail.blade.php. --}}
            <button type="button" class="rail-toggle" id="esRailToggle" aria-pressed="false" title="{{ __('rl.collapse') }}" aria-label="{{ __('rl.collapse') }}">
                <i class="fa-solid fa-angles-left rail-ic-collapse" aria-hidden="true"></i><i class="fa-solid fa-angles-right rail-ic-expand" aria-hidden="true"></i>
            </button>
        </div>
        <a href="{{ route('dashboard') }}" class="nav-toplink {{ request()->routeIs('dashboard') ? 'active' : '' }}">
            <i class="acc-icon fa-solid fa-house" aria-hidden="true"></i>{{ __('ui.dashboard') }}
        </a>
        <div class="nav-search">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="text" id="navSearch" placeholder="{{ __('ui.search_menu') }}" autocomplete="off">
            <button type="button" id="navSearchClear" hidden aria-label="{{ __('ui.clear') }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div id="navNoResults" class="nav-no-results" hidden>{{ __('ui.no_menu_matches') }}</div>
        @include('partials.sidebar-pins', ['pins' => $__pinned])
        @foreach($navSections as $section)
            @continue(empty($section['groups']))
            @continue($sidebarNav->isHiddenForCurrentUser($section['key']))
            @php($__subgroups = $sidebarNav->renderableSubgroups($section))
            @continue($__subgroups->isEmpty())
            @php($__sectionActive = $__subgroups->contains(fn ($g) => collect($g['links'])->contains(fn ($l) => !empty($l[3] ?? false))))
            <div class="acc-group {{ $__sectionActive ? 'is-active open' : '' }}" data-group="{{ $section['label'] }}">
                <button type="button" class="acc-header" aria-expanded="{{ $__sectionActive ? 'true' : 'false' }}">
                    <span class="acc-title">@if(str_starts_with($section['icon'], 'fa-'))<i class="acc-icon {{ $section['icon'] }}" aria-hidden="true"></i>@else<span class="acc-icon" aria-hidden="true">{{ $section['icon'] }}</span>@endif{{ $section['label'] }}</span>
                    <i class="acc-caret fa-solid fa-chevron-right" aria-hidden="true"></i>
                </button>
                <div class="acc-panel" data-title="{{ $section['label'] }}">
                    @if($__subgroups->count() > 1)
                        @foreach($__subgroups as $sub)
                            @php($__subActive = collect($sub['links'])->contains(fn ($l) => !empty($l[3] ?? false)))
                            <div class="acc-group sub {{ $__subActive ? 'is-active open' : '' }}" data-group="{{ $section['label'] }}::{{ $sub['key'] }}">
                                <button type="button" class="acc-header sub" aria-expanded="{{ $__subActive ? 'true' : 'false' }}">
                                    <span class="acc-title">@if(!empty($sub['icon']))<i class="acc-icon sub {{ $sub['icon'] }}" aria-hidden="true"></i>@endif{{ $sub['label'] }}</span>
                                    <i class="acc-caret fa-solid fa-chevron-right" aria-hidden="true"></i>
                                </button>
                                <nav class="nav acc-panel">
                                    @include('partials.sidebar-links', ['links' => $sub['links'], 'setupFrom' => $sub['setup_from'] ?? null])
                                </nav>
                            </div>
                        @endforeach
                    @else
                        <nav class="nav">
                            @include('partials.sidebar-links', ['links' => $__subgroups[0]['links'], 'setupFrom' => $__subgroups[0]['setup_from'] ?? null])
                        </nav>
                    @endif
                </div>
            </div>
        @endforeach
    </aside>
    <div class="sidebar-overlay" onclick="document.body.classList.remove('nav-open')"></div>
    {{-- Shown the moment "Log out" is pressed (QA L-2: signing out gave no feedback for a few seconds). --}}
    <div class="logout-overlay" role="status" aria-live="polite"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>{{ __('a11.signing_out') }}</span></div>

    <div class="main">
        {{--
            data-turbo-permanent (id="esTopbar"): kept across navigations like
            the sidebar above, so the notification bell / theme toggle / user
            menu never rebuild. The one part of the topbar that legitimately
            differs per page — the title — can't live inside a permanent
            element and still update, so it's synced from `document.title`
            (which Turbo already updates from each page's own <title> tag) by
            the small script further down, instead of being re-rendered here.
        --}}
        <header class="topbar" id="esTopbar" data-turbo-permanent>
            <div class="topbar-left">
                <button class="hamburger" aria-label="Menu" onclick="document.body.classList.toggle('nav-open')"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>
                <div class="title" id="esPageTitle">@yield('title', 'Dashboard')</div>
                {{-- Pin / unpin this page. Shown only on pages that are in the menu; driven by partials/pins.blade.php. --}}
                <button type="button" class="pin-star" id="esPinBtn" hidden aria-pressed="false" title="{{ __('pn.pin') }}" aria-label="{{ __('pn.pin') }}"><i class="fa-regular fa-star" aria-hidden="true"></i></button>
            </div>
            <div class="userbox">
                @include('partials.global-search-trigger')
                <div class="user-menu" id="notifMenu">
                    <button type="button" class="theme-toggle notif-bell" id="notifMenuToggle" aria-haspopup="true" aria-expanded="false" aria-label="{{ __('ui.notifications') }}" title="{{ __('ui.notifications') }}">
                        <i class="fa-solid fa-bell" aria-hidden="true"></i>
                        <span class="notif-badge" id="notifBadge" hidden>0</span>
                    </button>
                    <div class="user-menu-panel notif-panel" id="notifMenuPanel">
                        <div class="notif-panel-head">
                            <strong>{{ __('ui.notifications') }}</strong>
                            <button type="button" id="notifMarkAllRead" class="notif-mark-all">{{ __('ui.mark_all_read') }}</button>
                        </div>
                        <div class="notif-list" id="notifList">
                            <div class="es-picker-empty">{{ __('ui.no_notifications') }}</div>
                        </div>
                    </div>
                </div>
                <button type="button" class="theme-toggle" id="pushToggle" hidden aria-label="{{ __('ui.enable_push') }}" title="{{ __('ui.enable_push') }}"><i class="fa-solid fa-bell-slash" aria-hidden="true"></i></button>
                <button type="button" class="theme-toggle" id="themeToggle" aria-label="{{ __('ui.toggle_theme') }}" title="{{ __('ui.toggle_theme') }}"><i class="fa-solid fa-moon" aria-hidden="true"></i></button>
                @php($__locales = config('locales.available'))
                @php($__current = $__locales[app()->getLocale()] ?? reset($__locales))
                <div class="user-menu" id="langMenu">
                    <button type="button" class="lang-toggle" id="langMenuToggle" aria-haspopup="true" aria-expanded="false" title="{{ __('ui.language') }}">
                        <i class="fa-solid fa-globe" aria-hidden="true"></i>
                        <span>{{ $__current['native'] }}</span>
                        <i class="fa-solid fa-chevron-down user-menu-caret" aria-hidden="true"></i>
                    </button>
                    <div class="user-menu-panel lang-menu-panel" id="langMenuPanel">
                        @foreach($__locales as $code => $lang)
                            <a href="{{ url('locale') }}/{{ $code }}" class="user-menu-item {{ app()->getLocale() === $code ? 'is-selected' : '' }}">
                                <i class="fa-solid fa-check" aria-hidden="true"></i>
                                <span>{{ $lang['native'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
                @if(\Modules\HumanResource\Models\Staff::where('user_id', auth()->id())->exists())
                    <a href="{{ route('staffportal.dashboard') }}" title="{{ __('ui.staff_portal') }}" aria-label="{{ __('ui.staff_portal') }}" class="btn btn-ghost btn-sm staff-portal-link"><i class="fa-solid fa-id-badge" aria-hidden="true"></i><span class="sp-label">{{ __('ui.staff_portal') }}</span></a>
                @endif
                <div class="userbox-divider"></div>
                @php($__photoUrl = auth()->user()->photoUrl())
                <div class="user-menu" id="userMenu">
                    <button type="button" class="userbox-name" id="userMenuToggle" aria-haspopup="true" aria-expanded="false">
                        @if($__photoUrl)
                            <img class="avatar es-topbar-avatar" src="{{ $__photoUrl }}" alt="">
                        @else
                            <span class="avatar es-topbar-avatar">{{ \App\Support\School::initial(auth()->user()->name) }}</span>
                        @endif
                        <span>{{ auth()->user()->name }}</span>
                        <i class="fa-solid fa-chevron-down user-menu-caret" aria-hidden="true"></i>
                    </button>
                    <div class="user-menu-panel" id="userMenuPanel">
                        <div class="user-menu-head">
                            @if($__photoUrl)
                                <img class="avatar es-topbar-avatar" src="{{ $__photoUrl }}" alt="">
                            @else
                                <span class="avatar es-topbar-avatar">{{ \App\Support\School::initial(auth()->user()->name) }}</span>
                            @endif
                            <div class="user-menu-who">
                                <strong>{{ auth()->user()->name }}</strong>
                                <small>{{ auth()->user()->email ?? auth()->user()->phone }}</small>
                            </div>
                        </div>
                        <a href="{{ route('profile.edit') }}" class="user-menu-item"><i class="fa-solid fa-user" aria-hidden="true"></i>{{ __('ui.my_profile') }}</a>
                        {{-- Phones: theme + language live here (the topbar has no room for them). --}}
                        <button type="button" class="user-menu-item only-phone" onclick="document.getElementById('themeToggle').click()"><i class="fa-solid fa-circle-half-stroke" aria-hidden="true"></i>{{ __('ui.toggle_theme') }}</button>
                        @foreach($__locales as $__code => $__lang)
                            <a href="{{ url('locale') }}/{{ $__code }}" class="user-menu-item only-phone {{ app()->getLocale() === $__code ? 'is-selected' : '' }}"><i class="fa-solid {{ app()->getLocale() === $__code ? 'fa-check' : 'fa-globe' }}" aria-hidden="true"></i>{{ $__lang['native'] }}</a>
                        @endforeach
                        {{-- data-turbo="false": a full page load, so the login page starts from a clean document (QA L-1)
                             and the next person to sign in never inherits this one's permanent topbar. --}}
                        <form method="POST" action="{{ route('logout') }}" data-turbo="false" data-logout>@csrf
                            <button type="submit" class="user-menu-item user-menu-item-danger"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>{{ __('ui.log_out') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>
        <main class="content"{!! $__pinCurrent ? ' data-pin-key="'.e($__pinCurrent['key']).'"' : '' !!}>
            @include('partials.toast-stack')
            @yield('content')
        </main>
    </div>

    {{-- Top-bar search overlay (students, staff, menu pages) — see partials/global-search.blade.php. --}}
    @include('partials.global-search')

    {{-- Pinned pages: star, sidebar block, dashboard chips, More list — see partials/pins.blade.php. --}}
    @include('partials.pins', ['pins' => $__pinned])

    {{-- Desktop icon rail: sidebar collapsed to icons with a flyout per section — see partials/rail.blade.php. --}}
    @include('partials.rail')

    {{-- Phone navigation: bottom tab bar + the "More" page, instead of a drawer — see partials/mobile-tabbar.blade.php. --}}
    @include('partials.mobile-tabbar')

    {{--
        data-turbo-permanent (id="esChrome"): this whole script block runs
        ONCE, on the very first page load, exactly like before Turbo Drive was
        added. Every element it binds listeners to (sidebar, topbar, its
        dropdowns) is ALSO data-turbo-permanent, so those nodes are never
        destroyed/recreated by a later navigation — which means the listeners
        bound here keep working forever and must NOT be re-attached on every
        page (that would stack up duplicate handlers, e.g. one extra fetch()
        per navigation on the notification poller). Per-page concerns that
        genuinely need to run again after each Turbo navigation (title sync,
        closing an open dropdown, wiring up EsPicker widgets in the freshly
        swapped content) are handled separately, at the bottom, via a
        turbo:load listener instead of living in this one-time block.
    --}}
    <script id="esChrome" data-turbo-permanent>
        // Close the mobile drawer after tapping a nav link.
        document.querySelectorAll('.sidebar .nav a, .sidebar .nav-toplink').forEach(function (a) {
            a.addEventListener('click', function () { document.body.classList.remove('nav-open'); });
        });

        // Accordion nav groups — exactly one open at a time PER LEVEL (top-level
        // umbrellas among themselves, and each umbrella's own nested sub-groups
        // among themselves). Opening one always closes its siblings. The group
        // that contains the current page (server-rendered `is-active`) always
        // wins as the open one on page load, regardless of any stored
        // preference from a previous visit — that's what keeps the menu
        // "stuck" on wherever you actually are.
        (function () {
            var LS_PREFIX = 'esnav:';

            function directHeader(group) {
                for (var i = 0; i < group.children.length; i++) {
                    if (group.children[i].classList.contains('acc-header')) return group.children[i];
                }
                return null;
            }

            function siblingGroups(container) {
                return Array.prototype.filter.call(container.children, function (el) {
                    return el.classList && el.classList.contains('acc-group');
                });
            }

            function setOpen(group, open) {
                group.classList.toggle('open', open);
                var header = directHeader(group);
                if (header) header.setAttribute('aria-expanded', open ? 'true' : 'false');
            }

            function setupContainer(container, storageKey) {
                var groups = siblingGroups(container);
                if (!groups.length) return;

                var activeGroup = null;
                for (var i = 0; i < groups.length; i++) {
                    if (groups[i].classList.contains('is-active')) { activeGroup = groups[i]; break; }
                }

                var storedLabel = null;
                try { storedLabel = localStorage.getItem(storageKey); } catch (e) {}

                var toOpen = activeGroup;
                if (!toOpen && storedLabel) {
                    for (var j = 0; j < groups.length; j++) {
                        if (groups[j].getAttribute('data-group') === storedLabel) { toOpen = groups[j]; break; }
                    }
                }

                groups.forEach(function (g) { setOpen(g, g === toOpen); });

                groups.forEach(function (g) {
                    var header = directHeader(g);
                    if (!header) return;
                    header.addEventListener('click', function () {
                        var willOpen = !g.classList.contains('open');
                        groups.forEach(function (sib) { setOpen(sib, willOpen && sib === g); });
                        try { localStorage.setItem(storageKey, willOpen ? (g.getAttribute('data-group') || '') : ''); } catch (e) {}
                    });
                });
            }

            var sidebar = document.querySelector('.sidebar');
            if (sidebar) setupContainer(sidebar, LS_PREFIX + 'top');

            document.querySelectorAll('.sidebar > .acc-group').forEach(function (section) {
                var panel = section.querySelector(':scope > .acc-panel');
                if (panel && panel.querySelector(':scope > .acc-group.sub')) {
                    setupContainer(panel, LS_PREFIX + 'sub:' + (section.getAttribute('data-group') || ''));
                }
            });
        })();

        // Sidebar quick-search: filters nav links by text, top-level sections
        // stay collapsed/expanded per the accordion logic above until a
        // search term is typed, at which point matching groups force-open
        // and non-matching links/groups hide (via the .nav-filtering rules).
        (function () {
            var input = document.getElementById('navSearch');
            var clearBtn = document.getElementById('navSearchClear');
            var noResults = document.getElementById('navNoResults');
            var sidebar = document.querySelector('.sidebar');
            if (!input || !sidebar) return;

            var topGroups = Array.prototype.slice.call(sidebar.querySelectorAll(':scope > .acc-group'));

            function clearFilter() {
                sidebar.classList.remove('nav-filtering');
                sidebar.querySelectorAll('.nav-match').forEach(function (el) { el.classList.remove('nav-match'); });
                noResults.hidden = true;
                clearBtn.hidden = true;
            }

            function applyFilter(term) {
                term = term.trim().toLowerCase();
                if (!term) { clearFilter(); return; }

                clearBtn.hidden = false;
                sidebar.classList.add('nav-filtering');

                var anyMatch = false;
                topGroups.forEach(function (section) {
                    var sectionHasMatch = false;
                    var links = section.querySelectorAll('.nav a');
                    links.forEach(function (a) {
                        // data-keywords carries the label in every locale, so a
                        // Bengali term finds a link while the interface is in
                        // English and vice versa.
                        var hay = (a.getAttribute('data-keywords') || '') + ' ' + a.textContent;
                        var isMatch = hay.toLowerCase().indexOf(term) !== -1;
                        a.classList.toggle('nav-match', isMatch);
                        if (isMatch) sectionHasMatch = true;
                    });
                    section.querySelectorAll(':scope .acc-group.sub').forEach(function (sub) {
                        var subHasMatch = sub.querySelectorAll('.nav a.nav-match').length > 0;
                        sub.classList.toggle('nav-match', subHasMatch);
                    });
                    section.classList.toggle('nav-match', sectionHasMatch);
                    if (sectionHasMatch) anyMatch = true;
                });

                noResults.hidden = anyMatch;
            }

            input.addEventListener('input', function () { applyFilter(input.value); });
            clearBtn.addEventListener('click', function () {
                input.value = '';
                clearFilter();
                input.focus();
            });
        })();

        // Light/dark theme toggle, persisted per-browser.
        (function () {
            var root = document.documentElement;
            var btn = document.getElementById('themeToggle');
            if (!btn) return;
            var KEY = 'es-theme';
            var saved = null;
            try { saved = localStorage.getItem(KEY); } catch (e) {}
            if (saved === 'dark' || saved === 'light') { root.setAttribute('data-theme', saved); }

            function sync() {
                var isDark = root.getAttribute('data-theme') === 'dark'
                    || (!root.hasAttribute('data-theme') && window.matchMedia('(prefers-color-scheme: dark)').matches);
                btn.innerHTML = isDark
                    ? '<i class="fa-solid fa-sun" aria-hidden="true"></i>'
                    : '<i class="fa-solid fa-moon" aria-hidden="true"></i>';
            }
            sync();

            btn.addEventListener('click', function () {
                var current = root.getAttribute('data-theme')
                    || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
                var next = current === 'dark' ? 'light' : 'dark';
                root.setAttribute('data-theme', next);
                try { localStorage.setItem(KEY, next); } catch (e) {}
                sync();
            });
        })();

        // Push-notification opt-in: shows a bell/bell-slash toggle only when
        // the browser actually supports it (Web Push + service workers), and
        // only once the VAPID public key is available (set below from Blade).
        // A subscription is per-DEVICE, not per-account — each browser the
        // user enables this on registers its own endpoint.
        (function () {
            var btn = document.getElementById('pushToggle');
            var vapidKey = '{{ config('webpush.vapid.public_key') }}';
            if (!btn || !vapidKey || !('serviceWorker' in navigator) || !('PushManager' in window)) return;

            function urlBase64ToUint8Array(base64String) {
                var padding = '='.repeat((4 - base64String.length % 4) % 4);
                var base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
                var raw = atob(base64);
                var out = new Uint8Array(raw.length);
                for (var i = 0; i < raw.length; ++i) out[i] = raw.charCodeAt(i);
                return out;
            }

            function sync(subscribed) {
                btn.innerHTML = subscribed
                    ? '<i class="fa-solid fa-bell" aria-hidden="true"></i>'
                    : '<i class="fa-solid fa-bell-slash" aria-hidden="true"></i>';
                btn.title = subscribed ? '{{ __('ui.disable_push') }}' : '{{ __('ui.enable_push') }}';
            }

            navigator.serviceWorker.ready.then(function (reg) {
                if (Notification.permission === 'denied') return; // stay hidden — user explicitly blocked it
                btn.hidden = false;
                reg.pushManager.getSubscription().then(function (sub) { sync(!!sub); });

                btn.addEventListener('click', function () {
                    reg.pushManager.getSubscription().then(function (existing) {
                        if (existing) {
                            var endpoint = existing.endpoint;
                            existing.unsubscribe().then(function () {
                                fetch('{{ route('pushSubscriptions.destroy') }}', {
                                    method: 'DELETE',
                                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                                    body: JSON.stringify({ endpoint: endpoint }),
                                });
                                sync(false);
                            });
                            return;
                        }

                        Notification.requestPermission().then(function (permission) {
                            if (permission !== 'granted') { sync(false); return; }

                            reg.pushManager.subscribe({
                                userVisibleOnly: true,
                                applicationServerKey: urlBase64ToUint8Array(vapidKey),
                            }).then(function (sub) {
                                fetch('{{ route('pushSubscriptions.store') }}', {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                                    body: JSON.stringify(sub.toJSON()),
                                });
                                sync(true);
                            });
                        });
                    });
                });
            });
        })();

        // Header dropdowns: avatar menu (Profile + Logout), language menu,
        // notifications, AND any per-page "Export" menu (partials.export-menu
        // — used on export()-enabled list pages, of which there are dozens
        // across modules). The header three are fixed, known ids; export
        // menus are not — a page can have zero, one, or (rarely) more than
        // one, and they live inside <main>, which Turbo replaces on every
        // navigation. Event delegation on `document` (rather than binding a
        // fixed list of toggles once) means this single one-time listener
        // keeps working for whatever export-menu markup a freshly-swapped
        // page happens to contain, with no per-navigation re-binding needed.
        (function () {
            function allMenus() {
                var menus = [
                    { menu: document.getElementById('userMenu'), toggle: document.getElementById('userMenuToggle') },
                    { menu: document.getElementById('langMenu'), toggle: document.getElementById('langMenuToggle') },
                    { menu: document.getElementById('notifMenu'), toggle: document.getElementById('notifMenuToggle') },
                ];
                document.querySelectorAll('.es-export-toggle').forEach(function (toggle) {
                    menus.push({ menu: toggle.closest('.user-menu'), toggle: toggle });
                });
                return menus.filter(function (d) { return d.menu && d.toggle; });
            }

            function closeAll(except) {
                allMenus().forEach(function (d) {
                    if (d.menu === except) return;
                    d.menu.classList.remove('open');
                    d.toggle.setAttribute('aria-expanded', 'false');
                });
            }

            document.addEventListener('click', function (e) {
                var toggle = e.target.closest('#userMenuToggle, #langMenuToggle, #notifMenuToggle, .es-export-toggle');
                if (toggle) {
                    e.stopPropagation();
                    var menu = toggle.closest('.user-menu');
                    if (!menu) return;
                    var willOpen = !menu.classList.contains('open');
                    closeAll(willOpen ? menu : null);
                    menu.classList.toggle('open', willOpen);
                    toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                    return;
                }

                allMenus().forEach(function (d) {
                    if (!d.menu.contains(e.target)) {
                        d.menu.classList.remove('open');
                        d.toggle.setAttribute('aria-expanded', 'false');
                    }
                });
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') closeAll(null);
            });
        })();

        // Guard against double-submission (e.g. double-clicking "Pay" or
        // "Save"): disable the clicked submit button once a form's submit
        // event actually fires. Runs after any onsubmit="return confirm(...)"
        // has already decided whether the submit proceeds, so a cancelled
        // confirm() never disables anything, and a multi-button form (e.g.
        // "Save" + "Save & New") only disables the button that was pressed.
        (function () {
            var lastClickedSubmitter = null;
            document.addEventListener('click', function (e) {
                var btn = e.target.closest('button[type="submit"], input[type="submit"], button:not([type])');
                if (btn && btn.form) lastClickedSubmitter = btn;
            }, true);

            document.addEventListener('submit', function (e) {
                var form = e.target;
                if (form.dataset.noGuard !== undefined) return;

                var submitter = (e.submitter && e.submitter.form === form) ? e.submitter
                    : (lastClickedSubmitter && lastClickedSubmitter.form === form) ? lastClickedSubmitter
                    : form.querySelector('button[type="submit"], input[type="submit"]');
                if (!submitter || submitter.disabled) return;

                submitter.disabled = true;
                submitter.dataset.originalHtml = submitter.innerHTML;
                submitter.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> ' + submitter.innerHTML;

                // Safety net: if the page doesn't navigate away (validation
                // error re-render skipped, back-forward cache, etc.) the
                // button must not stay stuck disabled forever.
                setTimeout(function () {
                    if (submitter.isConnected) {
                        submitter.disabled = false;
                        if (submitter.dataset.originalHtml) submitter.innerHTML = submitter.dataset.originalHtml;
                    }
                }, 10000);
            }, true);
        })();

        // Logging out: show the "Signing out…" cover straight away (the request itself can take
        // a few seconds on a slow link) and ignore a second press. The form is a plain full-page
        // POST (data-turbo="false"), so the browser then loads a clean login page.
        document.addEventListener('submit', function (e) {
            if (!e.target.matches || !e.target.matches('form[data-logout]')) return;
            if (document.body.classList.contains('is-logging-out')) { e.preventDefault(); return; }
            document.body.classList.add('is-logging-out');
        });
        window.addEventListener('pageshow', function (e) {
            // Back button after logging out: don't leave the cover stuck on a restored page.
            if (e.persisted) document.body.classList.remove('is-logging-out');
        });

        // Type-ahead picker: turns a plain container into a searchable
        // "pick one record" control backed by the /picker/{students|staff}
        // JSON endpoints, instead of a <select> pre-loaded with every row.
        // Usage: <div data-picker="students" data-picker-name="student_id"
        //   data-picker-value="{{ old('student_id') }}"
        //   data-picker-label="{{ $selectedStudentLabel ?? '' }}"
        //   data-picker-placeholder="Search by name or admission no…"></div>
        // Notification bell: polls /notifications, renders the dropdown list,
        // marks read on click-through, and supports "mark all read".
        (function () {
            var toggle = document.getElementById('notifMenuToggle');
            var badge = document.getElementById('notifBadge');
            var list = document.getElementById('notifList');
            var markAllBtn = document.getElementById('notifMarkAllRead');
            if (!toggle || !list) return;

            function render(data) {
                if (data.unread_count > 0) {
                    badge.hidden = false;
                    badge.textContent = data.unread_count > 99 ? '99+' : data.unread_count;
                } else {
                    badge.hidden = true;
                }

                if (!data.notifications.length) {
                    list.innerHTML = '<div class="es-picker-empty">{{ __('ui.no_notifications') }}</div>';
                    return;
                }

                list.innerHTML = data.notifications.map(function (n) {
                    return '<button type="button" class="notif-item ' + (n.is_read ? '' : 'is-unread') + '" data-id="' + n.id + '" data-url="' + (n.url || '') + '">' +
                        '<span class="notif-icon"><i class="' + n.icon + '" aria-hidden="true"></i></span>' +
                        '<span class="notif-body">' +
                        '<span class="notif-title">' + n.title + '</span>' +
                        (n.body ? '<span class="notif-sub">' + n.body + '</span>' : '') +
                        '<span class="notif-time">' + n.created_at + '</span>' +
                        '</span></button>';
                }).join('');

                Array.prototype.forEach.call(list.querySelectorAll('.notif-item'), function (btn) {
                    btn.addEventListener('click', function () {
                        window.location.href = '{{ url('notifications') }}/' + btn.dataset.id + '/open';
                    });
                });
            }

            function refresh() {
                fetch('{{ route('notifications.index') }}', { headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (data) { if (data) render(data); })
                    .catch(function () {});
            }

            if (markAllBtn) {
                markAllBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    fetch('{{ route('notifications.readAll') }}', {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
                    }).then(refresh);
                });
            }

            refresh();
            setInterval(refresh, 60000);
        })();

        window.EsPicker = (function () {
            function debounce(fn, ms) {
                var t;
                return function () {
                    clearTimeout(t);
                    var args = arguments;
                    t = setTimeout(function () { fn.apply(null, args); }, ms);
                };
            }

            function build(root) {
                var type = root.dataset.picker;
                var name = root.dataset.pickerName || (type + '_id');
                var placeholder = root.dataset.pickerPlaceholder || 'Search…';
                var initialValue = root.dataset.pickerValue || '';
                var initialLabel = root.dataset.pickerLabel || '';

                root.classList.add('es-picker');
                root.innerHTML =
                    '<input type="hidden" name="' + name + '">' +
                    '<input type="text" class="es-picker-input" autocomplete="off" placeholder="' + placeholder + '">' +
                    '<div class="es-picker-panel" hidden></div>';

                var hidden = root.querySelector('input[type="hidden"]');
                var input = root.querySelector('.es-picker-input');
                var panel = root.querySelector('.es-picker-panel');

                if (initialValue) {
                    hidden.value = initialValue;
                    input.value = initialLabel;
                }

                function close() { panel.hidden = true; panel.innerHTML = ''; }

                function select(item) {
                    hidden.value = item.id;
                    input.value = item.label;
                    close();
                    root.dispatchEvent(new CustomEvent('es-picker:select', { detail: item, bubbles: true }));
                }

                var search = debounce(function (term) {
                    if (term.length < 2) { close(); return; }
                    fetch('{{ url('picker') }}/' + type + '?q=' + encodeURIComponent(term))
                        .then(function (r) { return r.ok ? r.json() : []; })
                        .then(function (items) {
                            if (!items.length) {
                                panel.innerHTML = '<div class="es-picker-empty">{{ __('ui.no_records') }}</div>';
                                panel.hidden = false;
                                return;
                            }
                            panel.innerHTML = items.map(function (item, i) {
                                return '<button type="button" class="es-picker-item" data-index="' + i + '">' +
                                    '<span>' + item.label + '</span>' +
                                    (item.sub ? '<small>' + item.sub + '</small>' : '') + '</button>';
                            }).join('');
                            panel.hidden = false;
                            Array.prototype.forEach.call(panel.querySelectorAll('.es-picker-item'), function (btn, i) {
                                btn.addEventListener('click', function () { select(items[i]); });
                            });
                        })
                        .catch(function () { close(); });
                }, 250);

                input.addEventListener('input', function () {
                    if (hidden.value) hidden.value = '';
                    search(input.value.trim());
                });
                input.addEventListener('focus', function () {
                    if (input.value.trim().length >= 2 && !hidden.value) search(input.value.trim());
                });
                input.addEventListener('keydown', function (e) {
                    var items = panel.querySelectorAll('.es-picker-item');
                    var current = panel.querySelector('.es-picker-item.is-active');
                    var idx = current ? Array.prototype.indexOf.call(items, current) : -1;
                    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                        e.preventDefault();
                        if (!items.length) return;
                        idx = e.key === 'ArrowDown' ? Math.min(idx + 1, items.length - 1) : Math.max(idx - 1, 0);
                        if (current) current.classList.remove('is-active');
                        items[idx].classList.add('is-active');
                        items[idx].scrollIntoView({ block: 'nearest' });
                    } else if (e.key === 'Enter') {
                        if (current) { e.preventDefault(); current.click(); }
                    } else if (e.key === 'Escape') {
                        close();
                    }
                });
                document.addEventListener('click', function (e) {
                    if (!root.contains(e.target)) close();
                });
            }

            function init(scope) {
                (scope || document).querySelectorAll('[data-picker]:not(.es-picker)').forEach(build);
            }

            // .es-picker marks a widget as already built (see the :not()
            // above), so re-running this on every turbo:load is a no-op for
            // pickers that survived (none do — they live in the replaced
            // <main>) and correctly builds any new ones in the freshly
            // swapped-in page content.
            document.addEventListener('DOMContentLoaded', function () { init(document); });
            document.addEventListener('turbo:load', function () { init(document); });

            return { init: init };
        })();

        // Re-marks whichever sidebar link matches the CURRENT url as active
        // (comparing real <a href> pathnames, not the server's routeIs()
        // check baked in at first render) and opens/highlights its parent
        // accordion group(s). Needed because the sidebar is
        // data-turbo-permanent — it's rendered once and never touched by the
        // server again, so without this every navigation would leave the
        // menu "stuck" highlighting wherever the user first landed.
        function esSyncActiveNavLink() {
            var sidebar = document.getElementById('esSidebar');
            if (!sidebar) return;
            var herePath = window.location.pathname;

            sidebar.querySelectorAll('a.active').forEach(function (a) { a.classList.remove('active'); });
            sidebar.querySelectorAll('.nav-toplink.active').forEach(function (a) { a.classList.remove('active'); });
            sidebar.querySelectorAll('.acc-group.is-active').forEach(function (g) {
                g.classList.remove('is-active', 'open');
                var header = g.querySelector(':scope > .acc-header');
                if (header) header.setAttribute('aria-expanded', 'false');
            });

            var topLink = sidebar.querySelector('.nav-toplink[href]');
            if (topLink && new URL(topLink.href, window.location.origin).pathname === herePath) {
                topLink.classList.add('active');
                return;
            }

            var match = null;
            sidebar.querySelectorAll('.nav a[href]').forEach(function (a) {
                if (new URL(a.href, window.location.origin).pathname === herePath) match = a;
            });
            if (!match) return;

            match.classList.add('active');
            var group = match.closest('.acc-group');
            while (group) {
                group.classList.add('is-active', 'open');
                var header = group.querySelector(':scope > .acc-header');
                if (header) header.setAttribute('aria-expanded', 'true');
                // Close this group's siblings at the same level, matching the
                // "one open per level" rule the accordion click-handler uses.
                Array.prototype.forEach.call(group.parentElement.children, function (sib) {
                    if (sib !== group && sib.classList && sib.classList.contains('acc-group')) {
                        sib.classList.remove('open');
                        var sibHeader = sib.querySelector(':scope > .acc-header');
                        if (sibHeader) sibHeader.setAttribute('aria-expanded', 'false');
                    }
                });
                group = group.parentElement.closest('.acc-group');
            }
        }

        // Moves an EXISTING "Back" link to the LEFT of the heading and
        // restyles it as an icon button — never invents one. Create/edit/show
        // forms already hand-write their own "Back" link pointing at a
        // specific, known route (e.g.
        // Modules/Access/resources/views/roles/create.blade.php: Back →
        // that module's own index) — found on the RIGHT of .page-head by
        // default (space-between); that exact link/its href is what gets
        // moved and restyled here.
        //
        // Deliberately does NOT add a Back button to plain index/list pages
        // that have none (Departments, Books, Grades, ...): those are
        // top-level sidebar destinations with no single specific page to
        // return to, and a browser-history.back() button was tried and
        // rejected — landing on such a page directly (not via an edit link)
        // sent it somewhere unpredictable, with no way off the page if
        // history was empty. Sidebar navigation already covers "leaving"
        // these pages, so no Back control is injected for them at all.
        function esInjectBackButtons() {
            document.querySelectorAll('.content .page-head').forEach(function (head) {
                if (head.dataset.esBackDone) return;
                head.dataset.esBackDone = '1';

                var h1 = head.querySelector('h1');
                if (!h1) return;

                var backLabel = (document.body.dataset.backLabel || 'Back').trim().toLowerCase();
                var existingLink = Array.prototype.find.call(head.querySelectorAll('a'), function (a) {
                    return a.textContent.trim().toLowerCase() === backLabel;
                });
                if (!existingLink) return;

                existingLink.className = 'es-back-btn';
                existingLink.innerHTML = '<i class="fa-solid fa-arrow-left" aria-hidden="true"></i>';
                existingLink.setAttribute('aria-label', document.body.dataset.backLabel || 'Back');

                var titleWrap = document.createElement('div');
                titleWrap.className = 'page-head-title';
                h1.parentNode.insertBefore(titleWrap, h1);
                titleWrap.appendChild(existingLink);
                titleWrap.appendChild(h1);
            });
        }

        // Adds a pencil icon to every "Edit" link and a trash icon to every
        // "Delete" button in a table's action column (matched by their exact
        // translated text, same technique as the Back button above — the
        // labels differ per locale but the app already knows them via
        // data-edit-label/data-delete-label on <body>). Also fills in an
        // "Action(s)" header on an empty trailing <th></th> that precedes a
        // column of .actions cells, since most tables were built with no
        // label there at all.
        function esInjectActionIcons() {
            var editLabel = (document.body.dataset.editLabel || 'Edit').trim().toLowerCase();
            var deleteLabel = (document.body.dataset.deleteLabel || 'Delete').trim().toLowerCase();

            document.querySelectorAll('.content table').forEach(function (table) {
                if (table.dataset.esActionsDone) return;
                table.dataset.esActionsDone = '1';

                var sawActionCell = false;

                table.querySelectorAll('td.actions a, td.actions button, td.actions form button').forEach(function (el) {
                    var text = el.textContent.trim().toLowerCase();
                    if (text === editLabel) {
                        sawActionCell = true;
                        el.insertAdjacentHTML('afterbegin', '<i class="fa-solid fa-pen" aria-hidden="true"></i> ');
                    } else if (text === deleteLabel) {
                        sawActionCell = true;
                        el.insertAdjacentHTML('afterbegin', '<i class="fa-solid fa-trash" aria-hidden="true"></i> ');
                    }
                });

                if (!sawActionCell) return;

                var headRow = table.querySelector('thead tr');
                if (!headRow) return;
                var lastHeader = headRow.lastElementChild;
                if (lastHeader && lastHeader.tagName === 'TH' && lastHeader.textContent.trim() === '') {
                    lastHeader.textContent = document.body.dataset.actionsLabel || 'Actions';
                }
            });
        }

        // Swaps the topbar's avatar (button + dropdown header, both marked
        // .es-topbar-avatar) to match the CURRENT user's photo. Needed
        // because the topbar is data-turbo-permanent — it renders once from
        // whatever photo the user had on their very first page load this
        // session, and never re-renders itself afterward. Without this, a
        // user who uploads/removes their profile photo on /profile keeps
        // seeing their OLD avatar in the topbar until a hard refresh, even
        // though every other page correctly shows the new one (each is
        // freshly server-rendered). <body> itself isn't permanent, so its
        // data-user-photo-url/data-user-initial are always fresh per page —
        // that's the source of truth this reads from.
        function esSyncTopbarAvatar() {
            var url = document.body.dataset.userPhotoUrl || '';
            var initial = document.body.dataset.userInitial || '';

            document.querySelectorAll('.es-topbar-avatar').forEach(function (el) {
                var isImg = el.tagName === 'IMG';
                if (url && !isImg) {
                    var img = document.createElement('img');
                    img.className = el.className;
                    img.alt = '';
                    img.src = url;
                    el.replaceWith(img);
                } else if (url && isImg) {
                    if (el.src !== url) el.src = url;
                } else if (!url && isImg) {
                    var span = document.createElement('span');
                    span.className = el.className;
                    span.textContent = initial;
                    el.replaceWith(span);
                } else if (!url && !isImg) {
                    el.textContent = initial;
                }
            });
        }

        // Per-page chrome sync, needed again after every Turbo navigation
        // (unlike everything above, which is data-turbo-permanent and only
        // ever runs once): the topbar title, since the topbar itself can't
        // re-render per page without losing its permanent listeners above;
        // the topbar avatar, for the same reason; the sidebar's active-link
        // highlight; the auto-injected Back button; and closing any open
        // dropdown / the mobile drawer left over from before the user
        // navigated away.
        document.addEventListener('turbo:load', function () {
            var titleEl = document.getElementById('esPageTitle');
            if (titleEl) titleEl.textContent = document.body.dataset.pageTitle || 'Dashboard';

            esInjectBackButtons();
            esInjectActionIcons();
            esSyncTopbarAvatar();

            esSyncActiveNavLink();

            document.body.classList.remove('nav-open');
            document.querySelectorAll('.user-menu.open').forEach(function (m) {
                m.classList.remove('open');
                var toggle = m.querySelector('[aria-expanded]');
                if (toggle) toggle.setAttribute('aria-expanded', 'false');
            });
        });

        // The turbo:load listener above only fires on a Turbo-driven
        // navigation, never on the very first hard page load — so the first
        // page needs its own explicit call for the same per-page setup
        // (active nav link is already correct from the server on a hard
        // load, so only the Back button/action icons need it here).
        esInjectBackButtons();
        esInjectActionIcons();
    </script>
    <style>
        .es-picker{ position:relative; }
        .es-picker-input{ width:100%; }
        .es-picker-panel{ position:absolute; top:calc(100% + 4px); inset-inline:0; z-index:70; max-height:280px; overflow-y:auto;
                           background:var(--surface); border:1px solid var(--border); border-radius:10px; box-shadow:var(--shadow-lg); padding:.3rem; }
        .es-picker-item{ display:flex; flex-direction:column; gap:.1rem; width:100%; text-align:start; background:none; border:0;
                          padding:.5rem .6rem; border-radius:8px; cursor:pointer; font-size:.86rem; color:var(--text); font-family:inherit; }
        .es-picker-item:hover, .es-picker-item.is-active{ background:var(--primary-soft); color:var(--primary); }
        .es-picker-item small{ color:var(--muted); font-size:.74rem; }
        .es-picker-item:hover small, .es-picker-item.is-active small{ color:inherit; opacity:.75; }
        .es-picker-empty{ padding:.6rem; font-size:.82rem; color:var(--muted); text-align:center; }
    </style>
    {{--
        Per-page scripts (e.g. dashboard-charts.js, only needed on the
        dashboard). Pushed here rather than loaded globally in esChrome, since
        this file's contents run ONCE on first load and never again — a
        pushed script tag is naturally page-scoped instead. `type="module"`
        already loads deferred, and Chart.js's own dashboard-charts.js wires
        itself to turbo:load, so this stays a plain @vite() call with no
        extra defer/async needed.
    --}}
    @stack('scripts')
</body>
</html>
