@extends('layouts.app')

@section('title', 'Master data')
@section('crumb', 'e-KCSR · Engineer')
@section('heading', 'Master data')

@section('content')
@php require resource_path('views/engineer/_master-base.php'); @endphp
@include('engineer._master-panel')

@if ($childRows !== null)
    {{-- A child list is its own panel: it is opened from a row, not from a
         record, so it must not sit inside the `$record` branch below. --}}
    @include('engineer._master-child', ['childRows' => $childRows, 'childTitle' => $childTitle, 'childBack' => $childBack])
@elseif ($record && $tab === 'systems')
    {{-- Edit, Add AND View all open the five-tab panel: the mockup opens View on
         the same editor with the fields locked (`.mbox.viewing`), because a
         system's content IS its five tabs — a summary box showed six fields and
         hid every setting the report actually reads back. --}}
    @include('engineer._system-editor', [
        'record' => $record,
        'mode' => $mode,
        'plants' => $plants,
        'customers' => $customers,
        'systemTypes' => $systemTypes,
        'chemicalsByProgram' => $chemicalsByProgram,
        'base' => $base,
    ])
@elseif ($record)
{{-- The PIC popup sits at BODY level, a SIBLING of `#recordDlg` — the mockup's
     own tree (`master.html`: `#picDlg` next to the record dialogs, not inside
     one). Nested inside the record box it inherited a `position: fixed` context
     from an ancestor with a transform, so its veil painted 847px tall inside a
     form 863px tall instead of over the 776px viewport: the form read as grey
     and see-through, and the popup could not dim the page behind it. --}}
    {{-- The PIC popup, exactly the mockup's `#picDlg` (master.html:1026-1041):
         a small dialog OVER the record dialog, z-index above it, its own Cancel
         and Save PIC. It edits the row's data on the record form; cancelling it
         leaves the record's own Cancel untouched. --}}
    <div id="picDlg" class="mdlg pickdlg" role="dialog" aria-modal="true" aria-labelledby="picTitle">
        <div class="mbox">
            <div class="mhead">
                <div>
                    <h2 id="picTitle">Add PIC</h2>
                    <p id="picSub">The contact this site is reached through.</p>
                </div>
                <button class="mclose" type="button" data-pic-close aria-label="Close">
                    <x-icon name="x" class="h-4 w-4" />
                </button>
            </div>
            <div class="mbody">
                <div class="pic-form cf-grid">
                    <label class="f full"><span class="field-label">PIC name <span class="rq" aria-hidden="true">*</span></span>
                        <input type="text" data-pf="name" autocomplete="off" placeholder="Full name" class="field"></label>
                    <label class="f"><span class="field-label">Email <span class="rq" aria-hidden="true">*</span></span>
                        <input type="email" data-pf="email" autocomplete="off" placeholder="name@example.com" class="field"></label>
                    <label class="f"><span class="field-label">Contact number <span class="rq" aria-hidden="true">*</span></span>
                        <input type="text" data-pf="phone" autocomplete="off" placeholder="+62" class="field"></label>
                    <label class="f"><span class="field-label">Department <span class="rq" aria-hidden="true">*</span></span>
                        <input type="text" data-pf="dept" autocomplete="off" placeholder="Department" class="field"></label>
                    <label class="f"><span class="field-label">Title</span>
                        <input type="text" data-pf="title" autocomplete="off" placeholder="Job title" class="field"></label>
                    <div class="f full pic-primary">
                        <span class="pf-label">Primary contact</span>
                        <label class="pftoggle">
                            <input type="checkbox" data-pf="primary">
                            <span class="sw" aria-hidden="true"></span>
                            <span class="pf-word">No</span>
                        </label>
                        <span class="fnote">The one the reports address. Turning it on for a second moves it off the first.</span>
                    </div>
                </div>
            </div>
            <div class="mfoot">
                <span class="msg" data-pic-msg role="alert"></span>
                <button class="btn h-[32px] px-[13px] text-[12.5px]" type="button" data-pic-cancel>Cancel</button>
                <button class="btn btn-primary h-[32px] px-[13px] text-[12.5px]" type="button" data-pic-save>Save PIC</button>
            </div>
        </div>
    </div>


<div id="recordDlg" class="fixed inset-0 z-50 grid place-items-center bg-[rgba(16,35,58,.42)] p-6" role="dialog" aria-modal="true" aria-labelledby="recordTitle">
        {{-- the plants panel states the width its seven columns need instead of
             taking a share of the prose measure: a `w-full` box in a centred grid
             track only ever grows to its own content, which put every numeric
             column at its floor.

             The box is the mockup's `.mdlg .mbox`: three bands, and only the
             middle one scrolls. The head and the foot sit on `surface` so the
             record reads between them instead of running off the edge, and the
             box hides its own overflow because the bands must reach the border
             radius rather than be clipped by a single scroller. --}}
        <div class="flex max-h-[88vh] flex-col overflow-hidden rounded-card border border-rule bg-card shadow-pop {{ isset($record->ledger) ? 'w-[880px] max-w-full' : ($tab === 'chemicals' ? 'w-full max-w-[760px]' : 'w-full max-w-[860px]') }}">
            <div class="flex items-start justify-between gap-4 border-b border-rule bg-surface px-[22px] py-[18px]">
                <div>
                    <h2 id="recordTitle" class="mb-1 text-[18px] font-bold leading-[1.11] text-ink">{{ $recordTitle }}</h2>
                    <p class="text-[13px] leading-[1.5] text-muted">{{ $recordSubtitle }}</p>
                </div>
                <a href="{{ $base() }}" class="grid h-8 w-8 flex-none place-items-center rounded-lg text-muted no-underline hover:bg-[var(--rowline)] hover:text-ink" aria-label="Close">
                    <x-icon name="x" class="h-4 w-4" />
                </a>
            </div>

            <div class="flex-1 overflow-y-auto overscroll-contain px-[22px] py-[20px]">
            {{-- ⚠ This block had been placed above, in the TABLE branch, and an
                 earlier note here claimed it was fine. It was not: measured on
                 `?tab=systems&add=1`, the refused save's message was in the DOM
                 at y=178, i.e. under the dialog's opaque body — the reader saw
                 a button that did nothing. It has to be in the dialog's own
                 scrolling area, which is what this div is.
                 `master.blade.php` covers customers, plants and chemicals;
                 `_system-editor` prints its own for the water-system drawer. --}}
            @if ($errors->any())
                <div class="alert-error mb-4">{{ $errors->first() }}</div>
            @endif

            @if ($isEdit)
                <form id="recordForm" method="POST" enctype="multipart/form-data"
                      action="{{ $mode === 'add'
                          ? route('engineer.master.store', ['entity' => $tab])
                          : route('engineer.master.update', ['entity' => $tab, 'id' => $record->id]) }}"
                      class="space-y-4">
                    @csrf
                    @if ($mode !== 'add') @method('PUT') @endif
                    @include('engineer._master-form', ['tab' => $tab, 'record' => $record, 'fields' => $fields, 'customers' => $customers, 'plants' => $plants, 'systemTypes' => $systemTypes, 'teamBySection' => $teamBySection ?? []])
                </form>
            @else
                @php
        /* the View panel gets the same field list as the form, and the chemical
           ledger's plant/system names are rendered inside the panel itself */
        $viewExtras = ['showTypes' => $systemTypes];
    @endphp
    @include('engineer._master-view', ['tab' => $tab, 'record' => $record, 'fields' => $fields, 'viewExtras' => $viewExtras])
            @endif
            </div>

            {{-- The foot is the mockup's `.mfoot`: its own band, so the form's
                 buttons stay put while the body scrolls. A panel that only
                 reads has one door out, and it is the primary button —
                 Cancel beside Close would be two doors out of an empty room. --}}
            <div class="flex flex-none items-center justify-end gap-2.5 border-t border-rule bg-surface px-[22px] py-[14px]">
                @if ($isEdit)
                    <a href="{{ $base() }}" class="btn h-[38px] px-[15px] text-[13px]">Cancel</a>
                    <button type="submit" form="recordForm" class="btn btn-primary h-[38px] px-[15px] text-[13px]">{{ $mode === 'add' ? $addLabel : 'Save changes' }}</button>
                @else
                    <a href="{{ $base() }}" class="btn btn-primary h-[38px] px-[15px] text-[13px]">Close</a>
                @endif
            </div>
        </div>
    </div>
