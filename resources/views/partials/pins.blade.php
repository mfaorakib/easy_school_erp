{{--
    Pinned pages ("favourites"): styles + the one script behind the top-bar star, the sidebar's Pinned block, the
    dashboard chips and the phone More page list.

    The server is the source of truth (menu_pins, per user, so phone and desktop agree). This script keeps a copy
    of the list in memory, redraws every place that shows pins from it after each change, and re-syncs the star on
    every Turbo navigation - the top bar is permanent, so the star cannot be re-rendered per page and instead reads
    the new page's <main data-pin-key> (set only on pages that exist in the menu; others get no star).

    Inside a data-turbo-permanent element, like the sidebar and the search overlay, so the script runs once and its
    document-level listeners are never stacked.

    Targets it fills:
      #esPinBtn                  the star in the top bar
      #esPinsWrap / #esPins      the sidebar block (server-rendered first, redrawn here)
      [data-pin-strip="chips"]   compact chips (dashboard)
      [data-pin-strip="rows"]    big tappable rows with an unpin button (phone More page)
    Any [data-pin-toggle="<key>"] element pins/unpins that page when clicked.
--}}
<style>
    .pin-star{ background:none; border:0; color:var(--muted); font-size:1.05rem; width:36px; height:36px; border-radius:9px; cursor:pointer;
               flex-shrink:0; margin-inline-start:.15rem; transition:color .12s, background .12s, transform .1s; }
    .pin-star[hidden]{ display:none; }
    .pin-star:hover{ color:var(--sidebar-active); background:var(--surface-2); }
    .pin-star.is-on{ color:var(--sidebar-active); }
    .pin-star:active{ transform:scale(.9); }

    .nav-pins-wrap{ margin:.15rem .6rem .5rem; padding-bottom:.4rem; border-bottom:1px solid rgba(255,255,255,.08); }
    .nav-pins-wrap[hidden]{ display:none; }
    .nav-pins-head{ display:flex; align-items:center; gap:.5rem; padding:.3rem .65rem; font-size:.66rem; letter-spacing:.08em; text-transform:uppercase;
                    font-weight:600; color:#94a3b8; }
    .nav-pins-head .fa-star{ color:var(--sidebar-active); font-size:.72rem; }
    .nav-pins .pin-row{ display:flex; align-items:center; }
    .nav-pins .pin-row a{ flex:1; min-width:0; margin-inline-end:0; padding-inline-start:1.05rem; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .pin-x{ background:none; border:0; color:#6f8f85; cursor:pointer; width:28px; height:28px; border-radius:7px; font-size:.7rem; opacity:0; flex-shrink:0; }
    .pin-row:hover .pin-x, .pin-x:focus-visible{ opacity:1; }
    .pin-x:hover{ color:#fff; background:rgba(255,255,255,.1); }
    .nav-filtering .nav-pins-wrap{ display:none; }

    .pin-strip{ display:flex; flex-wrap:wrap; gap:.5rem; margin-bottom:1.1rem; }
    .pin-strip[hidden]{ display:none; }
    .pin-chip{ display:inline-flex; align-items:center; gap:.45rem; min-height:38px; padding:.4rem .85rem; border:1px solid var(--border); background:var(--surface);
               border-radius:999px; font-size:.84rem; font-weight:600; box-shadow:var(--shadow-sm); transition:border-color .12s; }
    .pin-chip i{ color:var(--sidebar-active); font-size:.74rem; }
    .pin-chip:hover{ border-color:var(--primary); }

    .pin-rows{ display:block; margin-bottom:1rem; }
    .pin-rows[hidden]{ display:none; }
    .pin-rows .more-gt i{ color:var(--sidebar-active); }
    .pin-line{ display:flex; align-items:center; }
    .pin-line .more-link{ flex:1; min-width:0; }
    .pin-x2{ background:none; border:0; color:var(--muted); width:44px; height:44px; border-radius:10px; cursor:pointer; flex-shrink:0; }
    .pin-x2:hover{ color:var(--danger); background:var(--danger-soft); }

    @media (max-width: 900px){ .pin-star{ width:44px; height:44px; } }
</style>

<div id="esPinsData" hidden data-turbo-permanent
     data-pins="{{ json_encode($pins->map(fn ($p) => ['key' => $p['key'], 'label' => $p['label'], 'path' => $p['path'], 'url' => $p['url'], 'icon' => $p['icon']])->values(), JSON_UNESCAPED_UNICODE) }}"
     data-cfg="{{ json_encode([
         'toggle' => route('pins.toggle'),
         'csrf' => csrf_token(),
         'pin' => __('pn.pin'), 'unpin' => __('pn.unpin'), 'unpinNamed' => __('pn.unpin_named', ['name' => ':name']),
         'failed' => __('pn.failed'), 'title' => __('pn.pinned'), 'error' => __('ui.error'), 'close' => __('ui.close'),
     ], JSON_UNESCAPED_UNICODE) }}">
    <script id="esPinsScript">
    (function () {
        var root = document.getElementById('esPinsData');
        if (!root) return;
        var CFG = {}, state = { pins: [] };
        try { CFG = JSON.parse(root.getAttribute('data-cfg') || '{}'); } catch (e) {}
        try { state.pins = JSON.parse(root.getAttribute('data-pins') || '[]') || []; } catch (e) {}
        var busy = false;

        function el(tag, cls, text) {
            var n = document.createElement(tag);
            if (cls) n.className = cls;
            if (text != null) n.textContent = text;
            return n;
        }
        function icon(cls) { var i = el('i', cls); i.setAttribute('aria-hidden', 'true'); return i; }
        function isPinned(key) { return state.pins.some(function (p) { return p.key === key; }); }
        function currentKey() { var m = document.querySelector('main.content'); return m ? m.getAttribute('data-pin-key') : null; }
        function unpinLabel(name) { return (CFG.unpinNamed || '').replace(':name', name); }

        // ---- the star in the top bar -------------------------------------------------------------
        function syncStar() {
            var btn = document.getElementById('esPinBtn');
            if (!btn) return;
            var key = currentKey();
            if (!key) { btn.hidden = true; return; }       // not a menu page: nothing to pin
            var on = isPinned(key);
            btn.hidden = false;
            btn.setAttribute('data-pin-toggle', key);
            btn.setAttribute('aria-pressed', on ? 'true' : 'false');
            btn.title = on ? CFG.unpin : CFG.pin;
            btn.setAttribute('aria-label', btn.title);
            btn.classList.toggle('is-on', on);
            var i = btn.querySelector('i');
            if (i) i.className = (on ? 'fa-solid' : 'fa-regular') + ' fa-star';
        }

        // ---- sidebar block ------------------------------------------------------------------------
        function renderSidebar() {
            var wrap = document.getElementById('esPinsWrap'), nav = document.getElementById('esPins');
            if (!wrap || !nav) return;
            var here = location.pathname;
            nav.textContent = '';
            state.pins.forEach(function (p) {
                var row = el('div', 'pin-row');
                var a = el('a', '', p.label);
                a.href = p.url;
                try { if (new URL(p.url, location.origin).pathname === here) a.classList.add('active'); } catch (e) {}
                row.appendChild(a);
                var x = el('button', 'pin-x');
                x.type = 'button';
                x.setAttribute('data-pin-toggle', p.key);
                x.setAttribute('aria-label', unpinLabel(p.label));
                x.appendChild(icon('fa-solid fa-xmark'));
                row.appendChild(x);
                nav.appendChild(row);
            });
            wrap.hidden = state.pins.length === 0;
        }

        // ---- dashboard chips and More-page rows --------------------------------------------------
        function renderStrips() {
            document.querySelectorAll('[data-pin-strip]').forEach(function (strip) {
                var rows = strip.getAttribute('data-pin-strip') === 'rows';
                strip.textContent = '';
                strip.hidden = state.pins.length === 0;
                if (!state.pins.length) return;

                if (rows) {
                    var card = el('div', 'card more-group');
                    var h = el('h2', 'more-gt');
                    h.appendChild(icon('fa-solid fa-star'));
                    h.appendChild(document.createTextNode(CFG.title || ''));
                    card.appendChild(h);
                    state.pins.forEach(function (p) {
                        var line = el('div', 'pin-line');
                        var a = el('a', 'more-link');
                        a.href = p.url;
                        a.appendChild(el('span', '', p.label));
                        a.appendChild(icon('fa-solid fa-chevron-right'));
                        line.appendChild(a);
                        var x = el('button', 'pin-x2');
                        x.type = 'button';
                        x.setAttribute('data-pin-toggle', p.key);
                        x.setAttribute('aria-label', unpinLabel(p.label));
                        x.appendChild(icon('fa-solid fa-xmark'));
                        line.appendChild(x);
                        card.appendChild(line);
                    });
                    strip.appendChild(card);
                } else {
                    state.pins.forEach(function (p) {
                        var a = el('a', 'pin-chip');
                        a.href = p.url;
                        a.appendChild(icon('fa-solid fa-star'));
                        a.appendChild(el('span', '', p.label));
                        strip.appendChild(a);
                    });
                }
            });
        }

        function renderAll() { syncStar(); renderSidebar(); renderStrips(); }

        // ---- a small toast (the server-rendered ones only exist after a full page load) -----------
        function toast(msg) {
            var stack = document.getElementById('esToastStack');
            if (!stack) {
                stack = el('div', 'toast-stack');
                stack.id = 'esToastStack';
                stack.setAttribute('aria-live', 'polite');
                document.body.appendChild(stack);
            }
            var t = el('div', 'toast toast-error');
            var ic = el('span', 'toast-icon'); ic.appendChild(icon('fa-solid fa-xmark')); t.appendChild(ic);
            var body = el('div', 'toast-body');
            body.appendChild(el('div', 'toast-title', CFG.error || ''));
            body.appendChild(el('div', 'toast-msg', msg));
            t.appendChild(body);
            var close = el('button', 'toast-close', '×');
            close.type = 'button';
            close.setAttribute('aria-label', CFG.close || 'Close');
            close.addEventListener('click', function () { t.remove(); });
            t.appendChild(close);
            stack.appendChild(t);
            setTimeout(function () { t.classList.add('show'); }, 30);
            setTimeout(function () { t.classList.remove('show'); setTimeout(function () { t.remove(); }, 350); }, 5000);
        }

        // ---- pin / unpin --------------------------------------------------------------------------
        function toggle(key) {
            if (busy) return;
            busy = true;
            fetch(CFG.toggle, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CFG.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ key: key })
            })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                .then(function (res) {
                    if (!res.ok) {
                        var m = res.d && res.d.errors && res.d.errors.key ? res.d.errors.key[0] : (res.d && res.d.message) || CFG.failed;
                        toast(m);
                        return;
                    }
                    state.pins = res.d.pins || [];
                    renderAll();
                })
                .catch(function () { toast(CFG.failed); })
                .then(function () { busy = false; });
        }

        document.addEventListener('click', function (e) {
            var t = e.target && e.target.closest ? e.target.closest('[data-pin-toggle]') : null;
            if (!t) return;
            e.preventDefault();
            e.stopPropagation();
            toggle(t.getAttribute('data-pin-toggle'));
        });

        // The top bar is permanent, so the star (and the strips in the new page) are re-synced per navigation.
        document.addEventListener('turbo:load', renderAll);
        renderAll();

        // The search overlay shows pins when its box is empty.
        window.EsPins = { list: function () { return state.pins.slice(); } };
    })();
    </script>
</div>
