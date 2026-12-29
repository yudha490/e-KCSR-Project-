/*
 * The mockup's `.cdlg` confirm box: a form that removes something asks first,
 * in the app's own chrome instead of `window.confirm`, which cannot be styled
 * and blocks the page.
 *
 *   <form data-confirm="Delete this system?" data-confirm-name="Anyer 001"
 *         data-confirm-body=" Its 2 fields go with it." data-confirm-yes="Delete system">
 *
 * The box is built once on first use. Focus lands on Cancel: a destructive
 * press must not be the one Enter chooses.
 *
 * The name and body are written as text nodes, never `innerHTML`. A record
 * name is engineer-entered, and an attribute is HTML-decoded when parsed, so
 * `&lt;img onerror&gt;` typed into a name would arrive here as live markup.
 */
var dlg = null, pending = null;

function build() {
    dlg = document.createElement('div');
    dlg.className = 'cdlg';
    dlg.setAttribute('role', 'dialog');
    dlg.setAttribute('aria-modal', 'true');
    dlg.innerHTML =
        '<div class="box">' +
            '<div class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">' +
                '<path d="M12 8v5M12 16.5v.01"/>' +
                '<path d="M10.3 3.9 2.6 17.4A2 2 0 0 0 4.3 20.4h15.4a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>' +
            '</svg></div>' +
            '<h4></h4><p></p>' +
            '<div class="row"><button class="btn" type="button" data-c="no">Cancel</button>' +
            '<button class="btn danger" type="button" data-c="yes"></button></div>' +
        '</div>';
    document.body.appendChild(dlg);

    dlg.addEventListener('click', function (e) {
        if (e.target === dlg) { close(); return; }        /* the scrim */
        var b = e.target.closest('[data-c]');
        if (!b) return;
        if (b.dataset.c === 'yes') {
            var form = pending;
            /* read the per-press data BEFORE close(), which clears it */
            var act = form ? form.dataset.confirmAction : null;
            var meth = form ? form.dataset.confirmMethod : null;
            close();
            if (form) {
                /* the guard keeps this from being asked twice */
                form.dataset.confirmed = '1';
                /* a form whose action only becomes the delete endpoint once
                   the reader said yes (the Systems tab's ×), and whose
                   `_method=DELETE` must not ride along on a Cancel */
                if (act) form.setAttribute('action', act);
                if (meth) {
                    var m = document.createElement('input');
                    m.type = 'hidden'; m.name = '_method'; m.value = meth;
                    form.appendChild(m);
                }
                form.requestSubmit ? form.requestSubmit() : form.submit();
                /* the guard is for this one submit only: a second × press on
                   the same form has to ask again */
                delete form.dataset.confirmed;
            }
        } else {
            close();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (!dlg.classList.contains('on')) return;
        if (e.key === 'Escape') { e.stopPropagation(); close(); }
    }, true);
}

function close() {
    dlg.classList.remove('on');
    if (pending) {
        /* the confirm data is written per press, so it must not survive a
           Cancel into the next submit of the same form (opsForm posts both
           the grid save and the × delete) */
        delete pending.dataset.confirm;
        delete pending.dataset.confirmName;
        delete pending.dataset.confirmBody;
        delete pending.dataset.confirmLead;
        delete pending.dataset.confirmYes;
        delete pending.dataset.confirmAction;
        delete pending.dataset.confirmMethod;
    }
    pending = null;
}

/* capture on document, registered at import time so it runs before the
   splash listener in app.js: the request must not start behind the dialog */
document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (!form.dataset.confirm || form.dataset.confirmed) return;

    e.preventDefault();
    e.stopImmediatePropagation();
    if (!dlg) build();

    pending = form;
    dlg.querySelector('h4').textContent = form.dataset.confirm;
    /* one <b> around the name, built as nodes — see the header note */
    var p = dlg.querySelector('p');
    p.textContent = '';
    /* `data-confirm-lead` replaces the delete wording with a sentence that
       starts at the name: "<b>name</b> goes with its columns …" */
    if (form.dataset.confirmLead) {
        if (form.dataset.confirmName) {
            var n = document.createElement('b');
            n.textContent = form.dataset.confirmName;
            p.append(n, ' ');
        }
        p.append(form.dataset.confirmLead);
    } else if (form.dataset.confirmName) {
        p.append('Deleting ');
        var b = document.createElement('b');
        b.textContent = form.dataset.confirmName;
        p.append(b, ' cannot be undone.');
    } else {
        p.append('This cannot be undone.');
    }
    /* what else goes with it, already a finished sentence from the blade */
    if (form.dataset.confirmBody) p.append(form.dataset.confirmBody);
    dlg.querySelector('[data-c=yes]').textContent = form.dataset.confirmYes || 'Delete';
    dlg.classList.add('on');
    dlg.querySelector('[data-c=no]').focus();
}, true);
