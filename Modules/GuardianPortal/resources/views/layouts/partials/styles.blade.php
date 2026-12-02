<style>
/* =====================================================================
   Parent / Student portal — design system
   Mobile-first. Phones get a top app bar + bottom tab bar; >=1024px gets a
   sidebar. Colours are tokens on :root (light) and redefined for dark twice:
   once for the OS preference, once for an explicit choice made with the
   toggle. All spacing that touches a screen edge honours the safe area.
   ===================================================================== */

/* ---------- 1. Tokens ---------- */
:root{
    color-scheme:light;
    --bg:#f1f5f3; --surface:#ffffff; --surface-2:#f6f9f7; --border:#dde7e2; --border-strong:#c3d2cb;
    --text:#14231d; --muted:#586b63;
    --primary:#0d7d5e; --primary-2:#0a6a50; --primary-ink:#0a6a50; --primary-soft:rgba(13,125,94,.11);
    --on-primary:#ffffff; --ring:rgba(13,125,94,.45);
    --success:#157a3b; --success-soft:rgba(21,122,59,.12);
    --danger:#c0262d;  --danger-soft:rgba(192,38,45,.10);
    --warning:#a95a07; --warning-soft:rgba(217,119,6,.14);
    --info:#1b64a8;    --info-soft:rgba(27,100,168,.11);
    --neutral-soft:rgba(88,107,99,.12);
    --radius:16px; --radius-sm:12px;
    --shadow-sm:0 1px 2px rgba(16,40,31,.06),0 1px 1px rgba(16,40,31,.04);
    --shadow-md:0 10px 28px -12px rgba(16,40,31,.28);
    --shadow-lg:0 22px 48px -14px rgba(16,40,31,.36);
    --appbar-h:56px; --tabbar-h:64px; --sidebar-w:272px;
    --safe-t:env(safe-area-inset-top,0px); --safe-b:env(safe-area-inset-bottom,0px);
    --safe-l:env(safe-area-inset-left,0px); --safe-r:env(safe-area-inset-right,0px);
}
@media (prefers-color-scheme: dark){
    :root:not([data-theme="light"]){
        color-scheme:dark;
        --bg:#0a1210; --surface:#111c18; --surface-2:#0e1714; --border:#21332c; --border-strong:#2f463d;
        --text:#e5f0eb; --muted:#93aaa1;
        --primary:#0d7d5e; --primary-2:#0e8363; --primary-ink:#4fd1a6; --primary-soft:rgba(79,209,166,.14);
        --ring:rgba(79,209,166,.55);
        --success:#4ade80; --success-soft:rgba(74,222,128,.14);
        --danger:#f87171;  --danger-soft:rgba(248,113,113,.14);
        --warning:#fbbf24; --warning-soft:rgba(251,191,36,.14);
        --info:#60a5fa;    --info-soft:rgba(96,165,250,.14);
        --neutral-soft:rgba(147,170,161,.14);
        --shadow-sm:0 1px 2px rgba(0,0,0,.4); --shadow-md:0 10px 28px -12px rgba(0,0,0,.6); --shadow-lg:0 22px 48px -14px rgba(0,0,0,.7);
    }
}
:root[data-theme="dark"]{
    color-scheme:dark;
    --bg:#0a1210; --surface:#111c18; --surface-2:#0e1714; --border:#21332c; --border-strong:#2f463d;
    --text:#e5f0eb; --muted:#93aaa1;
    --primary:#0d7d5e; --primary-2:#0e8363; --primary-ink:#4fd1a6; --primary-soft:rgba(79,209,166,.14);
    --ring:rgba(79,209,166,.55);
    --success:#4ade80; --success-soft:rgba(74,222,128,.14);
    --danger:#f87171;  --danger-soft:rgba(248,113,113,.14);
    --warning:#fbbf24; --warning-soft:rgba(251,191,36,.14);
    --info:#60a5fa;    --info-soft:rgba(96,165,250,.14);
    --neutral-soft:rgba(147,170,161,.14);
    --shadow-sm:0 1px 2px rgba(0,0,0,.4); --shadow-md:0 10px 28px -12px rgba(0,0,0,.6); --shadow-lg:0 22px 48px -14px rgba(0,0,0,.7);
}

