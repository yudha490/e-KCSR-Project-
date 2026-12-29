/*
 * The mockup's custom select (mockup/_controls.js -> enhanceMockupSelects).
 *
 * A native <select> popup is drawn by the browser, not by us: it ignores the
 * app's colours, its radius, its type scale, and on Windows it renders a
 * different control than on macOS. Porting the mockup's dropdown with
 * `<select style="appearance:none">` only restyles the closed box — the open
 * list stays the browser's. So the mockup builds its own surface:
 *
 *   <span class="native-choice">
 *     <select>…</select>            the value source, kept in the form
 *     <button class="field-control"> the control the reader clicks
 *     <span class="choice-menu">…  the list, reparented to <body>
 *
 * Two things in here are not obvious and both are load-bearing:
 *
 * 1. The menu lives on <body> and is `position:fixed`. Inside its card it was
 *    clipped by any ancestor with `overflow:hidden` — the master table's
 *    scroll container, the dialog's body — and a dropdown that is cut off
 *    half way cannot be used.
 *
 * 2. `html` carries `zoom: var(--zoom)`, and a fixed element is laid out in
 *    ZOOMED coordinates while getBoundingClientRect reports visual pixels.
 *    Every measurement is divided by the applied zoom or the menu lands
 *    shifted — it used to cover its own trigger.
 *
 * The native select is never removed: it still submits, still carries
 * `required`, and still holds the value. It is hidden by CSS but kept
 * focusable, because a `display:none` required control makes Chrome refuse to
 * submit the form ("invalid form control is not focusable") with no message
 * the reader can act on.
 */

var OPEN = { menu: null, anchor: null, wrap: null };

function appliedZoom() {
    var z = parseFloat(getComputedStyle(document.documentElement).zoom);
    return (z && isFinite(z) && z > 0) ? z : 1;
}

function closeFloating() {
    if (OPEN.menu) OPEN.menu.classList.remove('open');
    if (OPEN.wrap) OPEN.wrap.classList.remove('open');
    OPEN.menu = null;
    OPEN.anchor = null;
    OPEN.wrap = null;
}

function place(anchor, menu) {
    /* ONE source of truth for both measurements. `getBoundingClientRect()` is
       in painted pixels under `html{zoom:0.9}`; dividing by z converts back to
       the style pixels that `style.left`/`style.top` are written in. Mixing a
       rect (from here) with an `offsetHeight` (style px) made the menu's height
       read 352 against a true 317, the "does it fit below?" test failed, and
       the list opened at y=8 — hundreds of pixels from its control. */
    var z = appliedZoom();
    var r = anchor.getBoundingClientRect();
    var vw = window.innerWidth / z;
    var vh = window.innerHeight / z;
    var top = r.top / z;
    var left = r.left / z;
    var w = r.width / z;
    var bottom = r.bottom / z;

    menu.style.minWidth = Math.max(120, Math.round(w)) + 'px';
    menu.style.left = Math.round(Math.min(left, Math.max(8, vw - w))) + 'px';

    /* clear any previous cap before measuring, or a cap applied while the
       anchor sat near an edge sticks after there is room again */
    menu.style.maxHeight = '';
    var h = menu.getBoundingClientRect().height / z;

    /* Open DOWNWARD and cap the height. A 212-name picker needs 352px; an
       editor field low on the screen leaves ~270 below it, and flipping up put
       the list near the top of the window, far from the control it belongs to
       (the mockup's rule is the same one and shows the same defect). Up is the
       last resort: only when there is no usable room below at all. */
    var roomBelow = vh - bottom - 8;
    var roomAbove = top - 8;
    var below = roomBelow >= 160 || roomAbove < 160;
    var room = below ? roomBelow : roomAbove;
    var y = below ? (bottom + 4) : (top - h - 4);

    /* clamp the HEIGHT, never the position: sliding the menu down would cover
       the trigger it was opened from, and `.opts` already scrolls */
    if (h > room) {
        menu.style.maxHeight = Math.max(120, Math.round(room)) + 'px';
        h = Math.min(h, Math.max(120, Math.round(room)));
        if (!below) y = top - h - 4;
    }
    menu.style.top = Math.round(Math.max(8, y)) + 'px';
}

