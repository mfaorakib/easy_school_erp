/*
 * EasySchool UI kit behaviours — loaded once from app.js, re-applied after every
 * Turbo navigation:
 *
 *  1. Searchable dropdowns: EVERY <select> becomes a type-to-search combobox
 *     (single and multiple). The native <select> stays in the DOM, so form
 *     posts, validation, `change` listeners and `select.value = x` all keep
 *     working. Opt out with data-native on the <select>.
 *  2. Mobile tables: a table with a single header row is flagged `es-stack`
 *     and every cell gets a `data-label`, which the CSS (ui.css) uses to render
 *     the table as a list of cards on a phone. Opt out with class `no-stack`.
 *  3. Themed confirm dialog for any <form data-confirm="Are you sure?">.
 *  4. Filter bars: <form data-auto-submit> submits when a select/date changes.
 */

const strings = () => {
    try { return JSON.parse(document.body.dataset.ui || '{}'); } catch (e) { return {}; }
};
const t = (key, fallback) => strings()[key] || fallback;

/* ------------------------------------------------------------------ */
/* 1. Searchable select                                                */
/* ------------------------------------------------------------------ */

const MAX_RENDER = 400;
let openInstance = null;
let uid = 0;

const valueDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
const indexDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'selectedIndex');

function norm(s) {
    return (s || '').toString().normalize('NFC').toLowerCase().trim();
}

