<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · e-KCSR</title>
    <script>
        (function () {
            var want = new URLSearchParams(location.search).get('theme');
            if (!want) { try { want = localStorage.getItem('ekcsr-theme'); } catch (e) {} }
            if (want === 'dark' || (want === 'auto' && matchMedia('(prefers-color-scheme:dark)').matches))
                document.documentElement.setAttribute('data-theme', 'dark');
        })();
    </script>
    {{-- the page background before the stylesheet lands: without it the
         browser paints white first, which is a visible flash on dark --}}
    <style>html{background:#FFFFFF}html[data-theme="dark"]{background:#0B0D10}</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
{{-- arriving here: a plain splash, no water (water means loading) --}}
<x-splash mode="landing" />
<div class="login-wrap">
    {{-- still water, disturbed by the pointer --}}
    <div class="login-bg" id="loginBg" aria-hidden="true">
        <canvas></canvas>
    </div>

    <button type="button" class="login-theme" id="loginTheme" aria-label="Switch colour theme">
        <svg class="i-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A8.5 8.5 0 1 1 11.2 3a6.6 6.6 0 0 0 9.8 9.8Z"/></svg>
        <svg class="i-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.2 5.2l1.4 1.4M17.4 17.4l1.4 1.4M18.8 5.2l-1.4 1.4M6.6 17.4l-1.4 1.4"/></svg>
    </button>

    <div class="login-grid">

        {{-- card 1: brand --}}
        <div data-anim="page" class="login-brand">
            {{-- content stays anchored to the top edge; the card itself no longer
                 stretches to the sign-in card's height (see .login-grid align-items) --}}
            <div>
                <div class="flex items-center gap-3">
                    <img src="{{ asset('images/kurita-mark.png') }}" alt="Kurita Indonesia" class="h-11 w-11 object-contain">
                    <div class="leading-tight">
                        <div class="text-[15px] font-semibold tracking-[-.01em] text-ink">e-KCSR</div>
                        <div class="text-[11px] font-medium text-muted">PT Kurita Indonesia</div>
                    </div>
                </div>

                <h1 class="mt-7 text-[27px] font-semibold leading-[1.2] tracking-[-.02em] text-ink">
                    e &ndash; Kurita Consulting<br>Service Report
                </h1>

                <p class="mt-4 max-w-[34ch] text-[13px] leading-relaxed text-muted">
                    One service report per visit: water analysis, chemical dosing, monitoring
                    and the KPIs your customer agreed to.
                </p>

                {{-- framed like the SSO block on the sign-in card, so both panels
                     share one rhythm: lead text, a bordered block, then a rule --}}
                <ul class="mt-6 space-y-3 rounded-xl border border-rule bg-surface p-4 text-[12.5px] text-muted">
                    @foreach (['Engineer drafts, manager approval', 'Every reading kept per water system', 'Printed report built from the same draft'] as $line)
                        <li class="flex items-start gap-2.5">
                            <span class="mt-[6px] h-[5px] w-[5px] flex-none rounded-full bg-brand"></span>
                            <span>{{ $line }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="mt-8 flex items-center gap-2 border-t border-rule pt-4 text-[12px] text-faint">
                <x-icon name="shield" class="h-4 w-4" />
                <span>Enterprise access for PT Kurita Indonesia</span>
            </div>
        </div>

        {{-- card 2: sign-in --}}
        <div data-anim="card" class="login-card">
            <h2 class="text-[19px] font-semibold leading-snug tracking-[-.01em] text-ink">
                Sign in to continue
            </h2>

            {{-- SSO block: the live shape, disabled until Entra is configured --}}
            <div class="mt-5 rounded-xl border border-rule bg-surface p-4">
                <div class="flex items-start gap-3">
                    <div class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-brand-tint text-brand-deep">
                        <x-icon name="shield" class="h-[18px] w-[18px]" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[13px] font-semibold text-ink">Microsoft Entra ID</div>
                        <p class="mt-0.5 text-[12px] leading-relaxed text-muted">
                            Enterprise SSO is the standard sign-in method. Administrator access
                            requires MFA through Microsoft Entra ID.
                        </p>
                    </div>
                    <span class="badge shrink-0 bg-card text-faint ring-1 ring-rule">Not active</span>
                </div>

                <p class="mt-3 text-[12px] font-medium text-warn">
                    Enterprise SSO has not been configured for this environment.
                </p>

                <div class="mt-3">
                    <label for="ssoEmail" class="field-label">Email</label>
                    <input id="ssoEmail" type="email" class="field cursor-not-allowed text-faint" placeholder="name@kurita-water.com" disabled>
                </div>
                <button type="button" class="btn mt-3 w-full cursor-not-allowed opacity-60" disabled>
                    <x-icon name="shield" class="h-4 w-4" />
                    Send login link
                </button>
            </div>

            {{-- emergency access --}}
            <div class="mt-6 border-t border-rule pt-5">
                <div class="text-[10.5px] font-bold tracking-[.08em] text-faint">EMERGENCY ACCESS</div>
                <button type="button" id="bgToggle" class="btn mt-2.5 w-full justify-between" aria-expanded="false" aria-controls="bgPanel">
                    <span class="flex items-center gap-2">
                        <x-icon name="lock" class="h-[16px] w-[16px]" />
                        Use a break-glass account
                    </span>
                    <x-icon name="chevron" class="h-[16px] w-[16px] chev" id="bgChevron" />
                </button>

                {{-- the panel unrolls instead of appearing: grid rows animate from
                     0fr to 1fr so the height is measured by the browser, and the
                     form fades up a beat behind the opening edge --}}
                <div class="bg-panel" id="bgPanel" inert>
                    <div class="bg-panel-inner">
                        <form method="POST" action="{{ route('login.attempt') }}" id="bgForm" class="pt-4 space-y-4" data-loading-hold>
                            @csrf
                            <p class="text-[12.5px] leading-relaxed text-muted">
                                Manual sign-in is limited to designated emergency accounts.
                            </p>

                            @if ($errors->any())
                                <div class="alert-error">{{ $errors->first() }}</div>
                            @endif

                            <div>
                                <label for="email" class="field-label">Email or username</label>
                                <input id="email" name="email" type="text" value="{{ old('email') }}" required autocomplete="username" class="field">
                            </div>
                            <div>
                                <label for="password" class="field-label">Password</label>
                                <input id="password" name="password" type="password" required autocomplete="current-password" class="field">
                            </div>
                            <button type="submit" class="btn btn-primary w-full">Emergency sign in</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        var btn = document.getElementById('bgToggle');
        var panel = document.getElementById('bgPanel');
        var form = document.getElementById('bgForm');
        var chev = document.getElementById('bgChevron');
        function setOpen(open, focus) {
            panel.classList.toggle('is-open', open);
            btn.setAttribute('aria-expanded', String(open));
            chev.classList.toggle('rotate-90', open);
            /* closed panels must not take tab stops or be read out */
            panel.inert = !open;
            if (open && focus) document.getElementById('email').focus();
        }
        btn.addEventListener('click', function () {
            setOpen(!panel.classList.contains('is-open'), true);
        });
        @if ($errors->any())
            setOpen(true, false);
        @endif
    })();

    /* theme switch: same storage key as the app shell, so the choice carries over */
    (function () {
        var t = document.getElementById('loginTheme');
        if (!t) return;
        t.addEventListener('click', function () {
            var next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
            document.documentElement.dataset.theme = next;
            try { localStorage.setItem('ekcsr-theme', next); } catch (e) {}
        });
    })();
</script>
</body>
</html>
