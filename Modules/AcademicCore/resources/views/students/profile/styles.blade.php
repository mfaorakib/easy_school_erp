{{-- Student 360 profile: the few styles the shared kit has no class for. Colours come from the kit's tokens, so light/dark/RTL follow. --}}
<style>
    .sp-profile > .card, .sp-profile > .ui-table-card { margin-bottom: 1rem; }
    .sp-profile .ui-table-card + .ui-table-card { margin-top: 1rem; }

    /* header */
    .sp-hero { display: flex; flex-wrap: wrap; gap: 1rem 1.5rem; align-items: flex-start; justify-content: space-between; }
    .sp-hero-main { display: flex; gap: 1rem; align-items: flex-start; flex: 1 1 320px; min-width: 0; }
    .sp-photo { width: 84px; height: 84px; border-radius: 50%; object-fit: cover; flex-shrink: 0; }
    .sp-hero-info { min-width: 0; flex: 1; }
    .sp-hero-info h2 { margin: 0 0 .35rem; font-size: 1.25rem; overflow-wrap: anywhere; }
    .sp-facts { display: flex; flex-wrap: wrap; gap: .4rem .5rem; margin: 0; padding: 0; list-style: none; }
    .sp-facts li { display: inline-flex; align-items: center; gap: .35rem; font-size: .82rem; padding: .2rem .6rem; background: var(--surface-2); border: 1px solid var(--border); border-radius: 20px; max-width: 100%; overflow-wrap: anywhere; }
    .sp-facts li b { font-weight: 700; }
    .sp-facts i { color: var(--muted); font-size: .8em; }
    .sp-actions { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
    .sp-actions form { display: inline; margin: 0; }

    /* KPI strip */
    .sp-kpis { margin-bottom: 1rem; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: .75rem; }
    .sp-kpi { display: block; padding: .8rem 1rem; border-inline-start: 4px solid var(--border); color: inherit; }
    .sp-kpi .n { font-size: 1.45rem; }
    .sp-kpi .l { display: flex; align-items: center; gap: .4rem; font-size: .76rem; }
    .sp-kpi .s { font-size: .72rem; color: var(--muted); margin-top: .15rem; overflow-wrap: anywhere; }
    .sp-kpi.is-success { border-inline-start-color: var(--success); }
    .sp-kpi.is-warning { border-inline-start-color: var(--warning); }
    .sp-kpi.is-danger { border-inline-start-color: var(--danger); }
    .sp-kpi.is-danger .n { color: var(--danger); }
    .sp-kpi.is-info { border-inline-start-color: #2563eb; }

    /* tabs: one scrolling row on phones */
    .sp-tabs { display: flex; gap: .25rem; overflow-x: auto; -webkit-overflow-scrolling: touch; scrollbar-width: thin; border-bottom: 1px solid var(--border); margin-bottom: 1rem; padding-bottom: 1px; }
    .sp-tab { flex: 0 0 auto; display: inline-flex; align-items: center; gap: .45rem; padding: .6rem .95rem; min-height: 2.75rem; font-size: .86rem; font-weight: 600; color: var(--muted); border-bottom: 3px solid transparent; white-space: nowrap; }
    .sp-tab:hover { color: var(--text); }
    .sp-tab.is-on { color: var(--primary); border-bottom-color: var(--primary); }

    /* "viewing" bar: banner + year switcher */
    .sp-viewing { display: flex; flex-wrap: wrap; gap: .75rem 1rem; align-items: center; justify-content: space-between; margin-bottom: 1rem; }
    .sp-viewing .sp-switch { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin: 0; }
    .sp-viewing .sp-switch .es-select, .sp-viewing .sp-switch select { min-width: 220px; margin: 0; }
    .sp-banner { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .9rem; padding: .75rem 1rem; margin-bottom: 1rem; border: 1px solid #93c5fd; background: color-mix(in srgb, #2563eb 10%, var(--surface)); border-radius: 12px; font-size: .9rem; }
    .sp-banner > i { color: #2563eb; }
    .sp-banner .grow { flex: 1 1 260px; min-width: 0; }
    .sp-note { font-size: .8rem; color: var(--muted); margin: .4rem 0 0; }

    /* sections */
    .sp-sec-title { margin: 0 0 .75rem; font-size: 1rem; }
    .sp-split { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1rem; margin-bottom: 1rem; }
    .sp-split > .card { margin: 0 !important; }
    .sp-list { list-style: none; margin: 0; padding: 0; }
    .sp-list li { display: flex; justify-content: space-between; gap: .75rem; padding: .45rem 0; border-bottom: 1px dashed var(--border); font-size: .88rem; }
    .sp-list li:last-child { border-bottom: 0; }
    .sp-list .sub { color: var(--muted); font-size: .78rem; }
    .sp-figure { font-size: 2rem; font-weight: 800; font-variant-numeric: tabular-nums; }
    .sp-figure.is-due { color: var(--danger); }
    .sp-outstanding { border: 2px solid var(--danger); background: var(--danger-soft); }
    .sp-outstanding.is-clear { border-color: var(--success); background: var(--success-soft); }
    .sp-outstanding .sp-figure { font-size: 2.3rem; }
    tr.is-picked > td { background: var(--primary-soft); }
    .col-due { color: var(--danger); font-weight: 700; }

    /* attendance dots + calendar */
    .sp-dots { display: flex; flex-wrap: wrap; gap: .3rem; }
    .sp-dot { width: 1.55rem; height: 1.55rem; border-radius: 6px; display: inline-flex; align-items: center; justify-content: center; font-size: .68rem; font-weight: 700; color: #fff; }
    .st-P { background: #12935f; } .st-L { background: #c77712; } .st-A { background: #c0362c; } .st-F { background: #d99b2d; } .st-H { background: #64748b; }
    .sp-legend { display: flex; flex-wrap: wrap; gap: .4rem .9rem; font-size: .78rem; color: var(--muted); margin-top: .75rem; }
    .sp-legend span { display: inline-flex; align-items: center; gap: .35rem; }
    .sp-legend .sp-dot { width: 1rem; height: 1rem; border-radius: 4px; }
    .sp-cal-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; margin-bottom: .75rem; }
    .sp-cal-head h3 { margin: 0; font-size: 1rem; }
    .sp-cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 4px; }
    .sp-cal .dow { text-align: center; font-size: .72rem; font-weight: 700; color: var(--muted); padding: .2rem 0; }
    .sp-day { min-height: 3rem; border: 1px solid var(--border); border-radius: 8px; padding: .25rem .35rem; font-size: .78rem; display: flex; flex-direction: column; justify-content: space-between; background: var(--surface); }
    .sp-day .code { align-self: flex-end; font-size: .68rem; font-weight: 800; color: #fff; border-radius: 4px; padding: 0 .3rem; }
    .sp-day.is-blank { border: 0; background: none; }
    .sp-day.is-holiday { background: repeating-linear-gradient(45deg, var(--surface-2), var(--surface-2) 6px, var(--surface) 6px, var(--surface) 12px); color: var(--muted); }
    .sp-day.is-weekend { background: var(--surface-2); color: var(--muted); }
    .sp-day.is-future { opacity: .55; }
    .sp-day.is-today { outline: 2px solid var(--primary); }
    .sp-day.has-P { background: color-mix(in srgb, #12935f 14%, var(--surface)); }
    .sp-day.has-L { background: color-mix(in srgb, #c77712 16%, var(--surface)); }
    .sp-day.has-A { background: color-mix(in srgb, #c0362c 16%, var(--surface)); }
    .sp-day.has-F { background: color-mix(in srgb, #d99b2d 18%, var(--surface)); }

    /* routine grid */
    .sp-grid th, .sp-grid td { vertical-align: top; min-width: 7.5rem; }
    .sp-grid th.is-today, .sp-grid td.is-today { background: var(--primary-soft); }
    .sp-grid th.is-today { color: var(--primary); }
    .sp-grid .free { color: var(--muted); font-size: .78rem; }
    .sp-grid .sub { display: block; color: var(--muted); font-size: .76rem; }
    .sp-grid .sub.is-sub { color: var(--warning); font-weight: 600; }
    .sp-grid tr.is-break td { text-align: center; background: var(--surface-2); color: var(--muted); font-weight: 600; }
    .sp-print-only { display: none; }

    @media (max-width: 640px) {
        .sp-photo, .sp-hero .ui-avatar { width: 64px !important; height: 64px !important; font-size: 1.5rem !important; }
        .sp-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .sp-kpi .n { font-size: 1.2rem; }
        .sp-actions .btn { flex: 1 1 auto; }
        .sp-viewing .sp-switch, .sp-viewing .sp-switch .es-select, .sp-viewing .sp-switch select { width: 100%; }
        .sp-day { min-height: 2.6rem; padding: .15rem .25rem; font-size: .7rem; }
    }

    @media print {
        .sidebar, .topbar, .sidebar-overlay, .logout-overlay, .no-print, .ui-head-actions, .sp-tabs, .sp-viewing, .sp-actions { display: none !important; }
        body { display: block !important; background: #fff !important; }
        .main, main.content { margin: 0 !important; padding: 0 !important; }
        .sp-print-only { display: block; }
        .sp-hero, .card, .ui-table-card { box-shadow: none !important; break-inside: avoid; }
        body.sp-print-routine .sp-profile > *:not(.sp-routine-card) { display: none !important; }
        body.sp-print-routine .sp-routine-card .no-print { display: none !important; }
    }
</style>