var CHEVRON = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"/></svg>';

function enhanceSelect(select) {
    if (select.dataset.nativeMenu === 'off') return;
    if (!select.options.length) return;

    /* Re-enhancing has to rebuild rather than skip: a page that rewrites the
       options (customer -> plant -> program) would otherwise keep the label
       and menu built from the old ones. */
    var stale = select.closest('.native-choice');
    if (stale) {
        var oldMenu = stale.querySelector('.choice-menu');
        if (oldMenu) oldMenu.remove();
        stale.parentNode.insertBefore(select, stale);
        stale.remove();
    }

    var wrap = document.createElement('span');
    wrap.className = 'native-choice';
    var btn = document.createElement('button');
    btn.type = 'button';
    /* the control keeps the select's own styling classes, so a `.field` or a
       per-page width applies to the thing the reader actually sees */
    btn.className = 'field-control ' + select.className;
    btn.setAttribute('aria-haspopup', 'listbox');
    if (select.required) btn.setAttribute('aria-required', 'true');
    if (select.getAttribute('aria-label')) btn.setAttribute('aria-label', select.getAttribute('aria-label'));

    var label = document.createElement('span');
    label.className = 'choice-label';
    var menu = document.createElement('span');
    menu.className = 'choice-menu';
    var opts = document.createElement('span');
    opts.className = 'opts';

    var wasOff = !!select.disabled;
    function isOff() { return !!select.hasAttribute('disabled'); }
    function mirrorDisabled() {
        var off = isOff();
        btn.disabled = off;
        wrap.classList.toggle('is-disabled', off);
        btn.setAttribute('aria-disabled', off ? 'true' : 'false');
        if (off) closeFloating();
    }
    /* The ATTRIBUTE is the ONE source of truth, not a flag beside it.

       Two things read this state and they must never disagree:
         • the page, which sets and reads `select.disabled`;
         • the FORM, which bars an element from its entry list when the
           `disabled` CONTENT ATTRIBUTE is present (HTML spec).
       `Object.defineProperty` replaces only the JS property, so an earlier
       version kept a separate `__off` boolean and a `syncAttr()` writer. That
       worked when the PAGE was the only writer — but anything that touches the
       attribute directly (a script calling removeAttribute, a framework patch,
       or the page re-enabling a control) left `__off` stale: measured on the
       water-system drawer, `hasAttribute('disabled')` was false and
       `select.disabled` was still true, so the page believed a live control
       was dead. Deriving both readings from the attribute makes that
       impossible. */
    Object.defineProperty(select, 'disabled', {
        configurable: true,
        get: function () { return this.hasAttribute('disabled'); },
        set: function (v) {
            if (v) this.setAttribute('disabled', '');
            else this.removeAttribute('disabled');
            mirrorDisabled();
        },
    });
    if (wasOff) select.setAttribute('disabled', '');
    else select.removeAttribute('disabled');
    mirrorDisabled();

    Array.prototype.forEach.call(select.options, function (opt, i) {
        var item = document.createElement('button');
        item.type = 'button';
        item.textContent = opt.textContent;
        item.setAttribute('role', 'option');
        item.className = i === select.selectedIndex ? 'on' : '';
        item.dataset.pick = i;

        /* A prompt row ("Choose a unit") is a label for the empty state, not a
           choice — it already reads on the closed control. An "All …" row is
           the opposite: an empty value that IS a choice, the widest one, and
           the way a filter gets cleared. Judging by value === '' alone made
           the filter impossible to clear. */
        var isPrompt = opt.hasAttribute('data-placeholder') ||
            (opt.value === '' && !opt.hasAttribute('data-row') &&
             !/^All\b/i.test(opt.textContent.trim()));
        if (isPrompt) item.classList.add('opt-prompt');

        item.addEventListener('click', function (e) {
            e.stopPropagation();
            select.selectedIndex = i;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            closeFloating();
        });
        opts.appendChild(item);
    });
    menu.appendChild(opts);

    /* An <option> can change AFTER the control was built: the system editor
       hides every plant belonging to another customer, and a picker painted
       once kept showing all six, so the menu disagreed with the native
       <select> under it. Reading the live hidden/disabled state on every open
       is what makes the painted list follow the value it is a picture of. */
    function syncOptions() {
        Array.prototype.forEach.call(opts.querySelectorAll('button[data-pick]'), function (x, i) {
            var o = select.options[i];
            x.hidden = !o || o.hidden;
            x.disabled = !o || o.disabled;
            x.classList.toggle('on', i === select.selectedIndex);
        });
    }

    /* The box is for lists too long to scan — 200-plus chemical names is not
       something a reader pages through. A short picker reads faster than it
       types, so it stays plain. The box is a SIBLING of the scrolling options,
       never inside them: inside, it moves with the content and leaves a strip
       of options above itself. */
    if (select.options.length > 4) {
        var box = document.createElement('input');
        box.type = 'text';
        box.className = 'choice-search';
        box.autocomplete = 'off';
        box.setAttribute('aria-label', 'Search options');
        box.placeholder = (function () {
            /* The mockup's rule, and only its rule: when the first option reads
               "Select a customer" / "Select chemical name", the box takes that
               noun ("Search a customer…"). When it does not — a filter whose
               first option is "All plants", a picker already showing a value —
               the mockup falls back to the plain word, and so does this.
               Deriving a noun from ANY first option (an earlier attempt) turned
               "All plants" into "Search plants…", which the mockup never says. */
            var first = select.options[0] ? select.options[0].textContent.trim() : '';
            var m = /^Select\s+(.+?)(?:\s+…)?$/i.exec(first);
            return (m ? 'Search ' + m[1].trim().toLowerCase() : 'Search') + '…';
        })();
        box.addEventListener('click', function (e) { e.stopPropagation(); });
        box.addEventListener('input', function () {
            var q = this.value.trim().toLowerCase();
            menu.querySelectorAll('button[data-pick]').forEach(function (x) {
                var hit = !q || x.textContent.toLowerCase().indexOf(q) > -1;
                var o = select.options[+x.dataset.pick];
                x.hidden = !hit || !o || o.hidden;
            });
        });
        menu.insertBefore(box, opts);
        btn.addEventListener('click', function () {
            box.value = '';
            syncOptions();
        });
    }

    function syncLabel() {
        var o = select.options[select.selectedIndex];
        label.textContent = o ? o.textContent : '';
        menu.querySelectorAll('button[data-pick]').forEach(function (x, i) {
            x.classList.toggle('on', i === select.selectedIndex);
        });
    }
    syncLabel();
    btn.appendChild(label);
    btn.insertAdjacentHTML('beforeend', CHEVRON);

    btn.addEventListener('click', function (e) {
        e.stopPropagation();
        var willOpen = !wrap.classList.contains('open');
        closeFloating();
        if (!willOpen) return;
        /* Append to <html>, not <body>. `body.shell` is the app's own scroller
           (`height:100%; overflow:hidden`), and a scroll container becomes the
           containing block for its `position:fixed` descendants — so a menu
           parented to body was clipped by it and landed 19px off its anchor
           no matter what `top` said. <html> is never a scroll container here. */
        document.documentElement.appendChild(menu);
        syncOptions();
        menu.classList.add('open');
        wrap.classList.add('open');
        place(btn, menu);
        /* `place()` measures the menu with `offsetHeight`, and on the frame it
           is appended the menu has not been laid out yet under `html{zoom}` —
           it reported a height far larger than it renders with, so the
           "does it fit below?" test said no and the list opened near the top
           of the window, hundreds of pixels from its control. One more pass on
           the next frame measures the real box and lands it correctly. */
        requestAnimationFrame(function () {
            /* `place()` is now idempotent — same inputs, same result — so a
               second pass after layout settles is safe and catches the case
               where the menu's first measurement was taken before it had a
               rendered height. */
            if (OPEN.menu === menu) place(btn, menu);
        });
        OPEN.menu = menu;
        OPEN.anchor = btn;
        OPEN.wrap = wrap;
        var search = menu.querySelector('.choice-search');
        if (search) search.focus();
    });

    /* A `form.reset()` writes the defaults back into every control without
       firing `change`, and this wrapper is not a form control — it painted
       once from the value at build time and then went stale. Following
       `change` alone was not enough: a picker whose options a page narrows
       (Plant, filtered by Customer) is narrowed by ITS OWN change handler, so
       a reset left the old customer's plants on the menu. Reset here, then
       announce it once so those page handlers can run their own rule again. */
    if (select.form) {
        select.form.addEventListener('reset', function () {
            setTimeout(function () {
                syncOptions();
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }, 0);
        });
    }

    /* a page that sets the value itself (a filter default, a restored draft)
       would leave the button showing the old text — follow the value, always */
    select.addEventListener('change', syncLabel);

    /* …but `change` is not enough on its own. `select.value = ''` in a change
       handler does NOT fire a second `change`, and the value setter is what the
       system editor uses to clear a Plant when its Customer changes — so the
       hidden <select> read "" while the drawn control still printed the old
       customer's site. Watch the property, then paint; the timer lets a page
       that assigns value and options in the same tick finish first. */
    ['value', 'selectedIndex'].forEach(function (prop) {
        var proto = Object.getPrototypeOf(select);
        var desc = Object.getOwnPropertyDescriptor(proto, prop);
        if (!desc || !desc.set) return;
        Object.defineProperty(select, prop, {
            configurable: true,
            get: function () { return desc.get.call(this); },
            set: function (v) {
                desc.set.call(this, v);
                clearTimeout(select.__paintT);
                select.__paintT = setTimeout(function () { syncOptions(); syncLabel(); }, 0);
            },
        });
    });
    /* a required select that fails validation gets focus from the browser —
       hand it to the visible control, or the reader is focused on nothing */
    select.addEventListener('focus', function () { btn.focus(); });

    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(select);
    wrap.appendChild(btn);
}

