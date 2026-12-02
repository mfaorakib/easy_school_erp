<script>
    // Push-notification opt-in for guardians/students — the same per-device
    // subscription flow the staff layout uses, so a parent can actually receive
    // the fee-due reminders and payment confirmations the app sends. The
    // #pushToggle button lives in the app bar; the dashboard's push card
    // drives that same button, so there is one subscription path.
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
            btn.setAttribute('aria-label', btn.title);
        }

        navigator.serviceWorker.ready.then(function (reg) {
            if (Notification.permission === 'denied') return; // stay hidden — explicitly blocked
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

    // Light/dark theme toggle, persisted per-browser. The saved choice is
    // applied in <head> before first paint; this only wires the button.
    (function () {
        var root = document.documentElement;
        var btn = document.getElementById('themeToggle');
        if (!btn) return;
        var KEY = 'es-theme';

        function isDark() {
            return root.getAttribute('data-theme') === 'dark'
                || (!root.hasAttribute('data-theme') && window.matchMedia('(prefers-color-scheme: dark)').matches);
        }
        function sync() {
            btn.innerHTML = isDark()
                ? '<i class="fa-solid fa-sun" aria-hidden="true"></i>'
                : '<i class="fa-solid fa-moon" aria-hidden="true"></i>';
        }
        sync();

        btn.addEventListener('click', function () {
            var next = isDark() ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            try { localStorage.setItem(KEY, next); } catch (e) {}
            sync();
        });
    })();

    // "More" bottom sheet (phones). A native <dialog>: focus is trapped and
    // Esc closes it for free; tapping the dimmed area closes it too.
    (function () {
        var dlg = document.getElementById('moreSheet');
        if (!dlg) return;
        var openers = document.querySelectorAll('[data-open-sheet]');
        var closers = dlg.querySelectorAll('[data-close-sheet]');

        function open() {
            if (typeof dlg.showModal === 'function') { dlg.showModal(); } else { dlg.setAttribute('open', ''); }
            openers.forEach(function (o) { o.setAttribute('aria-expanded', 'true'); });
        }
        function close() {
            if (typeof dlg.close === 'function') { dlg.close(); } else { dlg.removeAttribute('open'); }
        }

        openers.forEach(function (o) { o.addEventListener('click', open); });
        closers.forEach(function (c) { c.addEventListener('click', close); });
        dlg.addEventListener('click', function (e) { if (e.target === dlg) close(); });
        dlg.addEventListener('close', function () {
            openers.forEach(function (o) { o.setAttribute('aria-expanded', 'false'); });
        });
        // Coming back via the browser's back/forward cache must not show a stale open sheet.
        window.addEventListener('pageshow', function () { if (dlg.open) close(); });
    })();
</script>
