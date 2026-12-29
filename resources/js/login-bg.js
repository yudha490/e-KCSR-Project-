import gsap from 'gsap';

/**
 * Login backdrop: a body of water below, clear air above.
 *
 * The composition, from top to bottom:
 *   - clear surface behind the cards, so nothing fights the form;
 *   - a soft horizon;
 *   - a water body filling the lower part of the viewport, drawn as a handful
 *     of thin wave lines whose amplitude and spacing grow toward the bottom,
 *     which is what gives a flat page depth.
 *
 * Touch: moving the pointer over the water drops concentric ripples that
 * expand and fade. That is the interactive layer, and it is the product's own
 * subject (water treatment) rather than generic decoration.
 *
 * One canvas, hairline strokes, low alpha. Reduced motion hides it entirely.
 */
export function initLoginBg() {
    const root = document.getElementById('loginBg');
    if (!root) return;

    const canvas = root.querySelector('canvas');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (reduced) {
        root.classList.add('is-static');
        return;
    }

    const ctx = canvas.getContext('2d');
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const ripples = [];
    let w = 0;
    let h = 0;
    let horizon = 0;
    let rgb = '0, 90, 158';
    /* the crest of a ripple catches the light, so it is drawn lighter than the water */
    let hi = '255, 255, 255';
    /* and the trough just under it is darker than the water */
    let sh = '0, 74, 132';
    let dark = false;

    /* fraction of the viewport height where the water starts. Raised from
       .54 so the page reads as a body of water rather than a strip at the
       bottom; the body still starts almost transparent, so the cards sit in
       shallow water and the copy stays calm. */
    const HORIZON = 0.30;

    function readTheme() {
        dark = document.documentElement.dataset.theme === 'dark';
        rgb = dark ? '124, 192, 250' : '0, 110, 180';
        hi = dark ? '196, 228, 255' : '255, 255, 255';
        sh = dark ? '20, 52, 84' : '0, 74, 132';
    }

    function resize() {
        w = root.clientWidth;
        h = root.clientHeight;
        canvas.width = Math.round(w * dpr);
        canvas.height = Math.round(h * dpr);
        canvas.style.width = w + 'px';
        canvas.style.height = h + 'px';
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        horizon = h * HORIZON;
    }

    /* vertical perspective: lines crowd near the horizon, spread near the edge */
    function rowY(i, rows) {
        const p = i / (rows - 1);           // 0 at horizon, 1 at the bottom edge
        const eased = Math.pow(p, 1.7);
        return horizon + eased * (h - horizon) * 1.06;
    }

    /* the wave height at x, for one of the depth rows */
    function waveY(x, baseY, amp, t, depth) {
        const k = x / Math.max(w, 1);
        return baseY +
            Math.sin(k * 6.2 + t * 1.5 + depth * 1.2) * amp +
            Math.sin(k * 12.5 - t * 0.95 + depth * 2.4) * amp * 0.4 +
            Math.sin(k * 24.0 + t * 0.5 + depth * 3.8) * amp * 0.14;
    }

    function drawWater(time) {
        const rows = 7;
        /* half the sampling step: the crests are twice as dense now, and a
           20px step would cut a hump into a straight chamfer */
        const step = w < 700 ? 6 : 10;

        /* the body is ONE fill on the nearest wave, painted with a single
           vertical ramp. It used to be seven flat bands stacked, and each
           band edge landed as a hard horizontal seam across the page — the
           alpha stepped 11, 24, 38, 54, 71, 89 down the viewport instead of
           fading. Depth now comes from the gradient, not from stacking.
           The end value matches what the stacked bands added up to (~0.36),
           because a paler ramp than that reads as "the fade is gone". */
        const body = ctx.createLinearGradient(0, horizon, 0, h + 40);
        body.addColorStop(0, `rgba(${rgb}, 0.012)`);
        body.addColorStop(0.22, `rgba(${rgb}, 0.075)`);
        body.addColorStop(0.65, `rgba(${rgb}, 0.21)`);
        body.addColorStop(1, `rgba(${rgb}, 0.36)`);

        ctx.beginPath();
        ctx.moveTo(-30, h + 40);
        for (let x = -30; x <= w + 30; x += step) {
            ctx.lineTo(x, waveY(x, rowY(0, rows), 3.6 * (w / 1280 + 0.3), time, 0));
        }
        ctx.lineTo(w + 30, h + 40);
        ctx.closePath();
        ctx.fillStyle = body;
        ctx.fill();

        /* the crests inside the body: hairlines that give the flat fill its
           layers. They fade toward the horizon, where the fill is already
           almost transparent — a bright line up there would re-draw the hard
           edge the gradient just removed. */
        for (let i = 1; i < rows; i++) {
            const depth = i / (rows - 1);
            const baseY = rowY(i, rows);
            const amp = 3 + depth * 26 * (w / 1280 + 0.3);
            const t = time * (1 - depth * 0.3);

            ctx.beginPath();
            for (let x = -30; x <= w + 30; x += step) {
                const y = waveY(x, baseY, amp, t, depth);
                if (x === -30) ctx.moveTo(x, y);
                else ctx.lineTo(x, y);
            }
            ctx.strokeStyle = `rgba(${rgb}, ${0.04 + depth * 0.13})`;
            ctx.lineWidth = depth < 0.3 ? 1.2 : 1;
            ctx.stroke();
        }

        /* the horizon: one bright hairline, the only hard edge in the scene */
        ctx.beginPath();
        ctx.moveTo(0, horizon);
        ctx.lineTo(w, horizon);
        const grad = ctx.createLinearGradient(0, 0, w, 0);
        grad.addColorStop(0, `rgba(${rgb}, 0)`);
        grad.addColorStop(0.5, `rgba(${rgb}, 0.34)`);
        grad.addColorStop(1, `rgba(${rgb}, 0)`);
        ctx.strokeStyle = grad;
        ctx.lineWidth = 1;
        ctx.stroke();
    }

    function drawRipples(t) {
        for (let i = ripples.length - 1; i >= 0; i--) {
            const rp = ripples[i];
            const age = (t - rp.t0) / 1000;
            if (age > 1.0) {
                ripples.splice(i, 1);
                continue;
            }
            const p = Math.max(0, age);          // 0 → 1 over the ring's life
            const life = 1 - p;
            /* a real wave front leaps out, then eases: 8px at birth up to ~88px.
               The ring is meant to be seen — the earlier cap of 29px read as a speck */
            const radius = 8 + Math.pow(p, 0.55) * 80;
            const alpha = 0.34 * life * life;
            /* a ring on water viewed at a shallow angle is an ellipse, not a circle:
               squashed as it approaches the horizon, rounder as it comes forward */
            const depth = Math.min(1, Math.max(0, (rp.y - horizon) / Math.max(1, h - horizon)));
            const squash = 0.24 + depth * 0.30;
            ctx.beginPath();
            ctx.ellipse(rp.x, rp.y, radius, radius * squash, 0, 0, Math.PI * 2);
            /* a crest on pale water reads as a darker blue line with a light rim
               just above it; the order matters or the ring vanishes into the water */
            ctx.strokeStyle = `rgba(${sh}, ${alpha * 1.2})`;
            ctx.lineWidth = 1.3;
            ctx.stroke();
            ctx.beginPath();
            ctx.ellipse(rp.x, rp.y - 1, radius, radius * squash, 0, 0, Math.PI * 2);
            ctx.strokeStyle = `rgba(${hi}, ${alpha})`;
            ctx.lineWidth = 1;
            ctx.stroke();
        }
    }

    /* a resting pointer keeps dropping water on the same spot, so the surface
       answers even when nothing moves: a drop falls, its ring dies, another
       falls. The jitter stops it reading as a metronome. */
    let lastIdleDrop = 0;
    function idleDrops() {
        if (!cursor.on) return;
        const now = performance.now();
        if (now - cursor.movedAt < 700) return;      // still settling after a move
        if (now - lastIdleDrop < 1400) return;
        lastIdleDrop = now;
        ripples.push({
            x: cursor.x + (Math.random() - 0.5) * 12,
            y: cursor.y + (Math.random() - 0.5) * 4,
            t0: now,
        });
        if (ripples.length > 4) ripples.shift();
    }

    /* a faint anchor under the pointer for the gaps between drops, so the spot
       is never empty; the life comes from the droplets, not from this ring */
    function drawCursor() {
        if (!cursor.on || ripples.length) return;
        const idle = performance.now() - cursor.movedAt;
        if (idle < 240) return;

        const fade = Math.min(1, (idle - 240) / 420);
        const depth = Math.min(1, Math.max(0, (cursor.y - horizon) / Math.max(1, h - horizon)));
        const squash = 0.24 + depth * 0.30;
        /* breathes while it waits, so still water never looks frozen */
        const breathe = Math.sin(performance.now() * 0.0022) * 0.5 + 0.5;
        const radius = 10 + breathe * 2.5;
        const alpha = (0.12 + breathe * 0.07) * fade;

        ctx.beginPath();
        ctx.ellipse(cursor.x, cursor.y, radius, radius * squash, 0, 0, Math.PI * 2);
        ctx.strokeStyle = `rgba(${sh}, ${alpha * 1.2})`;
        ctx.lineWidth = 1.4;
        ctx.stroke();
        ctx.beginPath();
        ctx.ellipse(cursor.x, cursor.y - 1.2, radius, radius * squash, 0, 0, Math.PI * 2);
        ctx.strokeStyle = `rgba(${hi}, ${alpha})`;
        ctx.lineWidth = 1;
        ctx.stroke();
    }

    /* the sky is the same running gradient every frame, so paint it once */
    let sky = null;
    let skyW = 0, skyH = 0;
    function skyCanvas() {
        if (sky && skyW === w && skyH === h) return sky;
        const c = document.createElement('canvas');
        c.width = w; c.height = h;
        const x = c.getContext('2d');
        const g = x.createLinearGradient(0, 0, 0, horizon);
        g.addColorStop(0, `rgba(${rgb}, .085)`);
        g.addColorStop(0.55, `rgba(${rgb}, .045)`);
        g.addColorStop(1, 'rgba(255, 255, 255, 0)');
        x.fillStyle = g;
        x.fillRect(0, 0, w, horizon);
        sky = c; skyW = w; skyH = h;
        return c;
    }

    /* ---- evaporation -------------------------------------------------------
       Pinpricks of water lifting off the surface, not a soft haze. A soft
       blob reads as smoke or a smudge; a speck reads as a droplet that has
       left the water. They are drawn as plain circles — no sprite, no
       per-particle gradient — because at this size the gradient is invisible
       and the state changes would cost more than the fill.
       Kept sparse and slow: if you can count them, there are too many. */
    const mist = [];
    const MIST_MAX = 90;
    let lastMist = 0;

    function spawnMist(now) {
        if (now - lastMist < 90) return;
        lastMist = now;
        for (let k = 0; k < 2; k++) {
            if (mist.length >= MIST_MAX) return;
            mist.push({
                /* born anywhere on the water, weighted toward the near field
                   where a real surface releases most of its moisture */
                x: Math.random() * w,
                y: horizon + Math.random() * (h - horizon) * 0.85,
                r: 1.1 + Math.random() * 1.9,
                /* near specks lift faster; the far ones crawl */
                rise: 0.09 + Math.random() * 0.28,
                drift: (Math.random() - 0.5) * 0.22,
                wobble: Math.random() * Math.PI * 2,
                ttl: 3600 + Math.random() * 3200,
                born: now,
            });
        }
    }

    function drawMist(now) {
        for (let i = mist.length - 1; i >= 0; i--) {
            const p = mist[i];
            const age = now - p.born;
            if (age > p.ttl || p.y - p.r < 0) {
                mist.splice(i, 1);
                continue;
            }
            const p01 = age / p.ttl;
            p.y -= p.rise;
            p.x += p.drift + Math.sin(p.wobble + age * 0.0007) * 0.28;

            /* in quickly, out slowly: a speck that pops on appear is noise,
               one that never leaves the top is a starfield */
            const alpha = p01 < 0.16
                ? p01 / 0.16
                : 1 - Math.max(0, (p01 - 0.16) / 0.84);

            ctx.beginPath();
            ctx.arc(p.x, p.y, p.r * (1 + p01 * 0.35), 0, Math.PI * 2);
            ctx.fillStyle = `rgba(${rgb}, ${alpha * 0.42})`;
            ctx.fill();
        }
    }

    function frame(t) {
        const time = t * 0.00038;
        ctx.clearRect(0, 0, w, h);
        if (horizon > 0) ctx.drawImage(skyCanvas(), 0, 0);

        drawWater(time);
        /* the haze rides above the water but below the rings, so a ripple is
           never hidden by a puff passing over it. Reduced motion never gets
           here — it returns before the first frame. */
        spawnMist(t);
        drawMist(t);
        idleDrops();
        drawRipples(t);
        drawCursor();
        requestAnimationFrame(frame);
    }

    let lastDrop = 0;
    /* the pointer itself, so something sits exactly under the cursor when it rests */
    const cursor = { x: 0, y: 0, on: false, movedAt: 0 };

    function onMove(e) {
        const rect = root.getBoundingClientRect();
        /* html has `zoom: .9`, so the canvas coordinate space (layout px) is larger
           than the visual rect — without this scale the ripples land off the cursor */
        if (!rect.width || !rect.height) return;
        const x = (e.clientX - rect.left) * (w / rect.width);
        const y = (e.clientY - rect.top) * (h / rect.height);
        if (x < 0 || y < 0 || x > w || y > h || y < horizon) {
            cursor.on = false;
            return;
        }
        cursor.x = x;
        cursor.y = y;
        cursor.on = true;
        cursor.movedAt = performance.now();

        const now = performance.now();
        if (now - lastDrop < 200) return;
        lastDrop = now;
        /* a ripple is born exactly under the pointer and dies quickly, so the trail
           follows the cursor instead of piling up into a smear */
        ripples.push({ x, y, t0: now });
        if (ripples.length > 4) ripples.shift();
    }

    window.addEventListener('pointermove', onMove, { passive: true });
    window.addEventListener('pointerleave', () => { cursor.on = false; }, { passive: true });
    window.addEventListener('resize', resize);

    readTheme();
    new MutationObserver(readTheme).observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['data-theme'],
    });

    resize();
    requestAnimationFrame(frame);

    /* the cards rise off the water once, then stay put */
    gsap.fromTo(root.parentNode.querySelectorAll('.login-brand, .login-card'),
        { y: 18, autoAlpha: 0 },
        {
            y: 0,
            autoAlpha: 1,
            duration: 0.55,
            ease: 'power3.out',
            stagger: 0.08,
            clearProps: 'transform,opacity,visibility',
        });
}