function enhanceAll(root) {
    (root || document).querySelectorAll('select').forEach(enhanceSelect);
}

/* Rebuild the painted control after the page has replaced a select's options.
   `enhanceSelect` already tears down the old wrapper and rebuilds it — but only
   the initial pass called it, so a picker whose list changed under it (the
   chemical names after a treatment program is chosen) kept a menu built from
   the OLD list forever. Reading `select.options` in a test passes either way;
   the reader sees the stale menu. */
export function refreshSelect(select) {
    if (select) enhanceSelect(select);
}

export function initSelects() {
    enhanceAll(document);
    /* every page reaches its controls through initSelects, so dates ride along
       and no page has to remember a second call (mockup/_controls.js:319) */
    enhanceAllDates(document);
    document.addEventListener('click', function () { closeFloating(); closeDate(); });
    window.addEventListener('scroll', function () {
        if (OPEN.anchor && OPEN.menu) place(OPEN.anchor, OPEN.menu);
        if (DATE_OPEN.anchor && DATE_OPEN.pop) placeDate(DATE_OPEN.anchor, DATE_OPEN.pop);
    }, true);
    window.addEventListener('resize', function () {
        if (OPEN.anchor && OPEN.menu) place(OPEN.anchor, OPEN.menu);
        if (DATE_OPEN.anchor && DATE_OPEN.pop) placeDate(DATE_OPEN.anchor, DATE_OPEN.pop);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && OPEN.menu) closeFloating();
        if (e.key === 'Escape' && DATE_OPEN.pop) closeDate();
    });
    return function (root) {
        enhanceAll(root);
        enhanceAllDates(root);
    };
}