function enhanceSelect(select) {
    if (select.dataset.esDone || select.hasAttribute('data-native') || select.classList.contains('es-native')) return;
    if (select.size > 1 || select.closest('template')) return;
    select.dataset.esDone = '1';

    const multiple = select.multiple;
    const id = 'es-sel-' + (++uid);

    const wrap = document.createElement('div');
    wrap.className = 'es-select';
    ['width', 'maxWidth', 'minWidth', 'flex', 'margin', 'marginTop', 'marginBottom', 'display'].forEach(function (p) {
        if (select.style[p]) { wrap.style[p] = select.style[p]; select.style[p] = ''; }
    });
    if (select.style.width === '' && wrap.style.width && wrap.style.display === '') wrap.style.display = 'inline-block';
    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(select);
    select.classList.add('es-native');
    select.tabIndex = -1;

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'es-select-trigger';
    trigger.setAttribute('role', 'combobox');
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-controls', id);
    // Point an existing <label for="..."> at the visible control.
    if (select.id) {
        const lbl = document.querySelector('label[for="' + CSS.escape(select.id) + '"]');
        if (lbl) { lbl.addEventListener('click', function (e) { e.preventDefault(); trigger.focus(); }); }
    }
    trigger.innerHTML = '<span class="es-select-label"></span><span class="es-select-caret"><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></span>';
    wrap.appendChild(trigger);
    const labelEl = trigger.querySelector('.es-select-label');

    const panel = document.createElement('div');
    panel.className = 'es-select-panel';
    panel.id = id;
    panel.innerHTML = '<input type="text" class="es-select-search" autocomplete="off" spellcheck="false">' +
        '<ul class="es-select-list" role="listbox"></ul>';
    const search = panel.querySelector('.es-select-search');
    const list = panel.querySelector('.es-select-list');
    search.placeholder = t('search', 'Search…');
    if (multiple) list.setAttribute('aria-multiselectable', 'true');

    let items = [];       // [{el, label, text, group}]
    let shown = [];       // currently rendered subset
    let active = -1;

    function readOptions() {
        items = [];
        Array.prototype.forEach.call(select.children, function (child) {
            if (child.tagName === 'OPTGROUP') {
                Array.prototype.forEach.call(child.children, function (o) {
                    items.push({ el: o, label: o.textContent.trim(), text: norm(o.textContent + ' ' + (o.dataset.search || '')), group: child.label, groupDisabled: child.disabled });
                });
            } else if (child.tagName === 'OPTION') {
                items.push({ el: child, label: child.textContent.trim(), text: norm(child.textContent + ' ' + (child.dataset.search || '')), group: null });
            }
        });
    }

    function hasBlank() {
        return items.some(function (i) { return i.el.value === ''; });
    }

    function syncLabel() {
        readOptions();
        const selected = items.filter(function (i) { return i.el.selected && i.el.value !== ''; });
        wrap.classList.toggle('is-disabled', select.disabled);
        trigger.disabled = select.disabled;
        // Replace any chips / clear button from the last render.
        labelEl.className = 'es-select-label';
        if (multiple) {
            labelEl.className = 'es-select-chips';
            labelEl.innerHTML = '';
            if (!selected.length) {
                const ph = document.createElement('span');
                ph.className = 'es-select-label is-placeholder';
                ph.textContent = select.dataset.placeholder || t('choose', 'Select…');
                labelEl.appendChild(ph);
            }
            selected.forEach(function (i) {
                const chip = document.createElement('span');
                chip.className = 'es-chip';
                chip.textContent = i.label;
                if (!select.disabled) {
                    const x = document.createElement('button');
                    x.type = 'button';
                    x.setAttribute('aria-label', t('remove', 'Remove'));
                    x.innerHTML = '&times;';
                    x.addEventListener('click', function (e) {
                        e.stopPropagation();
                        i.el.selected = false;
                        fire();
                        syncLabel();
                    });
                    chip.appendChild(x);
                }
                labelEl.appendChild(chip);
            });
            return;
        }
        const cur = items.find(function (i) { return i.el.selected; });
        const blank = !cur || cur.el.value === '';
        labelEl.textContent = blank
            ? (cur && cur.label ? cur.label : (select.dataset.placeholder || t('choose', 'Select…')))
            : cur.label;
        labelEl.classList.toggle('is-placeholder', blank);
    }

    function fire() {
        select.dispatchEvent(new Event('input', { bubbles: true }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function render(term) {
        const q = norm(term);
        list.innerHTML = '';
        shown = [];
        let lastGroup = null;
        let rendered = 0;
        let truncated = false;
        for (let k = 0; k < items.length; k++) {
            const it = items[k];
            if (q && it.text.indexOf(q) === -1) continue;
            if (rendered >= MAX_RENDER) { truncated = true; break; }
            if (it.group !== lastGroup) {
                lastGroup = it.group;
                if (it.group) {
                    const g = document.createElement('li');
                    g.className = 'es-select-group';
                    g.setAttribute('role', 'presentation');
                    g.textContent = it.group;
                    list.appendChild(g);
                }
            }
            const li = document.createElement('li');
            li.className = 'es-select-opt';
            li.setAttribute('role', 'option');
            li.textContent = it.label === '' ? '—' : it.label;
            if (it.el.selected && (multiple || it.el.value !== '')) { li.classList.add('is-selected'); li.setAttribute('aria-selected', 'true'); }
            else if (!multiple && it.el.selected && it.el.value === '') { li.classList.add('is-selected'); }
            if (it.el.disabled || it.groupDisabled) li.classList.add('is-disabled');
            if (multiple && it.el.value === '') continue;   // blank option is meaningless in a multi-select
            li._item = it;
            shown.push(li);
            list.appendChild(li);
            rendered++;
        }
        if (!shown.length) {
            const e = document.createElement('li');
            e.className = 'es-select-empty';
            e.textContent = t('none', 'No results');
            list.appendChild(e);
        } else if (truncated) {
            const e = document.createElement('li');
            e.className = 'es-select-empty';
            e.textContent = t('more', 'Keep typing to narrow the list…');
            list.appendChild(e);
        }
        const firstSelected = shown.findIndex(function (li) { return li.classList.contains('is-selected'); });
        setActive(q ? 0 : (firstSelected >= 0 ? firstSelected : 0), !q);
    }

    function setActive(i, scroll) {
        if (active >= 0 && shown[active]) shown[active].classList.remove('is-active');
        active = shown.length ? Math.max(0, Math.min(i, shown.length - 1)) : -1;
        if (active >= 0) {
            shown[active].classList.add('is-active');
            if (scroll !== false) shown[active].scrollIntoView({ block: 'nearest' });
            else shown[active].scrollIntoView({ block: 'center' });
        }
    }

    function place() {
        const r = trigger.getBoundingClientRect();
        const vw = window.innerWidth, vh = window.innerHeight;
        const width = Math.min(Math.max(r.width, 220), vw - 16);
        let left = Math.min(Math.max(8, r.left), vw - width - 8);
        if (document.documentElement.dir === 'rtl') left = Math.min(Math.max(8, r.right - width), vw - width - 8);
        const spaceBelow = vh - r.bottom - 8;
        const spaceAbove = r.top - 8;
        const want = Math.min(340, list.scrollHeight + search.offsetHeight + 12);
        const down = spaceBelow >= Math.min(want, 220) || spaceBelow >= spaceAbove;
        const maxH = Math.max(140, Math.min(340, down ? spaceBelow : spaceAbove));
        panel.style.width = width + 'px';
        panel.style.left = left + 'px';
        panel.style.maxHeight = maxH + 'px';
        list.style.maxHeight = (maxH - search.offsetHeight - 2) + 'px';
        if (down) { panel.style.top = (r.bottom + 4) + 'px'; panel.style.bottom = 'auto'; }
        else { panel.style.bottom = (vh - r.top + 4) + 'px'; panel.style.top = 'auto'; }
    }

    function open() {
        if (select.disabled || wrap.classList.contains('is-open')) return;
        if (openInstance && openInstance !== api) openInstance.close();
        openInstance = api;
        readOptions();
        document.body.appendChild(panel);
        panel.classList.add('is-open');
        wrap.classList.add('is-open');
        trigger.setAttribute('aria-expanded', 'true');
        search.value = '';
        render('');
        place();
        search.focus({ preventScroll: true });
    }

    function close(refocus) {
        if (!wrap.classList.contains('is-open')) return;
        panel.classList.remove('is-open');
        wrap.classList.remove('is-open');
        trigger.setAttribute('aria-expanded', 'false');
        if (panel.parentNode) panel.parentNode.removeChild(panel);
        if (openInstance === api) openInstance = null;
        if (refocus) trigger.focus({ preventScroll: true });
    }

    function choose(li) {
        if (!li || !li._item || li.classList.contains('is-disabled')) return;
        const it = li._item;
        if (multiple) {
            it.el.selected = !it.el.selected;
            fire();
            syncLabel();
            render(search.value);
            place();
            return;
        }
        const changed = !it.el.selected;
        it.el.selected = true;
        syncLabel();
        close(true);
        if (changed) fire();
    }

    trigger.addEventListener('click', function () { wrap.classList.contains('is-open') ? close(true) : open(); });
    trigger.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); }
        else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) { open(); search.value = e.key; render(e.key); e.preventDefault(); }
    });
    search.addEventListener('input', function () { render(search.value); place(); });
    search.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown') { e.preventDefault(); setActive(active + 1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(active - 1); }
        else if (e.key === 'Enter') { e.preventDefault(); if (shown[active]) choose(shown[active]); }
        else if (e.key === 'Escape') { e.preventDefault(); close(true); }
        else if (e.key === 'Tab') { close(false); }
    });
    list.addEventListener('mousedown', function (e) { e.preventDefault(); });
    list.addEventListener('click', function (e) {
        const li = e.target.closest('.es-select-opt');
        if (li) choose(li);
    });
    list.addEventListener('mousemove', function (e) {
        const li = e.target.closest('.es-select-opt');
        if (li) { const i = shown.indexOf(li); if (i >= 0 && i !== active) setActive(i, false); }
    });

    // Keep the visible label in step with anything that changes the native select.
    select.addEventListener('change', syncLabel);
    const form = select.form;
    if (form) form.addEventListener('reset', function () { setTimeout(syncLabel, 0); });
    new MutationObserver(syncLabel).observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'selected', 'label'] });
    Object.defineProperty(select, 'value', {
        configurable: true,
        get() { return valueDesc.get.call(this); },
        set(v) { valueDesc.set.call(this, v); syncLabel(); },
    });
    Object.defineProperty(select, 'selectedIndex', {
        configurable: true,
        get() { return indexDesc.get.call(this); },
        set(v) { indexDesc.set.call(this, v); syncLabel(); },
    });
    select.addEventListener('invalid', function () { trigger.focus({ preventScroll: false }); });

    const api = { close, el: wrap, select, panel };
    wrap._es = api;
    syncLabel();
}