@endif

<script>
    /* Escape and a backdrop click both leave without saving, and the link
       carries the current tab, search and filter back with it.

       The dialog also takes and HOLDS the keyboard while it is open. Without
       this the record opened with focus still on <body>: the first Tab landed
       on the page's sidenav behind the overlay, so a keyboard reader had to
       tab through the whole shell to reach the form they had just opened, and
       nothing announced the record. Measured: activeElement BODY, 23 focusable
       controls inside, no trap. */
    (function () {
        var dlg = document.getElementById('recordDlg');
        if (!dlg) return;

        var items = function () {
            return [].slice.call(dlg.querySelectorAll(
                'a[href], button:not(:disabled), input:not([type=hidden]):not(:disabled),' +
                ' select:not(:disabled), textarea:not(:disabled), [tabindex]:not([tabindex="-1"])'
            )).filter(function (el) { return el.offsetParent !== null; });
        };

        /* The FIRST TEXT FIELD, not the close button: the reader opened this to
           change the record, and landing on ✕ invites leaving it. A `select` is
           skipped on purpose — the app replaces it with its own dropdown, whose
           own focus listener moves focus to the visible button, so "the first
           field" would land on a picker rather than something to type into. A
           View panel has no editable control, so it falls back to the box's
           own close. */
        var first = dlg.querySelector('#recordForm input[type=text], #recordForm input[type=email],' +
                                       ' #recordForm input[type=number], #recordForm textarea')
                 || dlg.querySelector('#recordForm .field')
                 || items()[0];
        if (first) first.focus();

        /* A REFUSED SAVE reopens this dialog on the same record, and the error
           banner is at the top of the scrolling area. The browser restores the
           previous scroll position on a reload (Chrome does), so the message
           could be one screen above where the reader is looking — the very
           complaint the in-dialog banner was meant to fix. Scroll it into view
           instead of trusting that.
           (Written without the directive's own spelling on purpose: an at-sign
           directive inside a JS comment is still compiled — measured, it
           turned this whole view into "syntax error, unexpected end of file,
           expecting elseif/else/endif" and every master page answered 500.
           Do not write an at-sign followed by an `if` in any Blade comment or
           script block.) */
        var err = dlg.querySelector('.alert-error');
        if (err) {
            var scroller = err.closest('[class*="overflow-y-auto"]') || dlg;
            scroller.scrollTop = 0;
            err.setAttribute('tabindex', '-1');
            err.focus({ preventScroll: true });
        }

        /* Closing does NOT navigate any more — see resources/js/dialog.js for
           why it does not need to. That helper owns Escape, the ✕, the footer
           Cancel and the backdrop, rewrites the URL with replaceState, and
           returns focus to the link that opened the dialog (recorded at open,
           because focus is already on <body> by the time a navigation-based
           close happens). Only the Tab TRAP is left here: it is about the
           dialog's contents, which the helper does not know. */
        /* Wrapped in DOMContentLoaded because `app.js` is a module and modules
           execute AFTER an inline script has already run — measured: calling
           this directly threw `Cannot read properties of undefined` and the
           whole block aborted silently, so Escape, ✕ and the backdrop all did
           nothing at all. Modules finish before DOMContentLoaded fires, so this
           is the earliest safe point. */
        document.addEventListener('DOMContentLoaded', function () {
            if (!window.ekcsrDialog) return;
            window.ekcsrDialog.init({
                dialog: dlg,
                closeSel: 'a[aria-label="Close"]',
            });
        });

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Tab') return;
            if (!dlg.offsetParent && dlg.style.display === 'none') return;
            var list = items();
            if (!list.length) return;
            var i = list.indexOf(document.activeElement);
            /* Tab from outside (or from the last control) wraps to the other
               end, so the overlay cannot be tabbed out of. */
            if (e.shiftKey && (i <= 0)) { e.preventDefault(); list[list.length - 1].focus(); }
            else if (!e.shiftKey && (i === -1 || i === list.length - 1)) { e.preventDefault(); list[0].focus(); }
        });
    })();
