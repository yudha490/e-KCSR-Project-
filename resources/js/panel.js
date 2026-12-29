/*
 * Swap the master-data panel without reloading the document.
 *
 * Every tab, every search, every filter and every page used to be a full
 * navigation: the rail, the topbar, the font chain and the whole shell were
 * re-sent to replace one table. That reload IS the white frame between tabs —
 * there is nothing to optimise in the render, only the document that did not
 * need to be rendered again.
 *
 * So the controller answers the same URL twice (`X-Panel: 1` → only
 * `.mstack`), and this file replaces that one element. Nothing else in the
 * document changes, so nothing else can flash.
 *
 * Deliberately NOT handled here: Add / Edit / View / Delete. Those open a
 * dialog or write, and the dialog is already query-string state on a real
 * document (dialog.js closes it without a reload). Intercepting them here
 * would mean re-implementing the dialog in two places.
 */

var ENDPOINT = null;

function isPanelLink(a) {
    if (!a || a.target || a.hasAttribute('download')) return false;
    if (a.dataset.noPanel !== undefined) return false;
    var href = a.getAttribute('href') || '';
    if (!href || href.charAt(0) === '#') return false;
    /* Add / Edit / View open a dialog — a real document, not this panel. */
    if (/[?&](add|edit|view|plants_of|systems_of|view_plant)=/.test(href)) return false;
    var url;
    try { url = new URL(href, location.href); } catch (e) { return false; }
    return url.pathname === ENDPOINT.pathname;
}

function newUrlFrom(base, extra) {
    var url = new URL(base.getAttribute('action') || location.href, location.href);
    url.search = '';
    new FormData(base).forEach(function (v, k) {
        if (v !== '') url.searchParams.set(k, v);
    });
    return url;
}

function placePill(root) {
    var nav = root.querySelector('.mtabs');
    var pill = nav && nav.querySelector('.mtabs-pill');
    var on = nav && nav.querySelector('a[aria-current]');
    if (!pill || !on) return null;
    return { pill: pill, left: on.offsetLeft, width: on.offsetWidth };
}

/* The plate can only travel between two tabs of the SAME nav. A swap replaces
   `.mstack` whole, so the incoming plate arrives at offset 0 — put it on the
   tab the user just left, flush, then move it to the new one. The nav itself
   sits in the same place in both copies (measured: tab row at y=44, same
   width), so the two coordinate sets are comparable. `from` is the position
   read BEFORE the swap: the old node is detached by the time this runs and
   answers offsetLeft 0 (measured — left the plate parked at the left edge). */
function slidePill(from, newStack) {
    var b = placePill(newStack);
    if (!from || !b) return;
    b.pill.style.transition = 'none';
    b.pill.style.left = from.left + 'px';
    b.pill.style.width = from.width + 'px';
    void b.pill.offsetWidth;   /* flush the parked position, then let it move */
    b.pill.style.transition = '';
    b.pill.style.left = b.left + 'px';
    b.pill.style.width = b.width + 'px';
}

function swap(html) {
    var doc = new DOMParser().parseFromString(html, 'text/html');
    var fresh = doc.querySelector('.mstack');
    var old = document.querySelector('.mstack');
    if (!fresh || !old) return false;

    /* the sliding plate is inside `.mstack`, so the replacement brings its own
       at position 0. Offsets only exist once inserted — measured on the
       detached copy they are 0, which parked the plate at the left edge. */
    var before = placePill(old);
    old.replaceWith(fresh);
    slidePill(before, fresh);
    /* the painted select lives beside its <select>, not over it — a swap brings
       back raw <select> controls that would then look like a different control */
    if (window.enhanceSelects) window.enhanceSelects(fresh);
    return true;
}