/* ============================================================
   The mockup's own date picker (mockup/_controls.js:185)
   ============================================================
   A native `<input type=date>` opens the browser's calendar — chrome the page
   cannot paint, which stays white in dark mode. The native input stays in the
   DOM as the value source (same as <select> above); a button over it opens an
   app-owned calendar.

   The date is printed as `DD/MM/YYYY` when empty (the mask the reader needs,
   not a broken blank) and `29 Dec 2026` when set — the mockup's `readLabel`.
   The browser's `mm/dd/yyyy` was the wrong mask twice over: the document is
   `lang="id"` and the report number writes DD/MM/YYYY.
   ============================================================ */
var DATE_OPEN = { pop: null, wrap: null, anchor: null, input: null, view: null };
var DOW = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];
var MON = ['January', 'February', 'March', 'April', 'May', 'June',
           'July', 'August', 'September', 'October', 'November', 'December'];

function isoDate(d) {
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
}

function parseIso(v) {
    if (!v) return null;
    var p = String(v).split('-');
    if (p.length !== 3) return null;
    var d = new Date(+p[0], +p[1] - 1, +p[2]);
    return isNaN(d) ? null : d;
}

function dateLabelText(input) {
    var d = parseIso(input.value);
    return d
        ? d.getDate() + ' ' + MON[d.getMonth()].slice(0, 3) + ' ' + d.getFullYear()
        : 'DD/MM/YYYY';
}