function teardownSelects() {
    document.querySelectorAll('.es-select-panel').forEach(function (p) { p.remove(); });
    openInstance = null;
    document.querySelectorAll('.es-select').forEach(function (wrap) {
        const select = wrap.querySelector('select.es-native');
        if (!select) { wrap.remove(); return; }
        delete select.value;
        delete select.selectedIndex;
        select.classList.remove('es-native');
        select.removeAttribute('tabindex');
        delete select.dataset.esDone;
        wrap.parentNode.insertBefore(select, wrap);
        wrap.remove();
    });
}

document.addEventListener('mousedown', function (e) {
    if (!openInstance) return;
    if (openInstance.el.contains(e.target) || openInstance.panel.contains(e.target)) return;
    openInstance.close(false);
});
window.addEventListener('resize', function () { if (openInstance) openInstance.close(false); });
window.addEventListener('scroll', function (e) {
    if (openInstance && !openInstance.panel.contains(e.target)) openInstance.close(false);
}, true);

/* ------------------------------------------------------------------ */
/* 2. Mobile tables                                                    */
/* ------------------------------------------------------------------ */

function stackTable(table) {
    if (table.dataset.esStack) return;
    table.dataset.esStack = '1';
    if (table.classList.contains('no-stack') || table.closest('.no-stack')) return;
    const headRows = table.tHead ? table.tHead.rows : [];
    if (headRows.length !== 1) return;
    const ths = Array.prototype.slice.call(headRows[0].cells);
    if (ths.length < 2 || ths.some(function (th) { return th.colSpan > 1 || th.rowSpan > 1; })) return;
    const labels = ths.map(function (th) { return th.textContent.replace(/\s+/g, ' ').trim(); });
    const bodies = table.tBodies;
    for (let b = 0; b < bodies.length; b++) {
        const rows = bodies[b].rows;
        for (let r = 0; r < rows.length; r++) {
            const cells = rows[r].cells;
            if (cells.length === 1 && cells[0].colSpan > 1) { rows[r].classList.add('es-empty-row'); continue; }
            if (cells.length !== ths.length) { return; }          // irregular grid — leave it alone
            for (let c = 0; c < cells.length; c++) {
                const td = cells[c];
                if (td.colSpan > 1 || td.rowSpan > 1) return;
            }
        }
    }
    for (let b = 0; b < bodies.length; b++) {
        Array.prototype.forEach.call(bodies[b].rows, function (row) {
            if (row.classList.contains('es-empty-row')) return;
            Array.prototype.forEach.call(row.cells, function (td, c) {
                const isActions = td.classList.contains('actions') || td.classList.contains('ui-actions-cell');
                if (isActions) td.classList.add('ui-actions-cell');
                if (!td.hasAttribute('data-label')) td.setAttribute('data-label', isActions ? '' : labels[c]);
            });
        });
    }
    table.classList.add('es-table', 'es-stack');
}

