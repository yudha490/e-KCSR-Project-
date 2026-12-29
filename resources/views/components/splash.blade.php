{{--
    Two different things share this element, and they must not be confused:

      splash   — a plain standing mark. Only when you ARRIVE at the login
                 screen (first visit or a refresh). No water.
      loading  — the mark filling with liquid: the waterline is a rolling
                 wave, not a straight edge.

    $mode:
      landing — this page may play the splash (the login screen)
      none    — this page never plays it; the element is only here so its
                forms can show the loading state (the app shell, for logout)

    The water is two masks over the same logo: a slow, low-crested back
    surface and the front one. Two surfaces moving at different speeds are
    what stop the wave from reading as one repeating stamp. Everything inside
    a mask must stay fully opaque — any transparency there leaves the logo
    half-painted in a soft blob — so the back layer is tinted, not faded:
    it is painted as its own copy of the logo, never as a transparent mask.
--}}
@props(['mode' => 'none'])

{{-- Rendered hidden when this page has no splash to play. The class has to
     be in the HTML, not set by the script at the bottom: .splash ships with
     opacity:1, so an in-app page would paint the full-screen plate for one
     frame on every navigation before the script hid it. That frame is the
     "splash" that showed up when moving between pages after sign-in.
     The loading state (logout) removes the class itself — see show(). --}}
<div class="splash{{ $mode === 'none' ? ' is-gone' : '' }}" id="splash" data-mode="{{ $mode }}" aria-hidden="true">
    <div class="splash-mark">
        <svg class="liquid" viewBox="0 0 242 260" role="img" aria-label="Kurita">
            <defs>
                {{-- one period is 121 units. The path must still cover the
                     whole 242-wide box at BOTH ends of the roll: at -121 it
                     sits 121 to the left, so it has to reach -242+121 on the
                     left and 242+121 on the right. A path that only reaches
                     the right edge at rest leaves the right quarter of the
                     logo dry — that empty right side is what this width is
                     for. The wave must also stay fully opaque: this is a
                     mask, and any transparency leaves the logo half-painted
                     in a soft blob instead of revealing it. --}}
                <mask id="splashWater" maskUnits="userSpaceOnUse" x="0" y="0" width="242" height="260">
                    <g class="rise">
                        <g class="roll">
                            <path d="M-242 0 q 30.25 -13 60.5 0 t 60.5 0 t 60.5 0 t 60.5 0 t 60.5 0 t 60.5 0 t 60.5 0 t 60.5 0 t 60.5 0 t 60.5 0 t 60.5 0 L 484 300 L -242 300 Z" fill="#fff"/>
                        </g>
                    </g>
                </mask>

                {{-- the back surface: same period, half the amplitude, and it
                     lags by a fifth of the roll so the two crests never meet.
                     Sits a few units lower so it reads as behind. --}}
                <mask id="splashWaterBack" maskUnits="userSpaceOnUse" x="0" y="0" width="242" height="260">
                    <g class="rise rise-back">
                        <g class="roll roll-back">
                            <path d="M-242 14 q 30.25 -7 60.5 14 t 60.5 -14 t 60.5 14 t 60.5 -14 t 60.5 14 t 60.5 -14 t 60.5 14 t 60.5 -14 t 60.5 14 t 60.5 -14 t 60.5 14 L 484 300 L -242 300 Z" fill="#fff"/>
                        </g>
                    </g>
                </mask>
            </defs>

            {{-- the empty vessel: barely there, so the fill carries the eye --}}
            <image class="ghost" href="{{ asset('images/kurita-logo-full.png') }}"
                   width="242" height="260" preserveAspectRatio="xMidYMid meet"/>

            {{-- the back surface, tinted so it stays distinguishable where the
                 front has not reached yet --}}
            <g mask="url(#splashWaterBack)" class="back">
                <image href="{{ asset('images/kurita-logo-full.png') }}"
                       width="242" height="260" preserveAspectRatio="xMidYMid meet"/>
            </g>

            {{-- the filled mark --}}
            <g mask="url(#splashWater)">
                <image href="{{ asset('images/kurita-logo-full.png') }}"
                       width="242" height="260" preserveAspectRatio="xMidYMid meet"/>
            </g>
        </svg>
    </div>
</div>