function closeDate() {
    if (DATE_OPEN.pop) DATE_OPEN.pop.remove();
    if (DATE_OPEN.wrap) DATE_OPEN.wrap.classList.remove('open');
    DATE_OPEN.pop = DATE_OPEN.wrap = DATE_OPEN.anchor = DATE_OPEN.input = null;
}

function setDate(input, value) {
    input.value = value;
    var wrap = input.closest('.native-date');
    if (wrap) {
        var lab = wrap.querySelector('.date-label');
        if (lab) lab.textContent = dateLabelText(input);
        wrap.classList.toggle('empty', !input.value);
    }
    input.dispatchEvent(new Event('change', { bubbles: true }));
}

function placeDate(anchor, pop) {
    var z = appliedZoom();
    var r = anchor.getBoundingClientRect();
    var vw = window.innerWidth / z;
    var vh = window.innerHeight / z;
    var bottom = r.bottom / z;
    var left = r.left / z;
    pop.style.left = Math.round(Math.min(left, Math.max(8, vw - 272))) + 'px';
    /* open below when it fits, above otherwise — the same rule as a select */
    var h = pop.getBoundingClientRect().height / z;
    var below = (vh - bottom - 8) >= h || (r.top / z - 8) < h;
    pop.style.top = Math.round(Math.max(8, below ? bottom + 4 : (r.top / z - h - 4))) + 'px';
}