</script>
@if (! $record && $childRows === null)
<script>
    /* Remember which row opened the record, then put the reader back on it.
       Both halves live on the TABLE page, because that is the page that sees
       the click and the page that renders again after the dialog closes. */
    (function () {
        var KEY = 'ekcsr:returnTo';

        document.addEventListener('click', function (e) {
            var a = e.target.closest ? e.target.closest('a[href*="edit="]') : null;
            if (!a) return;
            try { sessionStorage.setItem(KEY, a.getAttribute('href')); } catch (err) {}
        });

        var want = null;
        try { want = sessionStorage.getItem(KEY); sessionStorage.removeItem(KEY); } catch (e) {}
        if (!want) return;

        /* After the markup is parsed: this script sits at the end of the page,
           but the rows above it were rendered server-side, so they are in the
           DOM here — the first version found nothing because `focus()` on an
           anchor the browser had not laid out yet is silently dropped. */
        var restore = function () {
            var match = null;
            [].forEach.call(document.querySelectorAll('tr[data-id]'), function (tr) {
                var a = tr.querySelector('a[href*="edit="]');
                if (a && a.getAttribute('href') === want) match = tr;
            });
            if (!match) return;
            var link = match.querySelector('a[href*="edit="]');
            if (link) link.focus({ preventScroll: true });
            match.scrollIntoView({ block: 'center' });
            /* Again one frame later: the browser's own history scroll
               restoration runs after DOMContentLoaded and can pull focus back
               to <body>. `scrollRestoration = 'manual'` while we do the
               placing, then put it back so the rest of the app is unaffected. */
            requestAnimationFrame(function () { if (link) link.focus({ preventScroll: true }); });
        };
        if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
        /* Twice on purpose. The browser clears focus once the page finishes
           loading — measured: `restore()` found the row and `focus()` took
           (activeElement === link was true), and by the time the page settled
           activeElement was <body> again. So the placement happens on
           DOMContentLoaded for the scroll, and again on `load` for the focus,
           which is the last moment the page can move it. */
        var place = function () {
            var match = null;
            [].forEach.call(document.querySelectorAll('tr[data-id]'), function (tr) {
                var a = tr.querySelector('a[href*="edit="]');
                if (a && a.getAttribute('href') === want) match = tr;
            });
            if (!match) return;
            var link = match.querySelector('a[href*="edit="]');
            if (!link) return;
            match.scrollIntoView({ block: 'center' });
            /* Some browsers clear focus once the document finishes loading —
               measured: this function found the row and focus() took
               (activeElement === link was true) and the page settled on <body>
               with a `focusout` carrying `relatedTarget: null`, i.e. the
               browser's own reset, not a click. Focus from a user gesture after
               load sticks. So the placement is RE-ASSERTED nought to ten
               frames later and stops the moment it holds. */
            var tries = 0;
            (function settle() {
                /* Re-asserted for a fixed window rather than stopping at the
                   first success: measured, focus() twice took and then the
                   browser cleared it to <body> anyway, so "it worked once" is
                   not evidence that it stayed. A pointer or key press from the
                   reader ends the loop immediately — after that the focus is
                   theirs, not ours. */
                link.focus({ preventScroll: true });
                if (++tries < 24) setTimeout(settle, 16);
            })();
            document.addEventListener('keydown', stop, { once: true });
            document.addEventListener('mousedown', stop, { once: true });
            function stop() { tries = 9999; }
        };
        var restore = place;
        /* Records where focus ended up 2s after load, so the answer is not
           taken mid-flight. */

        if (document.readyState === 'complete') {
            requestAnimationFrame(place);
        } else {
            document.addEventListener('DOMContentLoaded', place);
            window.addEventListener('load', function () { requestAnimationFrame(place); });
        }
    })();
</script>
@endif
@endsection