async function load(url, opts) {
    opts = opts || {};
    var stack = document.querySelector('.mstack');
    if (!stack) { location.href = url; return; }

    var ctl = new AbortController();
    var timer = setTimeout(function () { ctl.abort(); }, 8000);
    stack.dataset.busy = '';
    try {
        var res = await fetch(url, {
            headers: { 'X-Panel': '1', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: ctl.signal,
        });
        /* A 302 to /login is followed by fetch and arrives as the login page —
           no `.mstack` in it. Anything that is not the panel falls back to a
           real navigation rather than leaving the old table under a new URL. */
        var html = res.ok ? await res.text() : '';
        if (!res.ok || !swap(html)) { location.href = url; return; }
        if (opts.push !== false) {
            history.pushState({ panel: url }, '', url);
        }
        /* the old document scrolled to the top on a real load; a swap must not
           silently keep a scroll position the new panel knows nothing about */
        var body = document.querySelector('.body');
        if (body) body.scrollTop = 0;
        if (opts.focus) {
            var el = document.querySelector(opts.focus);
            if (el && el.focus) el.focus({ preventScroll: true });
        }
    } catch (e) {
        location.href = url;
    } finally {
        clearTimeout(timer);
        delete stack.dataset.busy;
    }
}

function init() {
    var stack0 = document.querySelector('.mstack');
    if (!stack0) return;
    ENDPOINT = new URL(location.href);

    /* first paint: the plate sits on the loaded tab, no slide on load */
    var first = placePill(stack0);
    if (first) {
        first.pill.style.transition = 'none';
        first.pill.style.left = first.left + 'px';
        first.pill.style.width = first.width + 'px';
        void first.pill.offsetWidth;
        first.pill.style.transition = '';
    }

    /* Resolved per event, NEVER captured. `swap()` replaces `.mstack` with a
       fresh node, so a reference held from init belongs to the detached copy
       and `stack.contains(...)` answers false for every control on the page
       after the FIRST swap. Measured: the second tab click did nothing, and
       Search and the filter stopped swapping entirely. */
    var stack = function () { return document.querySelector('.mstack'); };

    /* Stamp the entry the document was LOADED at. Without this it has a null
       state, so coming Back to it from a tab change hit the `popstate` guard
       below and returned without fetching — measured: Back changed the URL to
       ?tab=systems while the table still showed the 25 chemical rows. */
    try { history.replaceState({ panel: location.href }, '', location.href); } catch (e) {}

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0) return;
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a || !stack().contains(a)) return;
        if (!isPanelLink(a)) return;
        e.preventDefault();
        var tab = a.closest('.mtabs') !== null;
        load(a.href, { focus: tab ? '.mtabs [aria-current="page"]' : null });
    });

    /* The filter used to carry `onchange="this.form.submit()"`, which bypasses
       the `submit` event and could never be caught here. Blade now leaves the
       change to us. A second's count with a real box would fire a request per
       keystroke for the search field, so only the picker submits itself. */
    document.addEventListener('change', function (e) {
        var el = e.target;
        if (!el || el.name !== 'filter' || !stack().contains(el)) return;
        load(newUrlFrom(el.form, {}).href);
    });

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (!stack().contains(form) || form.method.toLowerCase() !== 'get') return;
        e.preventDefault();
        e.stopPropagation();
        var q = form.querySelector('[name="q"]');
        /* trimming in the controller is what makes " a " and "a" the same
           result — an untrimmed URL would then be a different history entry */
        if (q) q.value = q.value.trim();
        load(newUrlFrom(form, {}).href);
    }, true);

    /* Back after a tab change: the entries were pushed, and the document was
       never replaced, so the browser restores nothing and this must re-fetch. */
    window.addEventListener('popstate', function (e) {
        /* No state at all means the entry came from the browser's own history
           (a fresh load before this script ran, or a link that left), and the
           document under it is not the panel we swapped — let the browser
           restore it. A `panel` state means WE pushed it and must re-fetch:
           the DOM was never replaced, so the browser has nothing to restore. */
        if (!e.state || !e.state.panel) {
            if (e.state === null && ENDPOINT && location.pathname === ENDPOINT.pathname) {
                load(location.href, { push: false });
            }
            return;
        }
        load(location.href, { push: false });
    });
}

document.addEventListener('DOMContentLoaded', init);