@once
    <script>
        (function () {
            var el = document.getElementById('splash');
            if (!el) return;
            var KEY = 'ekcsr-loading';

            window.ekcsrSplash = {
                show: function (hold) {
                    el.classList.remove('is-gone');
                    /* An earlier dissolve left its own transition inline.
                       Inline shorthand replaces the whole list, so the class
                       rule's `transform 1.15s` is gone and the water snaps
                       full instead of climbing — the second sign-in of a
                       session ran dry. drop it and the class rule wins. */
                    el.style.transition = '';
                    /* both are left over from a previous dissolve. is-full
                       would win the cascade against is-loading (it is declared
                       later) and the fill would arrive already full; settle
                       would make hide() refuse to ever take the plate down
                       again. */
                    el.classList.remove('is-full');
                    delete el.dataset.settle;
                    /* Force the below-water position to be resolved before the
                       fill class lands. Deferring is not enough in a background
                       tab: rendering steps are throttled there, so both class
                       changes land in one recalc and the fill has start == end
                       — no animation at all. Reading offsetHeight runs the
                       recalc now, whatever the tab is doing. */
                    void el.offsetHeight;
                    el.classList.add('is-loading');
                    /* Only a held submit (sign in / sign out) arrives with the
                       water already full, so only it may dissolve in on the far
                       side. A plain form submit must not: its next page would
                       replay a full-screen plate for a list refresh. The start
                       time travels with the navigation because without it the
                       next page cannot tell how much water is already drawn. */
                    if (hold) {
                        try { sessionStorage.setItem(KEY, String(Date.now())); } catch (e) {}
                    }
                },
                hide: function () {
                    /* a plate that is mid-dissolve owns its own classes:
                       dropping is-loading would bring the logo back to full
                       brightness halfway through the fade */
                    if (el.dataset.settle) return;
                    el.classList.remove('is-loading');
                    if (el.dataset.mode === 'none') el.classList.add('is-gone');
                }
            };

            /* "#nosplash" keeps automated renders clean, "#splash" pins the
               state so it can be inspected — same convention as the mockup */
            var hash = location.hash;
            if (hash === '#nosplash') { el.classList.add('is-gone'); return; }
            var pinned = hash === '#splash';

            var started = 0;
            try { started = parseInt(sessionStorage.getItem(KEY) || '0', 10) || 0; } catch (e) {}
            var pending = started > 0;
            if (pending) {
                /* The page we just left held its submit until the water had
                   reached the top (MIN_RISE in app.js), so we arrive with a
                   full mark. Cutting straight to the page is what reads as a
                   blink: the eye is on a bright logo, then suddenly it is
                   news. So ship the plate visible and full, then dissolve it.
                   Marked with dataset so hide() leaves this fade alone.
                   If the flag is old the fill was never seen, so fall back to
                   the old instant hide rather than fading nothing. */
                try { sessionStorage.removeItem(KEY); } catch (e) {}

                var fresh = Date.now() - started < 8000;
                if (!fresh) {
                    el.style.transition = 'none';
                    el.classList.add('is-gone');
                    return;
                }

                el.dataset.settle = '1';
                /* mode none ships this element hidden, so it has to be
                   brought back explicitly to be faded out at all */
                el.classList.remove('is-gone');
                el.classList.add('is-full');
                var dissolve = function () {
                    /* the plate is parsed in this very turn, so it has no
                       resolved style yet; setting the transition and the class
                       together makes the hidden state its first computed
                       value, and it snaps instead of fading. Deferring one
                       task gives the style a chance to resolve first.
                       setTimeout, not rAF: a background tab never runs rAF,
                       and this element covers the whole page. */
                    setTimeout(function () {
                        el.style.transition = 'opacity .34s ease-out, visibility .34s';
                        el.classList.add('is-gone');
                    }, 0);
                };
                if (document.readyState === 'complete') dissolve();
                else window.addEventListener('load', dissolve);
                return;
            }

            /* a restored page (back/forward) already showed its splash */
            var restored = (performance.getEntriesByType('navigation')[0] || {}).type === 'back_forward';
            if (el.dataset.mode !== 'landing' || (restored && !pinned)) {
                el.classList.add('is-gone');
                return;
            }
            if (pinned) return;

            if (!pinned) {
                /* hold the whole mark for a beat, then fade. Fading on the
                   same frame it appears is what reads as a flicker.
                   The fade is opt-in here because hiding is a hard cut
                   everywhere else — this is the only exit meant to be seen. */
                var release = function () {
                    setTimeout(function () {
                        el.style.transition = 'opacity .45s ease-out, visibility .45s';
                        el.classList.add('is-gone');
                    }, 620);
                };
                if (document.readyState === 'complete') release();
                else window.addEventListener('load', release);
            }
        })();
    </script>
@endonce
