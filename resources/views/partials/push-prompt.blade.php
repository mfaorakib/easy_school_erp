{{--
    Push opt-in card.

    The header already has a bell toggle, but it is an icon with no words, so
    nobody pressed it -- the app had VAPID keys, a service worker and
    notifications wired up, and zero subscriptions to send them to. This card
    says what the notifications are for before the browser's own permission
    prompt appears, which matters because a "Block" is permanent and cannot be
    undone from the page.

    It drives the SAME #pushToggle button the layout already wires up, so there
    is one subscription path, not two that can drift apart.

    Shown only when there is something to decide: hidden once subscribed, when
    permission is already denied (asking again cannot work), and for a week
    after "Not now".
--}}
<div class="card push-prompt" id="pushPrompt" hidden>
    <div class="push-prompt-icon" aria-hidden="true"><i class="fa-solid fa-bell"></i></div>
    <div class="push-prompt-body">
        <strong>{{ __('ui.push_prompt_title') }}</strong>
        <p>{{ __('ui.push_prompt_body') }}</p>
        <p class="push-prompt-ios" id="pushPromptIos" hidden>{{ __('ui.push_prompt_ios') }}</p>
        <div class="push-prompt-actions">
            <button type="button" class="btn btn-sm" id="pushPromptEnable">{{ __('ui.push_enable') }}</button>
            <button type="button" class="btn btn-sm btn-ghost" id="pushPromptLater">{{ __('ui.push_later') }}</button>
        </div>
    </div>
</div>

<style>
    .push-prompt{ display:flex; gap:1rem; align-items:flex-start; }
    .push-prompt[hidden]{ display:none; }
    .push-prompt-icon{ font-size:1.5rem; color:var(--primary); flex-shrink:0; line-height:1.4; }
    .push-prompt-body{ flex:1; min-width:0; }
    .push-prompt-body strong{ display:block; margin-bottom:.25rem; }
    .push-prompt-body p{ margin:0 0 .5rem; color:var(--muted); font-size:.88rem; }
    .push-prompt-ios{ font-size:.82rem !important; }
    .push-prompt-actions{ display:flex; gap:.5rem; flex-wrap:wrap; }
</style>

<script>
(function () {
    var card    = document.getElementById('pushPrompt');
    var enable  = document.getElementById('pushPromptEnable');
    var later   = document.getElementById('pushPromptLater');
    var iosHint = document.getElementById('pushPromptIos');
    var toggle  = document.getElementById('pushToggle');
    if (!card || !toggle) return;

    var SNOOZE_KEY = 'push-prompt-snoozed-until';
    var WEEK = 7 * 24 * 60 * 60 * 1000;

    // Storage throws in some private-browsing modes; a missing snooze just
    // means the card shows, which is harmless.
    function snoozedUntil() {
        try { return parseInt(localStorage.getItem(SNOOZE_KEY) || '0', 10) || 0; }
        catch (e) { return 0; }
    }
    function snooze() {
        try { localStorage.setItem(SNOOZE_KEY, String(Date.now() + WEEK)); } catch (e) {}
    }

    // iOS only allows push once the app is installed to the Home Screen, so
    // Safari users are told that instead of being sent to a prompt that cannot
    // succeed.
    var isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);
    var installed = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

    function unsupported() {
        return !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window);
    }

    function show() {
        if (isIos && !installed) { iosHint.hidden = false; enable.hidden = true; }
        card.hidden = false;
    }

    function decide() {
        if (unsupported() && !(isIos && !installed)) return;   // nothing to offer
        if (Notification.permission === 'denied') return;      // cannot be undone here
        if (Date.now() < snoozedUntil()) return;               // dismissed recently

        if (isIos && !installed) { show(); return; }           // needs installing first

        navigator.serviceWorker.ready.then(function (reg) {
            return reg.pushManager.getSubscription();
        }).then(function (sub) {
            if (!sub) show();
        }).catch(function () { /* worker not ready; stay quiet */ });
    }

    enable.addEventListener('click', function () {
        // Reuse the header toggle so the subscribe + POST path is the same one.
        toggle.click();
        card.hidden = true;
    });

    later.addEventListener('click', function () {
        snooze();
        card.hidden = true;
    });

    decide();
})();
</script>
