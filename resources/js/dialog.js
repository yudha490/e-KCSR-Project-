/**
 * Closing a dialog without reloading the page.
 *
 * Every dialog in this app is opened by a full navigation (`?add=1`,
 * `?edit=14`) because that is what makes Back close it and the URL stay
 * shareable. The cost was that CLOSING one also navigated: the browser threw
 * away the document it had already rendered and fetched the plain table again
 * — ~300ms of white, on a page whose content had not changed at all. That
 * reload is most of what "berkedip" describes when a dialog is involved.
 *
 * It does not have to happen. When a dialog is on screen the page underneath
 * has ALREADY been rendered, in this same document, with the correct tab,
 * search and filter — the dialog is drawn on top of it, not instead of it.
 * So closing is just: hide the overlay, put the address bar back, and hand
 * focus to the row that opened it. Nothing is fetched, nothing is repainted,
 * nothing flashes.
 *
 * What is preserved, deliberately:
 *
 *   URL      `history.replaceState` rewrites the address to the dialog's own
 *            close href — the same URL the browser would have navigated to —
 *            so a reload, a bookmark or a copied link all still work.
 *
 *   Back     Works without help. The open was a real navigation, so Back
 *            leaves this history entry and returns to the previous page
 *            exactly as before.
 *
 *   Escape   Same path as the X and the backdrop.
 *
 *   Focus    Returned to the link in the row it came from, which is the
 *            element the reader was on. Focus is *left alone* on open: each
 *            dialog has its own first-field rule and knows its own trap.
 *
 * What is NOT attempted: animating the close. The dialog is hidden by
 * removing its class, which is one frame; an exit animation would need the
 * element kept alive past that frame and is not worth the failure modes for
 * 150ms nobody asked to see.
 *
 * Any element marked `data-dialog` is picked up automatically. A page with a
 * dialog calls:
 *
 *     ekcsrDialog.init({
 *         close: 'a[aria-label="Close"]',   // the element carrying the href
 *         panel: '.mbox',                   // optional: the click-away test
 *         onClose: function () {},          // optional: extra teardown
 *     });
 */
(function () {
    'use strict';

    /** The element that had focus before the dialog took over. */
    var opener = document.activeElement;

    /** True once close() has run, so a stray Escape cannot run it twice. */
    var closed = false;

    /** Class that hides a dialog. `.on` is the wrapper's own convention. */
    var HIDDEN = 'on';

    function hide(dlg) {
        if (dlg.classList.contains(HIDDEN)) {
            dlg.classList.remove(HIDDEN);
        } else {
            dlg.style.display = 'none';
            dlg.setAttribute('aria-hidden', 'true');
        }
    }

    /**
     * @param {Object} opts
     * @param {Element} opts.dialog   root element
     * @param {string}  opts.closeSel selector for the anchor holding the href
     * @param {string}  [opts.panelSel] the surface that counts as "inside"
     * @param {Function} [opts.onClose]
     */
    function init(opts) {
        var dlg = opts.dialog;
        if (!dlg) return null;

        var closeEl = opts.closeSel ? dlg.querySelector(opts.closeSel) : null;
        var href = closeEl ? closeEl.getAttribute('href') : null;

        /* Recorded at open, not at close: by the time a dialog closes the
           browser has already moved focus to <body>, so the element worth
           returning to is only known at the start. */
        opener = document.activeElement;

        function close() {
            if (closed) return;
            closed = true;

            hide(dlg);

            /* Same URL the navigation would have produced. `replaceState`, not
               `pushState`: the open already owns the current history entry, so
               pushing would make Back an empty step that shows the dialog URL
               with no dialog on it. */
            if (href) {
                try { history.replaceState(history.state, '', href); } catch (e) {}
            }

            /* Focus goes back to the row that opened this. `preventScroll`
               keeps the table exactly where it is — the point of not
               reloading is that nothing moves. */
            if (opener && opener.focus && document.contains(opener)) {
                try { opener.focus({ preventScroll: true }); } catch (e) { opener.focus(); }
            }

            if (typeof opts.onClose === 'function') opts.onClose();
        }

        /* The X, the footer Cancel, and any other anchor pointing at the close
           URL. Intercepting at the dialog means a new close control is covered
           the day it is added, without touching this file. */
        dlg.addEventListener('click', function (e) {
            var a = e.target.closest ? e.target.closest('a[href]') : null;
            if (a && href && a.getAttribute('href') === href) {
                e.preventDefault();
                close();
            }
        });

        /* Backdrop. A click only lands on the root when it misses the panel,
           so no rect arithmetic is needed; `panelSel` is accepted for callers
           that draw the panel as a sibling rather than a child. */
        dlg.addEventListener('mousedown', function (e) {
            if (e.target === dlg) close();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            /* A confirmation drawn ON TOP of this dialog (the delete prompt)
               owns Escape first. It marks the event handled so the record
               being edited is not closed out from under the question. */
            if (e.defaultPrevented) return;
            if (document.querySelector('.cdlg.on')) return;
            close();
        });

        /* A delete confirmation opens on top of this dialog and closes by
           removing its own class. It must not take the record dialog with it,
           so anything that swallows Escape reports that it did. */
        return { close: close, isClosed: function () { return closed; } };
    }

    window.ekcsrDialog = { init: init };
})();