/* ---------- 2. Base ---------- */
*,*::before,*::after{box-sizing:border-box}
html{-webkit-text-size-adjust:100%;text-size-adjust:100%;overscroll-behavior-x:none;scroll-padding-top:calc(var(--appbar-h) + var(--safe-t) + 12px)}
body{
    margin:0;min-height:100vh;min-height:100dvh;background:var(--bg);color:var(--text);
    font-family:system-ui,-apple-system,"Segoe UI","Noto Sans Bengali","Nirmala UI",Roboto,"Helvetica Neue",Arial,sans-serif;
    font-size:16px;line-height:1.55;-webkit-font-smoothing:antialiased;
    -webkit-tap-highlight-color:transparent;touch-action:manipulation;overflow-x:hidden;
}
h1,h2,h3,h4{margin:0;line-height:1.25;letter-spacing:-.01em;overflow-wrap:anywhere}
p{margin:0 0 .6rem}
a{color:inherit;text-decoration:none}
img{max-width:100%}
button{font-family:inherit}
:focus-visible{outline:3px solid var(--ring);outline-offset:2px;border-radius:8px}
.sr-only{position:absolute!important;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.skip-link{position:absolute;inset-inline-start:12px;top:-60px;z-index:300;background:var(--primary);color:#fff;padding:.7rem 1rem;border-radius:10px;font-weight:700;transition:top .15s}
.skip-link:focus{top:calc(var(--safe-t) + 8px)}
.muted{color:var(--muted)}
.num{font-variant-numeric:tabular-nums}

/* ---------- 3. Shell: sidebar, app bar, content, tab bar ---------- */
.shell{min-height:100vh;min-height:100dvh}
.sidebar{display:none}
.main-col{min-width:0}

.appbar{
    position:sticky;top:0;z-index:40;background:var(--primary);color:var(--on-primary);
    padding-top:var(--safe-t);padding-inline:max(14px,var(--safe-l)) max(14px,var(--safe-r));
    box-shadow:0 1px 0 rgba(0,0,0,.08);
}
.appbar-in{height:var(--appbar-h);display:flex;align-items:center;gap:.5rem;max-width:1100px;margin:0 auto}
.brand{display:flex;align-items:center;gap:.65rem;min-width:0;min-height:44px;flex:1}
.brand-logo{width:38px;height:38px;border-radius:11px;flex:none;object-fit:cover;background:rgba(255,255,255,.18);display:grid;place-items:center;font-weight:800;color:#fff;font-size:1.05rem}
.brand-text{min-width:0;display:flex;flex-direction:column}
.brand-name{font-weight:700;font-size:.9rem;line-height:1.25;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;overflow-wrap:anywhere}
.brand-sub{font-size:.7rem;font-weight:600;letter-spacing:.06em;text-transform:uppercase;opacity:.82;line-height:1.2}
.appbar .brand-sub{display:none}
.appbar-actions{display:flex;align-items:center;gap:.25rem;flex:none}
.icon-btn{
    width:44px;height:44px;border-radius:12px;border:0;background:transparent;color:inherit;cursor:pointer;
    display:inline-grid;place-items:center;font-size:1.05rem;position:relative;transition:background .15s;
}
.icon-btn:hover{background:rgba(255,255,255,.16)}
.icon-btn[hidden]{display:none}
.who{display:none}

.content{
    padding:16px max(16px,var(--safe-r)) calc(var(--tabbar-h) + var(--safe-b) + 28px) max(16px,var(--safe-l));
}
.page{max-width:1040px;margin:0 auto}

.tabbar{
    position:fixed;inset-inline:0;bottom:0;z-index:50;display:grid;grid-template-columns:repeat(5,minmax(0,1fr));
    background:var(--surface);border-top:1px solid var(--border);
    padding:0 var(--safe-r) var(--safe-b) var(--safe-l);box-shadow:0 -8px 24px -16px rgba(16,40,31,.35);
}
.tab{
    display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;min-height:var(--tabbar-h);
    padding:6px 2px;border:0;background:none;color:var(--muted);font-size:.72rem;font-weight:600;line-height:1.15;cursor:pointer;
    text-align:center;min-width:0;
}
.tab i{width:54px;height:30px;border-radius:999px;display:grid;place-items:center;font-size:1.08rem;transition:background .18s,color .18s}
.tab span{max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;padding-inline:2px}
.tab[aria-current="page"]{color:var(--primary-ink)}
.tab[aria-current="page"] i{background:var(--primary-soft)}
.tab:active i{background:var(--neutral-soft)}

/* Sidebar (desktop) */
@media (min-width:1024px){
    .shell{display:grid;grid-template-columns:var(--sidebar-w) minmax(0,1fr)}
    .sidebar{
        display:flex;flex-direction:column;position:sticky;top:0;height:100vh;height:100dvh;overflow-y:auto;overscroll-behavior:contain;
        background:var(--surface);border-inline-end:1px solid var(--border);padding:20px 14px 16px;gap:1rem;
    }
    .sidebar .brand{flex:none;padding:0 6px 4px}
    .sidebar .brand-logo{background:var(--primary);width:42px;height:42px}
    .sidebar .brand-name{color:var(--text);font-size:.98rem;-webkit-line-clamp:3}
    .sidebar .brand-sub{color:var(--muted);opacity:1}
    .side-nav{display:flex;flex-direction:column;gap:.2rem}
    .side-label{font-size:.7rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);padding:.6rem .8rem .25rem}
    .side-link{
        display:flex;align-items:center;gap:.75rem;min-height:46px;padding:.5rem .8rem;border-radius:12px;font-weight:600;color:var(--muted);
        transition:background .15s,color .15s;
    }
    .side-link i{width:22px;text-align:center;font-size:1.05rem}
    .side-link:hover{background:var(--surface-2);color:var(--text)}
    .side-link[aria-current="page"]{background:var(--primary-soft);color:var(--primary-ink)}
    .side-foot{margin-top:auto;display:flex;flex-direction:column;gap:.7rem;padding-top:.8rem;border-top:1px solid var(--border)}
    .tabbar{display:none}
    .appbar{background:var(--surface);color:var(--text);border-bottom:1px solid var(--border);box-shadow:none}
    .appbar .brand{display:none}
    .appbar-in{justify-content:flex-end}
    .appbar .icon-btn:hover{background:var(--surface-2)}
    .who{display:flex;align-items:center;gap:.6rem;padding:.25rem .5rem .25rem .25rem;border-radius:999px;min-height:44px;font-weight:600;font-size:.9rem}
    .who:hover{background:var(--surface-2)}
    .content{padding:28px max(32px,var(--safe-r)) 56px max(32px,var(--safe-l))}
}

/* ---------- 4. Cards, headers, empty states ---------- */
.page-head{display:flex;align-items:flex-start;justify-content:space-between;gap:.75rem;flex-wrap:wrap;margin:2px 0 1rem}
.page-head h1{font-size:1.45rem;font-weight:800}
.page-head .sub{color:var(--muted);font-size:.9rem;margin-top:.15rem}
.back-link{
    display:inline-flex;align-items:center;gap:.45rem;min-height:44px;margin-inline-start:-.4rem;padding:.3rem .6rem;border-radius:12px;
    color:var(--primary-ink);font-weight:600;font-size:.9rem;
}
.back-link:hover{background:var(--primary-soft)}
[dir="rtl"] .back-link i,[dir="rtl"] .pager .btn i,[dir="rtl"] .row-link i{transform:scaleX(-1)}

.card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:1.1rem;margin-bottom:1rem;box-shadow:var(--shadow-sm)}
.card.form-full,.card.form-narrow,.card.form-wide{max-width:none}
.card-title{display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap;margin:0 0 .9rem;font-size:1.02rem;font-weight:700}
.card-title .count{font-size:.8rem;font-weight:600;color:var(--muted)}
.card > h3:first-child{font-size:1.02rem;margin:0 0 .9rem}

.empty{display:flex;flex-direction:column;align-items:center;gap:.4rem;text-align:center;padding:2rem 1rem;color:var(--muted)}
.empty-icon{width:64px;height:64px;border-radius:50%;display:grid;place-items:center;background:var(--primary-soft);color:var(--primary-ink);font-size:1.6rem;margin-bottom:.35rem}
.empty-title{font-weight:700;color:var(--text);font-size:1rem}
.empty-text{font-size:.9rem;max-width:34ch}

.alert{padding:.8rem 1rem;border-radius:12px;font-size:.9rem;margin-bottom:1rem}

/* ---------- 5. Buttons, badges, avatars, chips ---------- */
.btn{
    display:inline-flex;align-items:center;justify-content:center;gap:.5rem;min-height:44px;padding:.55rem 1.15rem;
    border-radius:12px;border:1px solid transparent;background:var(--primary);color:#fff;font-size:.92rem;font-weight:600;line-height:1.2;
    cursor:pointer;text-align:center;transition:background .15s,box-shadow .15s,transform .08s;
}
.btn:hover{background:var(--primary-2);box-shadow:var(--shadow-md)}
.btn:active{transform:translateY(1px)}
.btn-sm{padding:.45rem .9rem;font-size:.86rem}
.btn-ghost{background:transparent;color:var(--text);border-color:var(--border-strong);box-shadow:none}
.btn-ghost:hover{background:var(--primary-soft);border-color:var(--primary);color:var(--primary-ink);box-shadow:none}
.btn-light{background:#fff;color:#0a5f48}
.btn-light:hover{background:#eefaf5;color:#0a5f48}
.btn-onhero{background:rgba(255,255,255,.16);color:#fff;border-color:rgba(255,255,255,.4);box-shadow:none}
.btn-onhero:hover{background:rgba(255,255,255,.26);color:#fff;box-shadow:none}
.btn-danger{background:transparent;color:var(--danger);border-color:var(--danger-soft)}
.btn-danger:hover{background:var(--danger-soft);color:var(--danger);box-shadow:none}
.btn-block{display:flex;width:100%}
.btn[disabled],.btn[aria-disabled="true"]{opacity:.45;pointer-events:none}

.badge{
    display:inline-flex;align-items:center;gap:.35rem;padding:.2rem .7rem;border-radius:999px;font-size:.76rem;font-weight:700;line-height:1.5;
    background:var(--neutral-soft);color:var(--muted);white-space:nowrap;
}
.badge-dot::before{content:"";width:.45rem;height:.45rem;border-radius:50%;background:currentColor}
.badge-success,.badge-paid{background:var(--success-soft);color:var(--success)}
.badge-danger,.badge-due{background:var(--danger-soft);color:var(--danger)}
.badge-warning,.badge-partial{background:var(--warning-soft);color:var(--warning)}
.badge-info{background:var(--info-soft);color:var(--info)}
.badge-primary{background:var(--primary-soft);color:var(--primary-ink)}

.avatar{
    --s:44px;width:var(--s);height:var(--s);border-radius:50%;flex:none;display:inline-grid;place-items:center;object-fit:cover;
    background:var(--primary-soft);color:var(--primary-ink);font-weight:800;font-size:calc(var(--s) * .38);line-height:1;
}
.avatar-lg{--s:64px}.avatar-sm{--s:32px}
.avatar-ring{box-shadow:0 0 0 3px rgba(255,255,255,.35)}

.chips{display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1rem}
@media (max-width:639.98px){
    /* Phones: one swipeable row instead of a tall stack. Only this strip scrolls, never the page. */
    .chips{flex-wrap:nowrap;overflow-x:auto;overscroll-behavior-x:contain;scroll-snap-type:x proximity;-webkit-overflow-scrolling:touch;
           margin-inline:-16px;padding:2px 16px 6px;scrollbar-width:none}
    .chips::-webkit-scrollbar{display:none}
    .chip{flex:none;scroll-snap-align:start}
}
.chip{
    display:inline-flex;align-items:center;gap:.55rem;min-height:44px;padding:.25rem 1rem .25rem .3rem;border-radius:999px;
    border:1px solid var(--border-strong);background:var(--surface);font-weight:600;font-size:.9rem;
}
.chip:hover{border-color:var(--primary)}
.chip[aria-current="true"]{background:var(--primary);color:#fff;border-color:var(--primary)}
.chip[aria-current="true"] .avatar{background:rgba(255,255,255,.22);color:#fff}

/* ---------- 6. Dashboard: hero, stats, tiles ---------- */
.greeting{margin:2px 0 1rem}
.greeting small{display:block;color:var(--muted);font-size:.88rem;font-weight:600}
.greeting h1{font-size:1.5rem;font-weight:800}

.hero{
    position:relative;overflow:hidden;color:#fff;border-radius:22px;padding:1.15rem;margin-bottom:1rem;
    background:linear-gradient(140deg,#0d7d5e 0%,#0a5f48 75%);box-shadow:var(--shadow-md);
}
.hero::after{content:"";position:absolute;inset-inline-end:-60px;top:-60px;width:210px;height:210px;border-radius:50%;background:rgba(255,255,255,.08);pointer-events:none}
.hero-top{display:flex;align-items:center;gap:.9rem;position:relative}
.hero-name{font-size:1.3rem;font-weight:800}
.hero-meta{opacity:.9;font-size:.9rem;margin-top:.1rem}
.hero-bottom{display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap;margin-top:1.1rem;position:relative}
.hero-due{display:flex;flex-direction:column;line-height:1.2}
.hero-due small{opacity:.85;font-size:.76rem;font-weight:600;text-transform:uppercase;letter-spacing:.05em}
.hero-due strong{font-size:1.5rem;font-weight:800}
.hero-actions{display:flex;gap:.5rem;flex-wrap:wrap}

.grid-stats{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.75rem;margin-bottom:1rem}
.stat{
    display:flex;flex-direction:column;gap:.3rem;min-width:0;padding:.95rem;border-radius:var(--radius);
    background:var(--surface);border:1px solid var(--border);box-shadow:var(--shadow-sm);min-height:44px;
}
a.stat{transition:border-color .15s,transform .1s,box-shadow .15s}
a.stat:hover{border-color:var(--primary);box-shadow:var(--shadow-md)}
a.stat:active{transform:scale(.99)}
.stat-head{display:flex;align-items:center;gap:.5rem;color:var(--muted);font-size:.8rem;font-weight:700}
.stat-icon{width:32px;height:32px;border-radius:10px;display:grid;place-items:center;font-size:.9rem;flex:none;background:var(--primary-soft);color:var(--primary-ink)}
.tone-success .stat-icon{background:var(--success-soft);color:var(--success)}
.tone-danger  .stat-icon{background:var(--danger-soft);color:var(--danger)}
.tone-warning .stat-icon{background:var(--warning-soft);color:var(--warning)}
.tone-info    .stat-icon{background:var(--info-soft);color:var(--info)}
.stat-value{font-size:1.55rem;font-weight:800;line-height:1.15;overflow-wrap:anywhere}
.stat-value.sm{font-size:1.1rem}
.stat-hint{color:var(--muted);font-size:.8rem;overflow-wrap:anywhere}
.meter{height:8px;border-radius:99px;background:var(--neutral-soft);overflow:hidden;margin-top:.2rem}
.meter>i{display:block;height:100%;border-radius:99px;background:var(--primary)}
.tone-success .meter>i{background:var(--success)}
.tone-danger  .meter>i{background:var(--danger)}
.tone-warning .meter>i{background:var(--warning)}

.section-title{display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin:1.4rem 0 .7rem;font-size:1.02rem;font-weight:800}
.section-title a{font-size:.85rem;font-weight:600;color:var(--primary-ink);min-height:44px;display:inline-flex;align-items:center}

.grid-tiles{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.5rem}
.tile{
    display:flex;flex-direction:column;align-items:center;justify-content:flex-start;gap:.45rem;min-height:92px;padding:.8rem .3rem;text-align:center;
    border-radius:var(--radius);background:var(--surface);border:1px solid var(--border);box-shadow:var(--shadow-sm);
    font-size:.76rem;font-weight:600;line-height:1.25;overflow-wrap:break-word;transition:border-color .15s,transform .1s;
}
.tile:hover{border-color:var(--primary)}
.tile:active{transform:scale(.97)}
.tile i{width:44px;height:44px;border-radius:14px;display:grid;place-items:center;font-size:1.1rem;background:var(--primary-soft);color:var(--primary-ink)}
.tile.tone-info i{background:var(--info-soft);color:var(--info)}
.tile.tone-warning i{background:var(--warning-soft);color:var(--warning)}
.tile.tone-success i{background:var(--success-soft);color:var(--success)}
.tile.tone-danger i{background:var(--danger-soft);color:var(--danger)}

.list{display:flex;flex-direction:column}
.list-item{display:flex;align-items:flex-start;justify-content:space-between;gap:.75rem;padding:.8rem 0;border-bottom:1px solid var(--border)}
.list-item:last-child{border-bottom:0;padding-bottom:0}
.list-item:first-child{padding-top:0}
.list-title{font-weight:700;font-size:.95rem;overflow-wrap:anywhere}
.list-sub{color:var(--muted);font-size:.85rem;overflow-wrap:anywhere}
.list-date{color:var(--muted);font-size:.8rem;white-space:nowrap;font-weight:600}
.row-link{display:flex;align-items:center;justify-content:space-between;gap:.75rem;min-height:52px;padding:.5rem 0;font-weight:600}
.row-link i{color:var(--muted);font-size:.8rem}

/* ---------- 7. Tables (rows turn into cards on phones) ---------- */
.table-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);box-shadow:var(--shadow-sm);margin-bottom:1rem;overflow:hidden}
.table-card > .card-title{padding:1rem 1.1rem 0;margin-bottom:.6rem}
.table-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch}
.gp-table{width:100%;border-collapse:collapse;font-size:.92rem}
.gp-table th{
    text-align:start;padding:.7rem .9rem;font-size:.7rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);
    background:var(--surface-2);border-bottom:1px solid var(--border);white-space:nowrap;
}
.gp-table td{padding:.75rem .9rem;border-bottom:1px solid var(--border);vertical-align:middle;overflow-wrap:anywhere}
.gp-table tbody tr:last-child td{border-bottom:0}
.gp-table tbody tr:hover{background:var(--surface-2)}
.gp-table .num,.gp-table td.num{font-variant-numeric:tabular-nums}
.gp-table .strong{font-weight:700}
.gp-table tr.sub-row td{color:var(--muted);background:var(--surface-2)}
.gp-table .cell-actions form{display:flex;gap:.5rem;align-items:center;flex-wrap:wrap}
.gp-table .cell-actions select{min-width:150px;min-height:44px;width:auto}

@media (max-width:719.98px){
    .table-card{background:transparent;border:0;box-shadow:none;border-radius:0;overflow:visible}
    .table-card > .card-title{padding:0;margin:.2rem 0 .7rem}
    .table-scroll{overflow:visible}
    .gp-table,.gp-table tbody{display:block}
    .gp-table thead{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}
    .gp-table tr{
        display:block;margin-bottom:.75rem;padding:.2rem 1rem;border:1px solid var(--border);border-radius:var(--radius);
        background:var(--surface);box-shadow:var(--shadow-sm);
    }
    .gp-table tbody tr:hover{background:var(--surface)}
    .gp-table td{display:grid;grid-template-columns:minmax(0,40%) minmax(0,1fr);align-items:start;column-gap:1rem;padding:.6rem 0;border-bottom:1px dashed var(--border);text-align:end}
    .gp-table td::before{content:attr(data-label);grid-column:1;grid-row:1;text-align:start;color:var(--muted);font-size:.8rem;font-weight:600;padding-top:.1rem}
    .gp-table td > *{grid-column:2}
    .gp-table td:last-child{border-bottom:0}
    .gp-table td[data-primary]{display:block;text-align:start;font-weight:800;font-size:1.02rem;padding:.8rem 0 .6rem}
    .gp-table td[data-primary]::before,.gp-table td.cell-actions::before,.gp-table td[data-label=""]::before{display:none}
    .gp-table td.cell-actions,.gp-table td[data-label=""]{display:block;text-align:start;padding:.75rem 0}
    .gp-table td.cell-actions form{flex-direction:column;align-items:stretch}
    .gp-table td.cell-actions select,.gp-table td.cell-actions .btn{width:100%}
    .gp-table tr.sub-row{background:var(--surface-2)}
    .gp-table td.cell-empty{display:none}
}

/* ---------- 8. Forms ---------- */
label{display:block;font-weight:600;font-size:.88rem;margin:0 0 .35rem;color:var(--text)}
input:not([type="checkbox"]):not([type="radio"]):not([type="range"]):not([type="file"]):not([type="hidden"]),select,textarea{
    display:block;width:100%;min-height:48px;padding:.65rem .85rem;border:1px solid var(--border-strong);border-radius:12px;
    background:var(--surface-2);color:var(--text);font:inherit;font-size:16px;line-height:1.4;transition:border-color .15s,box-shadow .15s,background .15s;
}
textarea{min-height:110px;resize:vertical}
input[type="file"]{display:block;width:100%;max-width:100%;min-height:44px;font-size:.9rem;padding:.5rem 0;color:var(--muted)}
input[type="file"]::file-selector-button{min-height:44px;padding:.5rem 1rem;margin-inline-end:.8rem;border-radius:12px;border:1px solid var(--border-strong);background:var(--surface-2);color:var(--text);font:inherit;font-weight:600;font-size:.9rem;cursor:pointer}
input[type="checkbox"],input[type="radio"]{width:20px;height:20px;accent-color:var(--primary);flex:none;margin:0}
input:focus,select:focus,textarea:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 4px var(--ring);background:var(--surface)}
select{
    appearance:none;-webkit-appearance:none;cursor:pointer;padding-inline-end:2.5rem;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%237a8f87' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
    background-repeat:no-repeat;background-position:right .85rem center;background-size:14px;
}
[dir="rtl"] select{background-position:left .85rem center}
input[aria-invalid="true"],select[aria-invalid="true"],textarea[aria-invalid="true"]{border-color:var(--danger)}
.field{margin-bottom:1rem}
.field-hint{color:var(--muted);font-size:.82rem;margin-top:.3rem}
.field-error,form > small.badge,.field > small.badge{
    display:block;margin-top:.35rem;padding:0;background:none;border-radius:0;color:var(--danger);font-size:.84rem;font-weight:600;white-space:normal;
}
form > label{margin-top:1rem}
form > label:first-child{margin-top:0}
.form-grid{display:grid;grid-template-columns:1fr;gap:0 1rem}
.form-actions{display:flex;gap:.6rem;flex-wrap:wrap;margin-top:.5rem}
.inline-form{display:flex;gap:.6rem;flex-wrap:wrap;align-items:flex-end}
.inline-form .field{flex:1;min-width:200px;margin-bottom:0}

/* ---------- 9. Pager ---------- */
.pager{display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin:.25rem 0 1rem}
.pager-info{color:var(--muted);font-size:.85rem;font-weight:600;text-align:center}

/* ---------- 10. "More" bottom sheet ---------- */
dialog.sheet{
    border:0;padding:0;margin:auto auto 0;width:100%;max-width:560px;max-height:88vh;max-height:88dvh;overflow:auto;overscroll-behavior:contain;
    background:var(--surface);color:var(--text);border-radius:24px 24px 0 0;box-shadow:var(--shadow-lg);
    padding-bottom:var(--safe-b);
}
dialog.sheet[open]{animation:sheetUp .22s cubic-bezier(.2,.9,.3,1)}
dialog.sheet::backdrop{background:rgba(6,18,13,.55);backdrop-filter:blur(2px)}
@keyframes sheetUp{from{transform:translateY(32px);opacity:0}to{transform:none;opacity:1}}
.sheet-grab{width:44px;height:5px;border-radius:99px;background:var(--border-strong);margin:10px auto 4px}
.sheet-head{display:flex;align-items:center;gap:.8rem;padding:.8rem 1.1rem 1rem;border-bottom:1px solid var(--border)}
.sheet-head .who-name{font-weight:700;overflow-wrap:anywhere}
.sheet-head small{display:block;color:var(--muted);font-size:.78rem}
.sheet-close{margin-inline-start:auto;color:var(--muted)}
.sheet-close:hover{background:var(--neutral-soft)}
.sheet-body{padding:.5rem 1.1rem 1.1rem}
.sheet-link{display:flex;align-items:center;gap:.9rem;min-height:52px;padding:.4rem 0;font-weight:600;border-bottom:1px solid var(--border);width:100%;background:none;border-inline:0;border-top:0;color:inherit;font-size:1rem;text-align:start;cursor:pointer}
.sheet-link i{width:34px;height:34px;border-radius:10px;display:grid;place-items:center;background:var(--primary-soft);color:var(--primary-ink);font-size:.95rem;flex:none}
.sheet-link.danger{color:var(--danger);border-bottom:0}
.sheet-link.danger i{background:var(--danger-soft);color:var(--danger)}
.seg{display:flex;gap:.35rem;padding:.3rem;border-radius:14px;background:var(--surface-2);border:1px solid var(--border)}
.seg a{flex:1;display:flex;align-items:center;justify-content:center;min-height:44px;border-radius:10px;font-weight:600;font-size:.9rem;color:var(--muted);text-align:center;padding:0 .4rem}
.seg a[aria-current="true"]{background:var(--primary);color:#fff}
.sheet-label{font-size:.72rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);margin:1rem 0 .45rem}

/* ---------- 11. Toasts + push prompt (shared partials) ---------- */
.toast-stack{position:fixed;top:calc(var(--safe-t) + 66px);inset-inline-end:max(14px,var(--safe-r));z-index:300;display:flex;flex-direction:column;gap:10px;width:min(380px,calc(100vw - 28px))}
.toast{display:flex;gap:11px;align-items:flex-start;background:var(--surface);color:var(--text);border:1px solid var(--border);border-radius:14px;padding:13px 14px;box-shadow:var(--shadow-lg);transform:translateX(120%);opacity:0;transition:transform .35s cubic-bezier(.32,.9,.35,1.15),opacity .3s ease}
[dir="rtl"] .toast{transform:translateX(-120%)}
.toast.show{transform:translateX(0);opacity:1}
.toast-icon{width:28px;height:28px;border-radius:50%;flex:none;display:grid;place-items:center;font-size:.8rem;font-weight:800}
.toast-success .toast-icon{background:var(--success-soft);color:var(--success)}
.toast-error .toast-icon{background:var(--danger-soft);color:var(--danger)}
.toast-body{flex:1;min-width:0}
.toast-title{font-size:.88rem;font-weight:700}
.toast-msg{font-size:.84rem;color:var(--muted);line-height:1.4;overflow-wrap:anywhere}
.toast-close{background:none;border:0;color:var(--muted);cursor:pointer;font-size:1.3rem;line-height:1;width:44px;height:44px;margin:-10px -10px -10px 0;flex:none}
.toast-close:hover{color:var(--text)}
.toast-bar{height:3px;border-radius:2px;background:var(--border);margin-top:8px;overflow:hidden}
.toast-bar i{display:block;height:100%;width:100%;transform-origin:left;animation:esToastShrink 5s linear forwards}
.toast-success .toast-bar i{background:var(--success)}
.toast-error .toast-bar i{background:var(--danger)}
@keyframes esToastShrink{from{transform:scaleX(1)}to{transform:scaleX(0)}}
.push-prompt{border-color:var(--primary);background:linear-gradient(0deg,var(--primary-soft),var(--primary-soft)),var(--surface)}

/* ---------- 12. Receipt ---------- */
.receipt{max-width:560px;margin-inline:auto}
.receipt-head{text-align:center;padding-bottom:1rem;margin-bottom:.5rem;border-bottom:1px dashed var(--border-strong)}
.receipt-amount{font-size:2rem;font-weight:800;color:var(--primary-ink);line-height:1.2;margin-top:.25rem}
.kv{display:flex;flex-direction:column}
.kv-row{display:flex;justify-content:space-between;gap:1rem;padding:.65rem 0;border-bottom:1px solid var(--border)}
.kv-row:last-child{border-bottom:0}
.kv-row dt{color:var(--muted);font-weight:600;font-size:.9rem}
.kv-row dd{margin:0;font-weight:600;text-align:end;overflow-wrap:anywhere}
.kv-row.total{font-size:1.05rem}
.kv-row.total dd{font-weight:800}

/* ---------- 13. Responsive up ---------- */
@media (min-width:480px){ .form-grid{grid-template-columns:1fr 1fr} }
@media (min-width:640px){
    .grid-stats{grid-template-columns:repeat(4,minmax(0,1fr))}
    .grid-tiles{grid-template-columns:repeat(4,minmax(0,1fr));gap:.75rem}
    .tile{min-height:104px;padding:1rem .5rem;font-size:.9rem}
    .page-head h1{font-size:1.65rem}
}
@media (min-width:1280px){ .grid-tiles{grid-template-columns:repeat(8,minmax(0,1fr))} }
@media (min-width:1024px){
    .grid-stats{gap:1rem}
    .hero{padding:1.5rem}
    .hero-name{font-size:1.6rem}
    .split{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr);gap:1rem;align-items:start}
}

/* ---------- 14. Motion + print ---------- */
@media (prefers-reduced-motion: reduce){
    *,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important;scroll-behavior:auto!important}
    .toast{transform:none}
}
@media print{
    .appbar,.sidebar,.tabbar,.toast-stack,.no-print,dialog.sheet,.back-link,.skip-link{display:none!important}
    body{background:#fff;color:#000}
    .shell{display:block}
    .content{padding:0}
    .card{box-shadow:none;border-color:#999}
}
</style>
