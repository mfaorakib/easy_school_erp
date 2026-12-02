{{-- Shared look of the phone "More" pages: big tappable cards, 56px rows, no drawer. --}}
<style>
    .more-search{ display:flex; align-items:center; gap:.7rem; width:100%; min-height:52px; padding:0 1rem; margin-bottom:1rem; text-align:start;
                  background:var(--surface); border:1px solid var(--border); border-radius:14px; color:var(--muted); font:inherit; cursor:pointer;
                  box-shadow:var(--shadow-sm); }
    .more-search:hover{ border-color:var(--primary); }
    .more-grid{ display:grid; grid-template-columns:repeat(2, minmax(0,1fr)); gap:.8rem; }
    .more-card{ display:flex; flex-direction:column; align-items:flex-start; gap:.35rem; min-height:112px; padding:1rem; background:var(--surface);
                border:1px solid var(--border); border-radius:16px; box-shadow:var(--shadow-sm); transition:border-color .12s, transform .1s; }
    .more-card:hover{ border-color:var(--primary); }
    .more-card:active{ transform:scale(.98); }
    .more-ic{ width:44px; height:44px; border-radius:13px; display:inline-flex; align-items:center; justify-content:center; font-size:1.15rem;
              background:var(--primary-soft); color:var(--primary); }
    .more-t{ font-weight:700; font-size:.95rem; line-height:1.25; }
    .more-n{ font-size:.76rem; color:var(--muted); }
    .more-group{ padding:.4rem .4rem .5rem; }
    .more-gt{ display:flex; align-items:center; gap:.55rem; margin:0; padding:.8rem .8rem .4rem; font-size:.78rem; font-weight:700; letter-spacing:.06em;
              text-transform:uppercase; color:var(--muted); }
    .more-link{ display:flex; align-items:center; justify-content:space-between; gap:.6rem; min-height:56px; padding:.6rem .8rem; border-radius:12px; font-size:.97rem; font-weight:600; }
    .more-link i{ color:var(--muted); font-size:.8rem; }
    .more-link:hover, .more-link.is-active{ background:var(--primary-soft); color:var(--primary); }
    [dir="rtl"] .more-link i{ transform:scaleX(-1); }
    /* "Setup": the group's set-once pages, collapsed under its daily ones (native <details>: no script, works on any phone). */
    .more-setup{ margin-top:.2rem; border-top:1px dashed var(--border); }
    .more-setup > summary{ list-style:none; display:flex; align-items:center; gap:.55rem; min-height:52px; padding:.6rem .8rem; cursor:pointer;
                           font-size:.8rem; font-weight:700; color:var(--muted); }
    .more-setup > summary::-webkit-details-marker{ display:none; }
    .more-setup-n{ margin-inline-start:auto; font-size:.74rem; font-weight:600; opacity:.8; }
    .more-setup-caret{ font-size:.72rem; transition:transform .15s; }
    .more-setup[open] .more-setup-caret{ transform:rotate(180deg); }
    @media (min-width: 700px){ .more-grid{ grid-template-columns:repeat(auto-fill, minmax(190px, 1fr)); } }
</style>
