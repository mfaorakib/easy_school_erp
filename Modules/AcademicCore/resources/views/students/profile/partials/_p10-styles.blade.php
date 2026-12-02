{{--
    The few styles the early-warning banner, the family card and the timeline need that the shared kit
    has no class for. Included (once per page) by risk / family / timeline; colours come from the kit's
    tokens, so light / dark / RTL follow. Mobile first: nothing here is wider than the screen at 390px.
--}}
@once
<style>
    /* early-warning flags */
    .p10-banner { display: block; border: 1px solid var(--border); border-inline-start: 5px solid var(--warning); border-radius: 14px; padding: .9rem 1.1rem; background: var(--surface); }
    .p10-banner.is-critical { border-inline-start-color: var(--danger); background: var(--danger-soft); }
    .p10-banner.is-warning { border-inline-start-color: var(--warning); background: var(--warning-soft); }
    .p10-banner.is-info { border-inline-start-color: #2563eb; background: rgba(37, 99, 235, .08); }
    .p10-banner-title { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; font-weight: 800; margin: 0 0 .6rem; }
    .p10-banner-title a { margin-inline-start: auto; font-size: .8rem; font-weight: 600; }
    .p10-chips { display: flex; flex-wrap: wrap; gap: .4rem; margin: 0; padding: 0; list-style: none; }
    .p10-chip { display: inline-flex; align-items: center; gap: .4rem; padding: .3rem .7rem; min-height: 32px; border-radius: 999px; font-size: .78rem; font-weight: 700; border: 1px solid transparent; max-width: 100%; }
    .p10-chip.is-critical { background: var(--danger-soft); color: var(--danger); border-color: var(--danger); }
    .p10-chip.is-warning { background: var(--warning-soft); color: var(--warning); border-color: var(--warning); }
    .p10-chip.is-info { background: rgba(37, 99, 235, .12); color: #2563eb; border-color: #2563eb; }
    .p10-flag-list { margin: .7rem 0 0; padding: 0; list-style: none; display: grid; gap: .35rem; font-size: .84rem; }
    .p10-flag-list li { display: flex; gap: .5rem; align-items: baseline; overflow-wrap: anywhere; }
    .p10-flag-list li > b { flex: 0 0 auto; }
    .p10-ok { display: flex; align-items: center; gap: .5rem; color: var(--muted); font-size: .85rem; }

    /* family */
    .p10-family-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: .75rem; margin: 0 0 1rem; }
    .p10-family-stats > div { padding: .7rem .9rem; background: var(--surface-2); border: 1px solid var(--border); border-radius: 11px; min-width: 0; }
    .p10-family-stats dt { font-size: .68rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--muted); margin: 0 0 .2rem; }
    .p10-family-stats dd { margin: 0; font-size: 1.15rem; font-weight: 800; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
    .p10-family-stats .is-due dd { color: var(--danger); }
    .p10-self { background: var(--primary-soft); }
    .p10-foot { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: 1rem; }

    /* timeline */
    .p10-tl-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem 1rem; margin-bottom: .8rem; }
    .p10-tl-head h2 { margin: 0; font-size: 1.05rem; }
    .p10-tl-filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: .6rem; align-items: end; margin-bottom: 1rem; }
    .p10-tl-filters label { display: block; font-size: .7rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); margin-bottom: .2rem; }
    .p10-tl-filters .p10-tl-btns { display: flex; gap: .5rem; flex-wrap: wrap; }
    .p10-tl { list-style: none; margin: 0; padding: 0; position: relative; }
    .p10-tl-month { margin: 1.1rem 0 .4rem; font-size: .72rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); }
    .p10-tl-month:first-child { margin-top: 0; }
    .p10-tl-item { position: relative; display: flex; gap: .8rem; padding: 0 0 1rem; margin: 0; }
    .p10-tl-item::before { content: ''; position: absolute; inset-block: 2.4rem 0; inset-inline-start: 1.1rem; width: 2px; background: var(--border); transform: translateX(-1px); }
    [dir="rtl"] .p10-tl-item::before { transform: translateX(1px); }
    .p10-tl-item:last-child::before { display: none; }
    .p10-tl-dot { flex: 0 0 2.2rem; height: 2.2rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: var(--surface-2); border: 2px solid var(--border); color: var(--muted); font-size: .85rem; z-index: 1; }
    .p10-tl-item.is-fees .p10-tl-dot { color: var(--success); border-color: var(--success); }
    .p10-tl-item.is-behaviour .p10-tl-dot, .p10-tl-item.is-attendance .p10-tl-dot { color: var(--danger); border-color: var(--danger); }
    .p10-tl-item.is-exam .p10-tl-dot, .p10-tl-item.is-academic .p10-tl-dot { color: var(--primary); border-color: var(--primary); }
    .p10-tl-item.is-leave .p10-tl-dot, .p10-tl-item.is-homework .p10-tl-dot { color: var(--warning); border-color: var(--warning); }
    .p10-tl-item.is-activity .p10-tl-dot, .p10-tl-item.is-library .p10-tl-dot { color: #2563eb; border-color: #2563eb; }
    .p10-tl-body { min-width: 0; flex: 1; padding-top: .1rem; }
    .p10-tl-title { font-weight: 700; overflow-wrap: anywhere; }
    .p10-tl-title a { color: inherit; text-decoration: underline; text-decoration-color: var(--border); }
    .p10-tl-detail { font-size: .85rem; color: var(--muted); margin-top: .1rem; overflow-wrap: anywhere; }
    .p10-tl-meta { display: flex; flex-wrap: wrap; gap: .25rem .75rem; font-size: .74rem; color: var(--muted); margin-top: .2rem; }
    .p10-tl-meta .p10-tl-type { font-weight: 700; }
    @media (max-width: 480px) {
        .p10-tl-dot { flex-basis: 1.9rem; height: 1.9rem; font-size: .75rem; }
        .p10-tl-item::before { inset-inline-start: .95rem; inset-block-start: 2.1rem; }
        .p10-tl-filters { grid-template-columns: 1fr 1fr; }
    }
</style>
@endonce
