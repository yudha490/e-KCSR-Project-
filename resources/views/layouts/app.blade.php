<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'e-KCSR') · e-KCSR</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    {{-- The font, in the head and as early as possible.

         It used to be an `@import` at the top of app.css, which meant the
         browser could not even discover it until that whole file had been
         fetched and parsed — then it had to visit two more origins before the
         font itself could start. Text therefore painted with the fallback and
         swapped when Inter arrived, on every navigation. That swap is one of
         the blinks in "berkedip".

         `preconnect` opens the TLS connection while the HTML is still
         streaming, so the CSS request and the font request do not each wait
         for their own handshake on top of the previous one. `display=swap`
         keeps the no-invisible-text promise: content is readable in the
         fallback immediately. --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
    {{-- The rail's mark, fetched in parallel with the HTML instead of after
         the body is parsed. Without this the browser did not request it until
         the <img> was reached, and it answered with 200 + no cache headers,
         so EVERY navigation re-downloaded it from the network (measured:
         transferSize 4051, not 0). For those ~23ms the browser painted the
         image's `alt` text — the "icon turns into the word Kurita" blink.
         `fetchpriority` keeps it ahead of decorative work; the immutable
         filename convention is not available here, so the header on the
         route does the caching (see public/.htaccess note in app.css). --}}
    <link rel="preload" as="image" href="{{ asset('images/kurita-mark.png') }}" fetchpriority="high">
    <script>
        /* theme before first paint — same keys as the mockup */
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
    {{-- No `@view-transition` here. It was tried, and it does not earn its
         keep on this app — see the note in app.css. The blink it was meant to
         hide is gone because the entrance animation is gone (app.js); what it
         added was two snapshots of different sizes fighting each other. --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- The real scrollbar width, measured BEFORE the first paint.
         `--sb` in app.css is a 10px guess; the platform here draws 11. Two
         rules read it — the topbar's `right: max(--gap, --sb)` and `.body`'s
         `padding-right: max(0, --gap - --sb)` — so while it held the guess,
         the page was laid out one pixel short and then corrected when app.js
         finally measured. Measured: forcing `--sb` from 10px to 11px moved
         `.mtools` from right 1291 to 1292, and that late correction is the
         "list and buttons jump right for an instant" on every load.
         `app.js` cannot be early enough to avoid it — it is a deferred module,
         so it runs after the document is parsed and the browser has already
         had a chance to paint. This inline script runs in `<head>`, before
         body exists to paint, so the first frame is already right.
         It reads a throwaway element rather than `.body`, which does not
         exist yet: a box with `overflow:scroll` is exactly one scrollbar
         wider than its client area, whatever the platform's scrollbar is.
         `app.js` still measures `.body` on resize and corrects this pass if
         the two ever disagree. --}}
    <script>
        (function () {
            var probe = document.createElement('div');
            probe.style.cssText = 'position:absolute;top:-9999px;width:100px;height:100px;overflow:scroll';
            document.documentElement.appendChild(probe);
            var gutter = probe.offsetWidth - probe.clientWidth;
            probe.remove();
            if (gutter > 0) {
                document.documentElement.style.setProperty('--sb', gutter + 'px');
            }
        })();
    </script>
</head>
<body class="shell">
{{-- no splash here: this element only carries the loading fill for forms
     such as logout. Arriving at an in-app page must never replay the logo. --}}
<x-splash />
@php
    $user = auth()->user();
    $nav = \App\Support\Roles::navFor($user);
    $initials = strtoupper(mb_substr($user->name ?? 'U', 0, 2));
@endphp

<div class="app">
    {{-- floating rail --}}
    <aside class="sidenav">
        <div class="brand">
            {{-- `alt=""`, not `alt="Kurita Indonesia"`: the wordmark beside it
                 already says "e-KCSR / PT Kurita Indonesia", so this image
                 repeats its neighbour and is decorative. It also had a
                 practical cost — any `alt` is what the browser paints while
                 the file is still loading, and this file is re-fetched on
                 every navigation, so the rail flashed the word "Kurita
                 Indonesia" where the mark belongs. An empty alt paints
                 nothing. --}}
            <img class="logo" src="{{ asset('images/kurita-mark.png') }}" alt="" width="191" height="158">
            <div class="txt"><b>e-KCSR</b><span>PT Kurita Indonesia</span></div>
        </div>

        <div class="list">
            @foreach ($nav as $group)
                <div class="grp">{{ $group['label'] }}</div>

                @foreach ($group['items'] as $item)
                    @php
                        $href = \App\Support\Roles::url($item);
                        $isActive = \App\Support\Roles::isActive($item);
                        $hasSub = ! empty($item['sub']);
                    @endphp

                    @if ($hasSub)
                        <div class="group {{ $isActive ? 'open' : '' }}">
                            <a href="{{ $href }}" title="{{ $item['label'] }}"
                               class="item {{ $isActive ? 'on' : '' }} {{ !empty($item['soon']) ? 'opacity-70' : '' }}"
                               aria-expanded="{{ $isActive ? 'true' : 'false' }}">
                                <x-icon :name="$item['icon']" />
                                <span class="label">{{ $item['label'] }}</span>
                                @if (!empty($item['soon']))
                                    <span class="badge">Soon</span>
                                @endif
                                <x-icon name="chevron" class="chev" />
                            </a>
                            <div class="sub"><div>
                                @foreach ($item['sub'] as $sub)
                                    @php
                                        $subUrl = \App\Support\Roles::url($sub);
                                        $subPath = trim(parse_url($subUrl, PHP_URL_PATH) ?? '', '/');
                                        $subHash = parse_url($subUrl, PHP_URL_FRAGMENT) ?? '';
                                        parse_str(parse_url($subUrl, PHP_URL_QUERY) ?? '', $subQuery);
                                        /* a sub link can point at the same path as its
                                           siblings and differ only by query (?tab=plants),
                                           so the query is part of what makes it active —
                                           without this all four master-data links lit up */
                                        $subOn = $subPath === request()->path()
                                            && $subHash === ''
                                            && collect($subQuery)->every(fn ($v, $k) => request()->query($k) === $v);
                                    @endphp
                                    <a href="{{ $subUrl }}" class="{{ $subOn ? 'on' : '' }}">{{ $sub['label'] }}</a>
                                @endforeach
                            </div></div>
                        </div>
                    @else
                        <a href="{{ $href }}" title="{{ $item['label'] }}"
                           class="item {{ $isActive ? 'on' : '' }} {{ !empty($item['soon']) ? 'opacity-70' : '' }}">
                            <x-icon :name="$item['icon']" />
                            <span class="label">{{ $item['label'] }}</span>
                            @if (!empty($item['soon']))
                                <span class="badge">Soon</span>
                            @endif
                        </a>
                    @endif
                @endforeach
            @endforeach
        </div>

        <form method="POST" action="{{ route('logout') }}" data-loading-hold>
            @csrf
            <button type="submit" class="item" title="Sign out">
                <x-icon name="logout" />
                <span class="label">Sign out</span>
            </button>
        </form>
    </aside>

    {{-- main column --}}
    <div class="main">
        <header class="top">
            <div>
                <h1>@yield('heading', 'e-KCSR')</h1>
                <div class="crumb">@yield('crumb', 'e-KCSR')</div>
            </div>

            <button class="icobtn langbtn" type="button" disabled aria-label="Switch language" title="Language switch — coming later">ID</button>

            <button class="icobtn tbtn" type="button" aria-label="Toggle dark mode" title="Toggle dark mode" onclick="
                var d = document.documentElement;
                var k = d.dataset.theme === 'dark' ? null : 'dark';
                if (k) { d.setAttribute('data-theme', k); } else { d.removeAttribute('data-theme'); }
                try { localStorage.setItem('ekcsr-theme', k || 'light'); } catch (e) {}">
                <svg class="moon" viewBox="0 0 24 24"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"></path></svg>
                <svg class="sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"></path></svg>
            </button>

            <button class="icobtn" type="button" data-notif disabled aria-label="Notifications" title="Notifications — coming later">
                <svg viewBox="0 0 24 24"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8"></path><path d="M13.7 21a2 2 0 0 1-3.4 0"></path></svg>
            </button>

            <div class="me">
                <div class="av">{{ $initials }}</div>
                <div><b>{{ $user->name ?? '' }}</b><span>{{ $user->roleLabel() ?? '' }}</span></div>
            </div>
        </header>

        <div class="body">
            <div class="page">
                @if (session('status'))
                    <div data-anim="page" class="alert-ok mb-4">{{ session('status') }}</div>
                @endif
                {{-- A validation failure is shown INSIDE the panel that asked
                     for it, not here. This banner sits in `.page`, and a dialog
                     is a `position:fixed` surface simply painted over it:
                     measured on `?tab=systems&add=1`, "Please complete required
                     field: Circulation rate." was in the DOM at y=178, behind
                     the dialog's own body, so a refused save read as a button
                     that did nothing. `master.blade.php` renders it inside
                     `#recordDlg`, `_system-editor` inside the drawer — the
                     master routes are excluded here for that reason. The user
                     forms are pages with no dialog, so their message stays. --}}
                @if ($errors->any() && ! request()->routeIs('admin.users.*', 'engineer.master*'))
                    <div data-anim="page" class="alert-error mb-4">{{ $errors->first() }}</div>
                @endif

                @yield('content')
            </div>
        </div>
    </div>
</div>

<script>
    /* A group row is both a destination and a door: on its own page it opens the
       sub-menu instead of reloading, anywhere else the browser follows the link.
       Opening a group also opens the rail, or the sub-menu lays out inside 76px
       and gets clipped (the bug the mockup's _shell.js documents). */
    (function () {
        var here = location.pathname + location.search;

        document.querySelectorAll('.sidenav .group > .item').forEach(function (a) {
            a.addEventListener('click', function (e) {
                var href = (a.getAttribute('href') || '').split('#')[0];
                if (href !== here) return;               /* let the browser navigate */

                e.preventDefault();
                var group = a.parentNode;
                var opening = !group.classList.contains('open');
                group.classList.toggle('open', opening);
                document.body.classList.toggle('open-nav', opening);
                a.setAttribute('aria-expanded', opening ? 'true' : 'false');
            });
        });
    })();
</script>
</body>
</html>