function stackAll(root) {
    (root || document).querySelectorAll('.content table, main table, table.es-table').forEach(stackTable);
}

/* ------------------------------------------------------------------ */
/* 3. Confirm dialog                                                   */
/* ------------------------------------------------------------------ */

function confirmDialog(opts) {
    return new Promise(function (resolve) {
        const back = document.createElement('div');
        back.className = 'ui-modal-back';
        back.innerHTML =
            '<div class="ui-modal" role="alertdialog" aria-modal="true">' +
            '<div class="ui-modal-icon' + (opts.danger === false ? ' is-neutral' : '') + '"><i class="fa-solid ' + (opts.danger === false ? 'fa-circle-question' : 'fa-triangle-exclamation') + '" aria-hidden="true"></i></div>' +
            '<h3></h3><p></p>' +
            '<div class="ui-modal-actions"><button type="button" class="btn btn-ghost" data-act="no"></button>' +
            '<button type="button" class="btn ' + (opts.danger === false ? '' : 'btn-danger') + '" data-act="yes"></button></div></div>';
        back.querySelector('h3').textContent = opts.title || t('confirm', 'Please confirm');
        back.querySelector('p').textContent = opts.message || t('sure', 'Are you sure?');
        back.querySelector('[data-act="no"]').textContent = t('cancel', 'Cancel');
        back.querySelector('[data-act="yes"]').textContent = opts.okLabel || t('confirm_ok', 'Confirm');
        const prevFocus = document.activeElement;
        function done(v) {
            document.removeEventListener('keydown', onKey, true);
            back.remove();
            if (prevFocus && prevFocus.focus) prevFocus.focus({ preventScroll: true });
            resolve(v);
        }
        function onKey(e) {
            if (e.key === 'Escape') { e.preventDefault(); done(false); }
            if (e.key === 'Enter' && document.activeElement && document.activeElement.dataset.act !== 'no') { e.preventDefault(); done(true); }
        }
        back.addEventListener('click', function (e) {
            if (e.target === back) done(false);
            const act = e.target.closest('[data-act]');
            if (act) done(act.dataset.act === 'yes');
        });
        document.addEventListener('keydown', onKey, true);
        document.body.appendChild(back);
        back.querySelector('[data-act="yes"]').focus();
    });
}
window.EsConfirm = confirmDialog;

// On `window` (capture) so it runs BEFORE the layout's "disable the submit button" guard,
// which sits on `document` — otherwise a cancelled confirm would leave the button spinning.
window.addEventListener('submit', function (e) {
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    // A confirm on the clicked button (bulk bar: Delete / Restore / Force delete) wins over the form's own.
    const submitter = e.submitter || null;
    const src = submitter && submitter.hasAttribute('data-confirm') ? submitter : (form.hasAttribute('data-confirm') ? form : null);
    if (!src) return;
    if (form.dataset.confirmed === '1') { delete form.dataset.confirmed; return; }
    e.preventDefault();
    e.stopImmediatePropagation();
    confirmDialog({
        message: src.getAttribute('data-confirm'),
        title: src.getAttribute('data-confirm-title') || undefined,
        okLabel: src.getAttribute('data-confirm-ok') || undefined,
        danger: src.getAttribute('data-confirm-tone') !== 'neutral',
    }).then(function (ok) {
        if (!ok) return;
        form.dataset.confirmed = '1';
        if (form.requestSubmit) form.requestSubmit(submitter || undefined); else form.submit();
    });
}, true);

