<style>
        .err{ width:100%; max-width:30rem; margin:1.5rem auto; text-align:center; background:var(--surface); border:1px solid var(--border); border-radius:18px; padding:2rem 1.5rem;
              box-shadow:0 20px 45px -20px rgba(32,41,31,.35); }
        .err .ic{ width:4rem; height:4rem; margin:0 auto 1rem; border-radius:50%; display:grid; place-items:center; font-size:1.7rem; background:var(--primary-soft); color:var(--primary); }
        .err .code{ font-size:.8rem; font-weight:700; letter-spacing:.12em; color:var(--muted); }
        .err h1{ margin:.25rem 0 .5rem; font-size:1.45rem; }
        .err p{ margin:0 0 1.4rem; color:var(--muted); line-height:1.55; }
        .err .row{ display:flex; gap:.6rem; justify-content:center; flex-wrap:wrap; }
        .err a, .err button{ display:inline-flex; align-items:center; justify-content:center; gap:.45rem; min-height:44px; padding:0 1.1rem; border-radius:10px;
                             font:inherit; font-weight:600; font-size:.9rem; cursor:pointer; text-decoration:none; border:1px solid var(--border); background:transparent; color:var(--text); }
        .err a.primary{ background:var(--primary); border-color:var(--primary); color:#fff; }
        .err a.primary:hover{ background:var(--primary-2); }
        .err a:not(.primary):hover, .err button:hover{ border-color:var(--primary); color:var(--primary); }
        @media (max-width:420px){ .err .row > *{ flex:1 1 100%; } }
</style>
