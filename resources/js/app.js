import './bootstrap';
import './confirm';
import './dialog';
import './panel';
import { gridCalc, waterCalc } from './grid-calc';
import gsap from 'gsap';
import { initLoginBg } from './login-bg';
import { initSelects, refreshSelect, syncDates } from './select';

window.gsap = gsap;

/*
 * Entrance animation that can never leave the page blank.
 *
 * A tween parked at opacity .2 is what a background tab looks like: the
 * browser stops requestAnimationFrame, so the first frame of a `from()` tween
 * is the one that stays painted.  So: skip the animation when the document is
 * not visible, and clear every inline style shortly after load no matter what.
 * The content is readable either way — the motion is only a nicety.
 */
function reveal(selector, opts) {
    const els = gsap.utils.toArray(selector);
    if (!els.length) return;

    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduced || document.visibilityState !== 'visible') return;

    gsap.fromTo(els,
        { y: opts.y, autoAlpha: 0 },
        {
            y: 0,
            autoAlpha: 1,
            duration: opts.duration,
            ease: 'power2.out',
            stagger: opts.stagger,
            delay: opts.delay || 0,
            clearProps: 'transform,opacity,visibility',
        });

    /* safety net: whatever happens to the ticker, the page is legible by then */
    window.setTimeout(function () {
        gsap.set(els, { clearProps: 'transform,opacity,visibility' });
    }, 1200);
}

(function measureScrollbar() {
    var body = document.querySelector('.body');
    if (!body) return;
    var apply = function () {
        var gutter = body.offsetWidth - body.clientWidth;
        /* 0 is legitimate (overlay scrollbars) and must be written, not
           skipped — but a measurement taken while the body is not yet
           laid out also reads 0, which would then hide the correction. */
        if (body.offsetWidth > 0) {
            document.documentElement.style.setProperty('--sb', gutter + 'px');
            document.documentElement.setAttribute('data-sb', 'ready');
        }
    };
    /* Before the first paint: `app.js` is a deferred module, so this
       module body runs after the DOM is parsed and before the first
       frame is presented. The rAF pass catches the case where the
       engine refused to lay out synchronously and the first read was 0. */
    apply();
    requestAnimationFrame(apply);
    window.addEventListener('resize', apply);
})();