/* ------------------------------------------------------------------ */
/* 4. Filter bars                                                      */
/* ------------------------------------------------------------------ */

document.addEventListener('change', function (e) {
    const form = e.target.closest && e.target.closest('form[data-auto-submit]');
    if (!form) return;
    if (e.target.matches('select, input[type="date"], input[type="checkbox"], input[type="radio"]')) {
        if (form.requestSubmit) form.requestSubmit(); else form.submit();
    }
});

/* ------------------------------------------------------------------ */
/* 5. Bulk selection + checkbox groups                                 */
/* ------------------------------------------------------------------ */

function syncBulk(scope) {
    const bar = scope.querySelector('[data-bulk-bar]');
    const rows = scope.querySelectorAll('input[data-check-row]');
    const all = scope.querySelector('input[data-check-all]');
    let n = 0;
    rows.forEach(function (cb) {
        if (cb.checked) n++;
        const tr = cb.closest('tr');
        if (tr) tr.classList.toggle('is-picked', cb.checked);
    });
    if (all) { all.checked = rows.length > 0 && n === rows.length; all.indeterminate = n > 0 && n < rows.length; }
    if (bar) {
        bar.hidden = n === 0;
        const c = bar.querySelector('[data-bulk-n]');
        if (c) c.textContent = n;
    }
}

document.addEventListener('change', function (e) {
    const el = e.target;
    if (!(el instanceof HTMLInputElement)) return;
    const scope = el.closest('[data-bulk-scope]');
    if (!scope) return;
    if (el.hasAttribute('data-check-all')) {
        scope.querySelectorAll('input[data-check-row]').forEach(function (cb) { cb.checked = el.checked; });
        syncBulk(scope);
    } else if (el.hasAttribute('data-check-row')) {
        syncBulk(scope);
    }
});

// Rows are checkboxes OUTSIDE the bulk <form>, tied to it by the form="" attribute.
document.addEventListener('turbo:load', function () {
    document.querySelectorAll('[data-bulk-scope]').forEach(function (scope) {
        const bar = scope.querySelector('[data-bulk-bar]');
        if (!bar) return;
        scope.querySelectorAll('input[data-check-row]').forEach(function (cb) { cb.setAttribute('form', bar.id); });
        syncBulk(scope);
    });
});
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-bulk-scope]').forEach(function (scope) {
        const bar = scope.querySelector('[data-bulk-bar]');
        if (!bar) return;
        scope.querySelectorAll('input[data-check-row]').forEach(function (cb) { cb.setAttribute('form', bar.id); });
        syncBulk(scope);
    });
});

document.addEventListener('input', function (e) {
    const f = e.target.closest && e.target.closest('[data-cb-filter]');
    if (!f) return;
    const group = f.closest('[data-cbgroup]');
    const q = norm(f.value);
    group.querySelectorAll('[data-cb-item]').forEach(function (it) {
        it.hidden = q !== '' && it.getAttribute('data-cb-item').indexOf(q) === -1;
    });
});
document.addEventListener('click', function (e) {
    const b = e.target.closest && e.target.closest('[data-cb-all]');
    if (!b) return;
    const group = b.closest('[data-cbgroup]');
    const boxes = Array.prototype.filter.call(group.querySelectorAll('[data-cb-item]:not([hidden]) input[type="checkbox"]'), function (c) { return !c.disabled; });
    const every = boxes.length > 0 && boxes.every(function (c) { return c.checked; });
    boxes.forEach(function (c) { c.checked = !every; c.dispatchEvent(new Event('change', { bubbles: true })); });
});

/* ------------------------------------------------------------------ */

function enhanceAll(root) {
    (root || document).querySelectorAll('select:not([data-es-done])').forEach(enhanceSelect);
    stackAll(root);
}

let queued = false;
function schedule() {
    if (queued) return;
    queued = true;
    requestAnimationFrame(function () { queued = false; enhanceAll(document); });
}

function boot() {
    enhanceAll(document);
    new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true });
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
document.addEventListener('turbo:load', function () { enhanceAll(document); });
document.addEventListener('turbo:render', function () { enhanceAll(document); });
document.addEventListener('turbo:before-cache', teardownSelects);

window.EsUi = { enhanceAll, confirm: confirmDialog };
