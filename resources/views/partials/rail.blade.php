{{--
    Desktop icon rail: the sidebar collapsed to a ~68px column of icons, so wide tables get the room back.

    - Toggle: the button beside the school name (#esRailToggle). The choice is a layout preference of this browser,
      kept in localStorage and applied by a one-line script in <head> BEFORE the first paint (a collapsed menu must
      not flash open and shrink).
    - In the rail every top-level section is just its coloured icon (name on hover). Clicking one opens a flyout - a
      full-height panel beside the rail with that section's groups and links, exactly the full sidebar's accordion.
      The Pinned block works the same way from its star. Dashboard is its icon; the search field is its magnifier,
      which opens the top-bar search.
    - The flyout is deliberately NOT driven by the accordion's `.open` class: the server marks the section you are in
      `.open` on every page, and that would throw a panel over the page on each navigation. It has its own
      `.rail-open`, set only by a click and cleared by a click elsewhere, Escape, a link, or any navigation.
    - Desktop only (>= 901px). On a phone the bottom tab bar + More page are the menu, so none of this applies.

    Inside a data-turbo-permanent element: runs once, its document-level handlers are never stacked.
    The styles are in partials/rail-style.blade.php, included in <head> so there is no flash on load.
--}}

<div id="esRailData" hidden data-turbo-permanent
     data-l="{{ json_encode(['collapse' => __('rl.collapse'), 'expand' => __('rl.expand')], JSON_UNESCAPED_UNICODE) }}">
    <script id="esRailScript">
    (function () {
        var root = document.documentElement;
        var KEY = 'es:rail';
        var mq = window.matchMedia('(min-width: 901px)');
        var sidebar = document.getElementById('esSidebar');
        var toggleBtn = document.getElementById('esRailToggle');
        var data = document.getElementById('esRailData');
        if (!sidebar || !toggleBtn || !data) return;
        var L = {};
        try { L = JSON.parse(data.getAttribute('data-l') || '{}'); } catch (e) {}

        function isRail() { return root.classList.contains('es-rail') && mq.matches; }
        function topGroups() { return sidebar.querySelectorAll(':scope > .acc-group'); }

        function closeFlyouts() {
            topGroups().forEach(function (g) { g.classList.remove('rail-open'); });
            var wrap = document.getElementById('esPinsWrap');
            if (wrap) wrap.classList.remove('rail-open');
            var head = document.getElementById('esPinsHead');
            if (head) head.setAttribute('aria-expanded', 'false');
        }

        // Tooltips only while collapsed: with the labels showing they would just repeat them.
        function setTitle(el, text) {
            if (!el) return;
            if (isRail() && text) el.setAttribute('title', text); else el.removeAttribute('title');
        }
        function syncTitles() {
            topGroups().forEach(function (g) {
                var t = g.querySelector(':scope > .acc-header .acc-title');
                setTitle(g.querySelector(':scope > .acc-header'), t ? t.textContent.trim() : '');
            });
            var dash = sidebar.querySelector('.nav-toplink');
            setTitle(dash, dash ? dash.textContent.trim() : '');
            var search = sidebar.querySelector('.nav-search');
            var input = document.getElementById('navSearch');
            setTitle(search, input ? input.getAttribute('placeholder') : '');
            var head = document.getElementById('esPinsHead');
            setTitle(head, head ? head.textContent.trim() : '');
        }
        function syncToggle() {
            var rail = isRail();
            var label = rail ? L.expand : L.collapse;
            toggleBtn.setAttribute('aria-pressed', rail ? 'true' : 'false');
            if (label) { toggleBtn.setAttribute('title', label); toggleBtn.setAttribute('aria-label', label); }
        }

        // Leaving the rail: the section you are in is open again (the rail never uses .open, but the accordion may have moved it).
        function reopenActive() {
            topGroups().forEach(function (g) {
                var on = g.classList.contains('is-active');
                g.classList.toggle('open', on);
                var h = g.querySelector(':scope > .acc-header');
                if (h) h.setAttribute('aria-expanded', on ? 'true' : 'false');
            });
        }

        function setRail(on) {
            root.classList.toggle('es-rail', on);
            try { localStorage.setItem(KEY, on ? '1' : '0'); } catch (e) {}
            closeFlyouts();
            if (!on) reopenActive();
            syncTitles();
            syncToggle();
        }

        toggleBtn.addEventListener('click', function () { setRail(!root.classList.contains('es-rail')); });

        document.addEventListener('click', function (e) {
            if (!isRail()) return;
            var t = e.target;
            if (!t || !t.closest) return;

            // A section icon: open its flyout (closing any other), or close it if it was open.
            var header = t.closest('#esSidebar > .acc-group > .acc-header');
            if (header) {
                var g = header.parentElement;
                var willOpen = !g.classList.contains('rail-open');
                closeFlyouts();
                if (willOpen) g.classList.add('rail-open');
                return;
            }
            // The Pinned star.
            var pinsHead = t.closest('#esPinsHead');
            if (pinsHead) {
                var wrap = document.getElementById('esPinsWrap');
                var open = !wrap.classList.contains('rail-open');
                closeFlyouts();
                if (open) { wrap.classList.add('rail-open'); pinsHead.setAttribute('aria-expanded', 'true'); }
                return;
            }
            // The search magnifier opens the top-bar search.
            if (t.closest('#esSidebar .nav-search')) {
                closeFlyouts();
                var trigger = document.querySelector('[data-gs-open]');
                if (trigger) trigger.click();
                return;
            }
            // Inside an open flyout: a link closes it (the page is changing), anything else (sub-group, Setup) stays.
            if (t.closest('.acc-group.rail-open, .nav-pins-wrap.rail-open')) {
                if (t.closest('a')) closeFlyouts();
                return;
            }
            closeFlyouts();   // a click anywhere else
        });

        document.addEventListener('keydown', function (e) {
            if ((e.key === 'Escape' || e.key === 'Esc') && isRail()) closeFlyouts();
        });

        // Every Turbo navigation: a flyout never survives it, and the new page's sidebar state is re-labelled.
        document.addEventListener('turbo:load', function () { closeFlyouts(); syncTitles(); syncToggle(); });

        // Resizing across the 900px line (a tablet rotating, a window narrowed).
        var onResize = function () {
            closeFlyouts();
            if (!isRail()) reopenActive();
            syncTitles();
            syncToggle();
        };
        if (mq.addEventListener) mq.addEventListener('change', onResize); else if (mq.addListener) mq.addListener(onResize);

        syncTitles();
        syncToggle();
    })();
    </script>
</div>
