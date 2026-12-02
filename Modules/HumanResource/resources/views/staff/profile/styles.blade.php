{{-- Staff / teacher profile: the few styles the shared kit has no class for. Colours come from the kit's tokens, so light/dark/RTL follow. --}}
<style>
    .tp-profile > .card, .tp-profile > .ui-table-card { margin-bottom: 1rem; }
    .tp-profile .ui-table-card + .ui-table-card { margin-top: 1rem; }

    /* header */
    .tp-hero { display: flex; flex-wrap: wrap; gap: 1rem 1.5rem; align-items: flex-start; justify-content: space-between; }
    .tp-hero-main { display: flex; gap: 1rem; align-items: flex-start; flex: 1 1 320px; min-width: 0; }
    .tp-photo { width: 84px; height: 84px; border-radius: 50%; object-fit: cover; flex-shrink: 0; }
    .tp-hero-info { min-width: 0; flex: 1; }
    .tp-hero-info h2 { margin: 0 0 .35rem; font-size: 1.25rem; overflow-wrap: anywhere; }
    .tp-facts { display: flex; flex-wrap: wrap; gap: .4rem .5rem; margin: 0; padding: 0; list-style: none; }
    .tp-facts li { display: inline-flex; align-items: center; gap: .35rem; font-size: .82rem; padding: .2rem .6rem; background: var(--surface-2); border: 1px solid var(--border); border-radius: 20px; max-width: 100%; overflow-wrap: anywhere; }
    .tp-facts li b { font-weight: 700; }
    .tp-facts i { color: var(--muted); font-size: .8em; }
    .tp-actions { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
    .tp-actions form { display: inline; margin: 0; }

    /* KPI strip */
    .tp-kpis { margin-bottom: 1rem; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: .75rem; }
    .tp-kpi { display: block; padding: .8rem 1rem; border-inline-start: 4px solid var(--border); color: inherit; }
    .tp-kpi .n { font-size: 1.45rem; font-variant-numeric: tabular-nums; }
    .tp-kpi .l { display: flex; align-items: center; gap: .4rem; font-size: .76rem; }
    .tp-kpi .s { font-size: .72rem; color: var(--muted); margin-top: .15rem; overflow-wrap: anywhere; }
    .tp-kpi.is-success { border-inline-start-color: var(--success); }
    .tp-kpi.is-warning { border-inline-start-color: var(--warning); }
    .tp-kpi.is-danger { border-inline-start-color: var(--danger); }
    .tp-kpi.is-danger .n { color: var(--danger); }
    .tp-kpi.is-info { border-inline-start-color: #2563eb; }

    /* tabs: one scrolling row on phones */
    .tp-tabs { display: flex; gap: .25rem; overflow-x: auto; -webkit-overflow-scrolling: touch; scrollbar-width: thin; border-bottom: 1px solid var(--border); margin-bottom: 1rem; padding-bottom: 1px; }
    .tp-tab { flex: 0 0 auto; display: inline-flex; align-items: center; gap: .45rem; padding: .6rem .95rem; min-height: 2.75rem; font-size: .86rem; font-weight: 600; color: var(--muted); border-bottom: 3px solid transparent; white-space: nowrap; }
    .tp-tab:hover { color: var(--text); }
    .tp-tab.is-on { color: var(--primary); border-bottom-color: var(--primary); }

    /* "viewing" bar: banner + year switcher */
    .tp-viewing { display: flex; flex-wrap: wrap; gap: .75rem 1rem; align-items: center; justify-content: space-between; margin-bottom: 1rem; }
    .tp-viewing .tp-switch { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin: 0; }
    .tp-viewing .tp-switch .es-select, .tp-viewing .tp-switch select { min-width: 220px; margin: 0; }
    .tp-banner { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .9rem; padding: .75rem 1rem; margin-bottom: 1rem; border: 1px solid #93c5fd; background: color-mix(in srgb, #2563eb 10%, var(--surface)); border-radius: 12px; font-size: .9rem; }
    .tp-banner > i { color: #2563eb; }
    .tp-banner .grow { flex: 1 1 260px; min-width: 0; }
    .tp-note { font-size: .8rem; color: var(--muted); margin: .4rem 0 0; }

    /* sections */
    .tp-sec-title { margin: 0 0 .75rem; font-size: 1rem; }
    .tp-split { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1rem; margin-bottom: 1rem; }
    .tp-split > .card { margin: 0 !important; }
    .tp-list { list-style: none; margin: 0; padding: 0; }
    .tp-list li { display: flex; justify-content: space-between; gap: .75rem; padding: .45rem 0; border-bottom: 1px dashed var(--border); font-size: .88rem; }
    .tp-list li:last-child { border-bottom: 0; }
    .tp-list .sub { color: var(--muted); font-size: .78rem; }
    .tp-figure { font-size: 2rem; font-weight: 800; font-variant-numeric: tabular-nums; }
    .tp-jump { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: 1rem; }
    .tp-jump a { font-size: .8rem; padding: .3rem .7rem; border: 1px solid var(--border); border-radius: 20px; background: var(--surface-2); color: inherit; }
    .tp-jump a:hover { border-color: var(--primary); color: var(--primary); }
    .tp-anchor { scroll-margin-top: 5rem; }
    .tp-chips { display: flex; flex-wrap: wrap; gap: .35rem; }
    .tp-chip { display: inline-block; font-size: .76rem; padding: .1rem .5rem; background: var(--surface-2); border: 1px solid var(--border); border-radius: 12px; }
    .tp-progress { height: .45rem; border-radius: 6px; background: var(--surface-2); overflow: hidden; min-width: 70px; }
    .tp-progress > span { display: block; height: 100%; background: var(--primary); }
    .col-due { color: var(--danger); font-weight: 700; }
    .col-ok { color: var(--success); font-weight: 700; }

    /* money summary */
    .tp-money { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: .75rem; margin-bottom: 1rem; }
    .tp-money > div { padding: .75rem 1rem; border: 1px solid var(--border); border-radius: 12px; background: var(--surface); }
    .tp-money .k { font-size: .76rem; color: var(--muted); }
    .tp-money .v { font-size: 1.25rem; font-weight: 700; font-variant-numeric: tabular-nums; }
    .tp-total { border: 2px solid var(--success) !important; background: var(--success-soft) !important; }
    .tp-total .v { font-size: 1.9rem; font-weight: 800; }
    .tp-owed { border: 2px solid var(--danger) !important; background: var(--danger-soft) !important; }
    .tp-owed.is-clear { border-color: var(--success) !important; background: var(--success-soft) !important; }
    .tp-owed .v { font-size: 1.6rem; font-weight: 800; }
    .tp-recon { width: 100%; border-collapse: collapse; font-size: .9rem; }
    .tp-recon td { padding: .4rem .5rem; border-bottom: 1px dashed var(--border); }
    .tp-recon td:last-child { text-align: end; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .tp-recon tr.is-total td { font-weight: 800; font-size: 1.05rem; border-top: 2px solid var(--text); border-bottom: 0; }
    .tp-recon .sub td { color: var(--muted); font-size: .8rem; }
    .tp-details > summary { cursor: pointer; font-size: .78rem; color: var(--primary); }
    .tp-details ul { margin: .35rem 0 0; padding: 0; list-style: none; font-size: .78rem; }
    .tp-details li { display: flex; justify-content: space-between; gap: .75rem; }

    /* routine grid */
    .tp-grid th, .tp-grid td { vertical-align: top; min-width: 7.5rem; }
    .tp-grid th.is-today, .tp-grid td.is-today { background: var(--primary-soft); }
    .tp-grid th.is-today { color: var(--primary); }
    .tp-grid .free { color: var(--muted); font-size: .78rem; }
    .tp-grid .sub { display: block; color: var(--muted); font-size: .76rem; }
    .tp-grid .cell + .cell { margin-top: .4rem; padding-top: .4rem; border-top: 1px dashed var(--border); }
    .tp-grid .cell.is-covered { opacity: .6; text-decoration: line-through; }
    .tp-grid tr.is-break td { text-align: center; background: var(--surface-2); color: var(--muted); font-weight: 600; }
    .tp-grid tfoot td { font-weight: 700; background: var(--surface-2); }
    .tp-print-only { display: none; }

    @media (max-width: 640px) {
        .tp-photo, .tp-hero .ui-avatar { width: 64px !important; height: 64px !important; font-size: 1.5rem !important; }
        .tp-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .tp-kpi .n { font-size: 1.2rem; }
        .tp-actions .btn { flex: 1 1 auto; }
        .tp-viewing .tp-switch, .tp-viewing .tp-switch .es-select, .tp-viewing .tp-switch select { width: 100%; }
        .tp-total .v { font-size: 1.5rem; }
    }

    @media print {
        .sidebar, .topbar, .sidebar-overlay, .logout-overlay, .no-print, .ui-head-actions, .tp-tabs, .tp-viewing, .tp-actions, .tp-jump { display: none !important; }
        body { display: block !important; background: #fff !important; }
        .main, main.content { margin: 0 !important; padding: 0 !important; }
        .tp-print-only { display: block; }
        .tp-hero, .card, .ui-table-card { box-shadow: none !important; break-inside: avoid; }
    }
</style>