document.addEventListener('DOMContentLoaded', function () {
    /* `reveal` is NOT called here any more — see its own note below.

       The entrance tween was written for the login screen, where a card rising
       off the water is the point and the page loads once. Master data is the
       opposite: every tab, every Add and every Close is a full document load,
       so the tween replayed on each one and the page's two top blocks spent
       their first ~360ms invisible. With 296ms of server time in front of it
       the content was blank for about two-thirds of a second per click, and
       at 60fps a fade that restarts that often reads as the page blinking
       rather than as motion.

       The mockup has no entrance animation anywhere (`grep data-anim|gsap` in
       mockup/ returns nothing) — only 120–180ms hover/state transitions. So
       this was never part of the design being reproduced. The function is kept
       because the reveal *is* still wanted on the login screen's cards, which
       animate from `login-bg.js` instead; anything that wants it can call
       `window.ekcsrReveal(selector, opts)` and get the blank-page safety net
       with it. */
    window.ekcsrReveal = reveal;
    initLoginBg();
    /* the mockup's own dropdown; the browser's popup cannot be styled */
    window.enhanceSelects = initSelects();
    /* a list rewritten in place keeps its painted control holding the OLD
       options; a page with a dependent picker calls this to rebuild it */
    window.refreshSelect = refreshSelect;
    /* the same contract for a date whose value was written by script */
    window.syncDates = syncDates;

    /*
     * The real scrollbar width, measured rather than assumed.
     *
     * `--sb` in app.css is a 10px guess, and the two rules that depend on it
     * are the floating topbar's `right: max(--gap, --sb)` and `.body`'s
     * `padding-right: max(0, --gap - --sb)`. Together they keep the topbar's
     * right edge on the same vertical line as every card, button and table
     * under it — but only if `--sb` is the width the platform actually draws.
     * Chrome here draws 11, so both landed a pixel apart, and a hardcoded
     * value cannot be right everywhere: it is 15/17 on other Windows
     * settings, 0 when the scrollbar is an overlay, and different again on
     * macOS. Measuring once at startup and writing the value back onto
     * `:root` makes the two rules agree by construction.
     *
     * `.body` is the scrolling element, so its offsetWidth minus its
     * clientWidth is exactly the gutter. Measured after layout, and re-run on
     * resize because the gutter depends on zoom and on the platform's
     * scrollbar settings.
     *
     * RUN IT TWICE, AND EARLY. Measured: this wrote 11 over a 10px default,
     * moving `.body`'s padding-right from 2px to 1px and the content from
     * `right: max(12, x)` to `max(12, 11)`. Between the first paint and this
     * write the page is laid out with the wrong `--sb`, and the correction
     * lands as a visible one-pixel right-then-back "geser" — the shift
     * PerformanceObserver cannot even see, because it happens before the
     * first frame it reports. The class set by the head script below lets
     * CSS hold the gutter until the real value is known.
     */

    /*
     * Any form that leaves the page gets the loading splash. This is the half
     * that makes a break-glass sign-in feel like work in progress rather than
     * a dead button: the request takes a bcrypt verify (~200ms) plus a round
     * trip, and without a response the page just sits there.
     *
     * The submit is held for the length of the water rise (MIN_RISE) when the
     * form carries data-loading-hold — sign in and sign out. The animation
     * must not be cut short by a fast response: on a warm server the request
     * lands in 280ms, so the plate would vanish mid-fill and read as a
     * glitch. Firing the request late is the trade: the fill always
     * completes, whatever the server does. Forms that only reload a list are
     * not held — waiting a second for a filter would be a worse joke.
     *
     * Opt out of the splash entirely with data-no-splash.
     */
    var MIN_RISE = 1150; /* keep in step with .splash-mark .rise in app.css */

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (form.hasAttribute('data-no-splash')) return;

        var hold = form.hasAttribute('data-loading-hold') &&
            !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (window.ekcsrSplash) window.ekcsrSplash.show(hold);

        if (!form.hasAttribute('data-loading-hold')) return;
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

        /* the overlay hides the button, but Enter still reaches the form */
        if (form.dataset.splashHeld) { e.preventDefault(); return; }
        form.dataset.splashHeld = '1';

        e.preventDefault();
        window.setTimeout(function () {
            /* form.submit() skips this listener, so no re-entry */
            HTMLFormElement.prototype.submit.call(form);
        }, MIN_RISE);
    }, true);

    /* a request that never leaves (validation blocked, browser cancelled the
       navigation) must not leave the plate up */
    window.addEventListener('pageshow', function (e) {
        if (window.ekcsrSplash) window.ekcsrSplash.hide();
    });

    /* An ⓘ note is a click away, not a hover away. The mockup toggles `.on` on
       its wrap (master.html:2001) so the same pop can be opened on a touch
       screen and dismissed by clicking anywhere else; app.css only ever showed
       it on :hover, which made every note unreadable on the devices this app is
       carried around on. Keyboard is already covered by :focus-visible. */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest && e.target.closest('.flagnote-btn');
        var wraps = [].slice.call(document.querySelectorAll('.flagnote-wrap.on'));
        if (!btn) {
            wraps.forEach(function (w) { w.classList.remove('on'); });
            return;
        }
        var wrap = btn.closest('.flagnote-wrap');
        wraps.forEach(function (w) { if (w !== wrap) w.classList.remove('on'); });
        if (wrap) wrap.classList.toggle('on');
    });
});

/* The inline script on the report page runs BEFORE this module (see the
   anti-flicker note about ES modules), so it cannot `import`. It calls this
   global instead; the definition still lives in one file. */
window.ekcsrGridCalc = gridCalc;
window.ekcsrWaterCalc = waterCalc;