function paintDate() {
    var input = DATE_OPEN.input;
    var view = DATE_OPEN.view;
    var y = view.getFullYear(), m = view.getMonth();
    var sel = parseIso(input.value);
    var now = new Date();
    var today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    var first = new Date(y, m, 1).getDay();
    var days = new Date(y, m + 1, 0).getDate();
    var cells = '';

    for (var i = 0; i < 42; i++) {
        var n = i - first + 1;
        var d, other = false;
        if (n < 1) { d = new Date(y, m, n); other = true; }
        else if (n > days) { d = new Date(y, m + 1, n - days); other = true; }
        else { d = new Date(y, m, n); }
        var cls = 'dp-d'
            + (other ? ' other' : '')
            + (sel && d.getTime() === sel.getTime() ? ' on' : '')
            + (d.getTime() === today.getTime() ? ' today' : '');
        cells += '<button type="button" class="' + cls + '" data-day="' + isoDate(d) + '">' + d.getDate() + '</button>';
    }

    DATE_OPEN.pop.innerHTML =
        '<div class="dp-head">' +
            '<button type="button" class="dp-nav" data-mv="-1" aria-label="Previous month">' +
                '<svg viewBox="0 0 24 24"><path d="m15 18-6-6 6-6"/></svg></button>' +
            '<b>' + MON[m] + ' ' + y + '</b>' +
            '<button type="button" class="dp-nav" data-mv="1" aria-label="Next month">' +
                '<svg viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></svg></button>' +
        '</div>' +
        '<div class="dp-dow">' + DOW.map(function (x) { return '<span>' + x + '</span>'; }).join('') + '</div>' +
        '<div class="dp-grid">' + cells + '</div>' +
        '<div class="dp-foot">' +
            '<button type="button" data-dp="clear">Clear</button>' +
            '<button type="button" data-dp="today">Today</button>' +
        '</div>';

    DATE_OPEN.pop.querySelectorAll('[data-mv]').forEach(function (b) {
        b.addEventListener('click', function (e) {
            e.stopPropagation();
            DATE_OPEN.view = new Date(y, m + +b.dataset.mv, 1);
            paintDate();
            placeDate(DATE_OPEN.anchor, DATE_OPEN.pop);
        });
    });
    DATE_OPEN.pop.querySelectorAll('[data-day]').forEach(function (b) {
        b.addEventListener('click', function (e) {
            e.stopPropagation();
            setDate(input, b.dataset.day);
            closeDate();
        });
    });
    DATE_OPEN.pop.querySelector('[data-dp="clear"]').addEventListener('click', function (e) {
        e.stopPropagation();
        setDate(input, '');
        closeDate();
    });
    DATE_OPEN.pop.querySelector('[data-dp="today"]').addEventListener('click', function (e) {
        e.stopPropagation();
        setDate(input, isoDate(new Date()));
        closeDate();
    });

    if (DATE_OPEN.anchor) placeDate(DATE_OPEN.anchor, DATE_OPEN.pop);
}

var CALENDAR = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
    + '<rect x="3.5" y="5" width="17" height="15" rx="2.5"/>'
    + '<path d="M8 3v4M16 3v4M3.5 10h17"/></svg>';

function enhanceDate(input) {
    if (input.closest('.native-date')) return;

    var wrap = document.createElement('span');
    wrap.className = 'native-date';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'date-control';
    btn.setAttribute('aria-haspopup', 'dialog');
    btn.setAttribute('aria-label', 'Choose a date');
    var lab = document.createElement('span');
    lab.className = 'date-label';
    lab.textContent = dateLabelText(input);
    btn.appendChild(lab);
    btn.insertAdjacentHTML('beforeend', CALENDAR);
    wrap.appendChild(btn);
    wrap.classList.toggle('empty', !input.value);

    btn.addEventListener('click', function (e) {
        e.stopPropagation();
        var willOpen = !wrap.classList.contains('open');
        closeFloating();
        closeDate();
        if (!willOpen) return;

        var pop = document.createElement('div');
        pop.className = 'date-pop';
        document.body.appendChild(pop);
        wrap.classList.add('open');
        DATE_OPEN.pop = pop;
        DATE_OPEN.wrap = wrap;
        DATE_OPEN.anchor = btn;
        DATE_OPEN.input = input;
        var seed = parseIso(input.value) || new Date();
        DATE_OPEN.view = new Date(seed.getFullYear(), seed.getMonth(), 1);
        paintDate();
    });
}

function enhanceAllDates(root) {
    (root || document).querySelectorAll('input[type=date]').forEach(enhanceDate);
}

/* Pages write the value programmatically (a copy, a reset), so the visible
   label has to be re-read after that — same contract as `refreshSelect`. */
export function syncDates(root) {
    (root || document).querySelectorAll('input[type=date]').forEach(function (input) {
        var wrap = input.closest('.native-date');
        if (!wrap) return;
        var lab = wrap.querySelector('.date-label');
        if (lab) lab.textContent = dateLabelText(input);
        wrap.classList.toggle('empty', !input.value);
    });
}
