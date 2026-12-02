{{--
    Top-bar search overlay: one box for students, staff and menu pages.

    - Pages are matched here in the browser, from /search/pages (the sidebar's own
      link index, fetched once and kept for the tab), using the same multi-language
      keywords as the sidebar search - so "হাজিরা" and "attendance" both find it.
    - People come from /search (permission gated server side).
    - Opens with Ctrl/Cmd+K, "/" (when not typing), or the top-bar button; closes with
      Esc, the backdrop or the X. Up/Down move, Enter opens.
    - Recently opened results are shown when the box is empty.

    The element is data-turbo-permanent and its script runs once, exactly like the
    sidebar/topbar in the layout: re-running it on every Turbo navigation would stack
    duplicate document-level key handlers.
--}}
<style>
    .gs-trigger{ display:inline-flex; align-items:center; gap:.5rem; height:34px; padding:0 .6rem; background:var(--surface-2);
                 border:1px solid var(--border); border-radius:9px; color:var(--muted); cursor:pointer; font:inherit; font-size:.82rem;
                 min-width:180px; transition:border-color .12s,color .12s,background .12s; }
    .gs-trigger:hover{ border-color:var(--primary); color:var(--text); }
    .gs-trigger .gs-trigger-text{ flex:1; text-align:start; }
    .gs-kbd{ font-family:inherit; font-size:.68rem; padding:.1rem .35rem; border:1px solid var(--border); border-radius:5px; background:var(--surface); color:var(--muted); }

    body.gs-open{ overflow:hidden; }
    .gs-overlay[hidden]{ display:none; }
    .gs-overlay{ position:fixed; inset:0; z-index:200; display:flex; align-items:flex-start; justify-content:center; padding:8vh 1rem 1rem; }
    .gs-backdrop{ position:absolute; inset:0; background:rgba(8,20,17,.55); backdrop-filter:blur(2px); }
    .gs-panel{ position:relative; width:min(640px,100%); max-height:min(78vh,640px); display:flex; flex-direction:column;
               background:var(--surface); color:var(--text); border:1px solid var(--border); border-radius:16px; box-shadow:var(--shadow-lg); overflow:hidden; }
    .gs-head{ display:flex; align-items:center; gap:.65rem; padding:.7rem .9rem; border-bottom:1px solid var(--border); }
    .gs-head > i{ color:var(--muted); }
    .gs-head input{ flex:1; min-width:0; background:none; border:0; padding:.35rem 0; font-size:1rem; color:var(--text); box-shadow:none; }
    .gs-head input:focus{ outline:none; box-shadow:none; border:0; }
    /* type="search" brings its own clear "×"; ours (the close button) is right beside it, so drop the duplicate. */
    .gs-head input::-webkit-search-cancel-button, .gs-head input::-webkit-search-decoration{ -webkit-appearance:none; display:none; }
    .gs-x{ background:none; border:1px solid var(--border); color:var(--muted); width:34px; height:34px; border-radius:9px; cursor:pointer; flex-shrink:0; }
    .gs-x:hover{ color:var(--text); border-color:var(--primary); }
    .gs-body{ overflow-y:auto; padding:.4rem .4rem .6rem; -webkit-overflow-scrolling:touch; }
    .gs-sec{ display:flex; align-items:center; justify-content:space-between; padding:.7rem .6rem .3rem; font-size:.68rem; font-weight:700;
             text-transform:uppercase; letter-spacing:.07em; color:var(--muted); }
    .gs-sec button{ background:none; border:0; color:var(--primary); font:inherit; font-size:.72rem; cursor:pointer; text-transform:none; letter-spacing:0; }
    .gs-row{ display:flex; align-items:center; gap:.4rem; border-radius:10px; }
    .gs-item{ flex:1; min-width:0; display:flex; align-items:center; gap:.7rem; padding:.55rem .6rem; border-radius:10px; color:var(--text); }
    .gs-item:hover, .gs-item.is-active{ background:var(--primary-soft); }
    .gs-av{ width:36px; height:36px; flex-shrink:0; border-radius:50%; display:inline-flex; align-items:center; justify-content:center;
            background:var(--primary); color:#fff; font-weight:700; font-size:.85rem; }
    .gs-av.is-page{ background:var(--surface-2); color:var(--primary); border:1px solid var(--border); border-radius:10px; }
    .gs-av.is-staff{ background:#a85a12; }
    .gs-txt{ min-width:0; display:flex; flex-direction:column; }
    .gs-title{ font-size:.9rem; font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .gs-sub{ font-size:.76rem; color:var(--muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .gs-hint{ font-size:.74rem; color:var(--primary); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .gs-act{ flex-shrink:0; display:inline-flex; align-items:center; gap:.35rem; padding:.4rem .65rem; margin-inline-end:.3rem; border:1px solid var(--border);
             border-radius:9px; font-size:.76rem; font-weight:600; color:var(--primary); background:var(--surface); }
    .gs-act:hover{ border-color:var(--primary); background:var(--primary-soft); }
    .gs-note{ padding:1.1rem .8rem; text-align:center; color:var(--muted); font-size:.85rem; }

    @media (max-width: 900px){
        .gs-trigger{ min-width:44px; width:44px; height:44px; padding:0; justify-content:center; }
        .gs-trigger .gs-trigger-text, .gs-trigger .gs-kbd{ display:none; }
        /* Phone: a full-height sheet, not a floating card, so the keyboard has room and results are easy to reach. */
        .gs-overlay{ padding:0; }
        .gs-panel{ width:100%; max-height:none; height:100%; border-radius:0; border:0; }
        .gs-head input{ font-size:16px; }          /* iOS zooms the page on focus when a field is under 16px */
        .gs-x{ width:44px; height:44px; }
        .gs-item{ min-height:56px; }
        .gs-act span{ display:none; }              /* icon-only quick action on a narrow row */
        .gs-act{ width:44px; height:44px; justify-content:center; }
    }
</style>

<div id="gsOverlay" class="gs-overlay" hidden data-turbo-permanent
     data-url="{{ route('search') }}" data-pages-url="{{ route('search.pages') }}"
     data-key="{{ auth()->id() }}:{{ app()->getLocale() }}"
     data-ui="{{ json_encode([
         'hint' => __('gs.hint'),
         'min' => __('gs.min_chars'),
         'searching' => __('gs.searching'),
         'none' => __('gs.no_results', ['q' => '{q}']),
         'error' => __('gs.error'),
         'students' => __('gs.students'),
         'staff' => __('gs.staff'),
         'pages' => __('gs.pages'),
         'recent' => __('gs.recent'),
         'pinned' => __('pn.pinned'),
         'clear' => __('gs.clear_recent'),
     ], JSON_UNESCAPED_UNICODE) }}">
    <div class="gs-backdrop" data-gs-close></div>
    <div class="gs-panel" role="dialog" aria-modal="true" aria-label="{{ __('gs.open') }}">
        <div class="gs-head">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" id="gsInput" autocomplete="off" autocapitalize="off" spellcheck="false"
                   placeholder="{{ __('gs.placeholder') }}" aria-label="{{ __('gs.open') }}">
            <button type="button" class="gs-x" data-gs-close aria-label="{{ __('gs.close') }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="gs-body" id="gsBody" aria-live="polite"></div>
    </div>

    <script id="esGlobalSearch">
    (function () {
        var root = document.getElementById('gsOverlay');
        var input = document.getElementById('gsInput');
        var body = document.getElementById('gsBody');
        if (!root || !input || !body) return;

        var T = {};
        try { T = JSON.parse(root.getAttribute('data-ui') || '{}'); } catch (e) {}
        var PEOPLE_URL = root.getAttribute('data-url');
        var PAGES_URL = root.getAttribute('data-pages-url');
        var KEY = root.getAttribute('data-key') || '';          // user + locale: a shared browser must not reuse another person's index
        var RECENT_KEY = 'es:gs:recent:' + KEY;
        var PAGES_KEY = 'es:gs:pages:' + KEY;

        var pages = null, pagesPromise = null;
        var people = { q: '', state: 'idle', students: [], staff: [] };   // state: idle | loading | done | error
        var ctrl = null, timer = null, seq = 0, active = -1;

        function el(tag, cls, text) {
            var n = document.createElement(tag);
            if (cls) n.className = cls;
            if (text != null) n.textContent = text;
            return n;
        }
        function initial(s) { return (Array.from(String(s || '?').trim())[0] || '?').toUpperCase(); }

        // ---- recents --------------------------------------------------------
        function getRecents() {
            try { return JSON.parse(localStorage.getItem(RECENT_KEY) || '[]') || []; } catch (e) { return []; }
        }
        function saveRecent(item) {
            try {
                var list = getRecents().filter(function (r) { return r.url !== item.url; });
                list.unshift(item);
                localStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, 5)));
            } catch (e) {}
        }
        function clearRecents() { try { localStorage.removeItem(RECENT_KEY); } catch (e) {} }

        // ---- menu pages (client side) ---------------------------------------
        function loadPages() {
            if (pages) return Promise.resolve(pages);
            if (pagesPromise) return pagesPromise;
            try {
                var cached = sessionStorage.getItem(PAGES_KEY);
                if (cached) { pages = JSON.parse(cached); return Promise.resolve(pages); }
            } catch (e) {}
            pagesPromise = fetch(PAGES_URL, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { if (!r.ok) throw new Error('pages'); return r.json(); })
                .then(function (list) {
                    pages = Array.isArray(list) ? list : [];
                    try { sessionStorage.setItem(PAGES_KEY, JSON.stringify(pages)); } catch (e) {}
                    return pages;
                })
                .catch(function () { pagesPromise = null; return []; });
            return pagesPromise;
        }
        function matchPages(q) {
            var tokens = q.toLowerCase().split(/\s+/).filter(Boolean);
            if (!tokens.length || !pages) return [];
            var hits = [];
            pages.forEach(function (p) {
                var hay = ((p.label || '') + ' ' + (p.keywords || '') + ' ' + (p.path || '')).toLowerCase();
                if (tokens.every(function (t) { return hay.indexOf(t) !== -1; })) {
                    // Label hits outrank keyword/path hits; a label that STARTS with the text outranks the rest.
                    var label = (p.label || '').toLowerCase();
                    hits.push({ p: p, s: label.indexOf(tokens[0]) === 0 ? 0 : (label.indexOf(tokens[0]) !== -1 ? 1 : 2) });
                }
            });
            hits.sort(function (a, b) { return a.s - b.s; });
            return hits.map(function (h) { return h.p; });
        }

        // ---- people (server side) -------------------------------------------
        function fetchPeople(q) {
            if (ctrl) ctrl.abort();
            ctrl = ('AbortController' in window) ? new AbortController() : null;
            var mine = ++seq;
            people = { q: q, state: 'loading', students: [], staff: [] };
            fetch(PEOPLE_URL + '?q=' + encodeURIComponent(q), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: ctrl ? ctrl.signal : undefined
            })
                .then(function (r) { if (!r.ok) throw new Error('people'); return r.json(); })
                .then(function (d) {
                    if (mine !== seq) return;     // a newer keystroke already replaced this query
                    people = { q: q, state: 'done', students: d.students || [], staff: d.staff || [] };
                    render();
                })
                .catch(function (e) {
                    if (e && e.name === 'AbortError') return;
                    if (mine !== seq) return;
                    people = { q: q, state: 'error', students: [], staff: [] };
                    render();
                });
        }

        // ---- rendering -------------------------------------------------------
        function section(title, extra) {
            var h = el('div', 'gs-sec');
            h.appendChild(el('span', '', title));
            if (extra) h.appendChild(extra);
            body.appendChild(h);
        }
        function note(text) { body.appendChild(el('div', 'gs-note', text)); }

        function row(kind, data) {
            var wrap = el('div', 'gs-row');
            var a = el('a', 'gs-item');
            a.href = data.url;
            a.setAttribute('data-kind', kind);
            a.setAttribute('data-label', data.label || '');
            a.setAttribute('data-sub', data.sub || '');

            var av = el('span', 'gs-av' + (kind === 'page' ? ' is-page' : (kind === 'staff' ? ' is-staff' : '')));
            if (kind === 'page') {
                var ic = el('i', data.icon || 'fa-solid fa-file');
                ic.setAttribute('aria-hidden', 'true');
                av.appendChild(ic);
            } else {
                av.textContent = initial(data.label);
            }
            a.appendChild(av);

            var txt = el('span', 'gs-txt');
            txt.appendChild(el('span', 'gs-title', data.label));
            if (data.sub) txt.appendChild(el('span', 'gs-sub', data.sub));
            if (data.hint) txt.appendChild(el('span', 'gs-hint', data.hint));
            a.appendChild(txt);
            wrap.appendChild(a);

            (data.actions || []).forEach(function (act) {
                var b = el('a', 'gs-act');
                b.href = act.url;
                b.title = act.label;
                b.setAttribute('aria-label', act.label);
                var i2 = el('i', act.icon || 'fa-solid fa-arrow-right');
                i2.setAttribute('aria-hidden', 'true');
                b.appendChild(i2);
                b.appendChild(el('span', '', act.label));
                wrap.appendChild(b);
            });
            body.appendChild(wrap);
        }

        function render() {
            var q = input.value.trim();
            body.textContent = '';
            active = -1;

            if (!q) {
                // Pinned pages first (the user chose them), then what was opened lately.
                var pins = (window.EsPins && window.EsPins.list()) || [];
                if (pins.length) {
                    section(T.pinned);
                    pins.forEach(function (p) { row('page', { label: p.label, sub: p.path, url: p.url, icon: p.icon }); });
                }
                var rec = getRecents();
                if (rec.length) {
                    var clear = el('button', '', T.clear || 'Clear');
                    clear.type = 'button';
                    clear.setAttribute('data-gs-clear', '');
                    section(T.recent, clear);
                    rec.forEach(function (r) { row(r.kind || 'page', r); });
                }
                if (!pins.length && !rec.length) {
                    note(T.hint);
                }
                return;
            }

            var shown = 0;

            if (q.length >= 2) {
                if (people.q === q && people.state === 'done') {
                    if (people.students.length) { section(T.students); people.students.forEach(function (s) { row('student', s); }); shown += people.students.length; }
                    if (people.staff.length) { section(T.staff); people.staff.forEach(function (s) { row('staff', s); }); shown += people.staff.length; }
                } else if (people.q === q && people.state === 'loading') {
                    section(T.students); note(T.searching);
                } else if (people.q === q && people.state === 'error') {
                    note(T.error);
                }
            } else {
                note(T.min);
            }

            var hits = matchPages(q).slice(0, 6);
            if (hits.length) {
                section(T.pages);
                hits.forEach(function (p) { row('page', { label: p.label, sub: p.path, url: p.url, icon: p.icon }); });
                shown += hits.length;
            }

            if (!shown && !(people.q === q && people.state === 'loading') && people.state !== 'error') {
                // Nothing on this page of results and nothing still on the way.
                body.textContent = '';
                note((T.none || '').replace('{q}', q));
            }
        }

        function onInput() {
            var q = input.value.trim();
            clearTimeout(timer);
            if (q.length >= 2) {
                people = { q: q, state: 'loading', students: [], staff: [] };
                timer = setTimeout(function () { fetchPeople(q); }, 220);   // let a typist finish a word before asking the server
            } else {
                if (ctrl) ctrl.abort();
                seq++;
                people = { q: '', state: 'idle', students: [], staff: [] };
            }
            render();
        }

        // ---- open / close ----------------------------------------------------
        function openGs() {
            root.hidden = false;
            document.body.classList.add('gs-open');
            input.value = '';
            people = { q: '', state: 'idle', students: [], staff: [] };
            render();
            loadPages().then(function () { if (!root.hidden && input.value.trim()) render(); });
            setTimeout(function () { input.focus(); }, 0);
        }
        function closeGs() {
            root.hidden = true;
            document.body.classList.remove('gs-open');
            if (ctrl) ctrl.abort();
            clearTimeout(timer);
        }

        function items() { return body.querySelectorAll('a.gs-item'); }
        function setActive(i) {
            var list = items();
            if (!list.length) { active = -1; return; }
            active = (i + list.length) % list.length;
            list.forEach(function (n, idx) { n.classList.toggle('is-active', idx === active); });
            list[active].scrollIntoView({ block: 'nearest' });
        }
        function isTyping(t) {
            return t && (/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || t.isContentEditable);
        }

        input.addEventListener('input', onInput);

        document.addEventListener('click', function (e) {
            var t = e.target;
            if (!t || !t.closest) return;
            if (t.closest('[data-gs-open]')) { e.preventDefault(); openGs(); return; }
            if (t.closest('[data-gs-close]')) { closeGs(); return; }
            if (t.closest('[data-gs-clear]')) { clearRecents(); render(); return; }

            var link = t.closest('#gsBody a.gs-item');
            if (link) {
                saveRecent({
                    kind: link.getAttribute('data-kind'), label: link.getAttribute('data-label'),
                    sub: link.getAttribute('data-sub'), url: link.getAttribute('href')
                });
            }
            // Any link followed from the sheet leaves the page, so the sheet must not stay up over the next one.
            if (t.closest('#gsBody a') && !e.ctrlKey && !e.metaKey && !e.shiftKey) { closeGs(); }
        });

        document.addEventListener('keydown', function (e) {
            // A phonetic Bengali/Arabic keyboard confirms a word with Enter/arrows: those keys belong to the IME, not to us.
            if (e.isComposing || e.keyCode === 229) return;
            var k = (e.key || '').toLowerCase();

            if ((e.ctrlKey || e.metaKey) && k === 'k') { e.preventDefault(); root.hidden ? openGs() : closeGs(); return; }
            if (root.hidden) {
                if (k === '/' && !e.ctrlKey && !e.metaKey && !e.altKey && !isTyping(e.target)) { e.preventDefault(); openGs(); }
                return;
            }
            if (k === 'escape') { e.preventDefault(); closeGs(); return; }
            if (k === 'arrowdown') { e.preventDefault(); setActive(active + 1); return; }
            if (k === 'arrowup') { e.preventDefault(); setActive(active - 1); return; }
            if (k === 'enter') {
                var list = items();
                var target = list[active >= 0 ? active : 0];
                if (target) { e.preventDefault(); target.click(); }
            }
        });

        // A Turbo visit started from anywhere else (a link on the page behind) also dismisses it.
        document.addEventListener('turbo:visit', closeGs);
    })();
    </script>
</div>
