@php
    /*
        The mockup's two child-list panels, opened from a row's own button:

          · Customers → "Plants" opens `openCustomerPlantsDlg` (master.html:2751),
            a `plantlist` of this customer's sites, each with its address and a
            count of its systems.
          · Plants → "Systems" opens `openSystemsDlg` (master.html:2653), a
            `syslist` of what is configured at that site.

        Both are READ-ONLY and both are one click from the table, not a tab
        change: the reader is asking about this row, and leaving the table to
        answer would lose their place. Neither invents a figure — a plant with
        no system prints the zero the record holds, and the panel's own note says
        where to add one.
    */
@endphp

<div id="childDlg" class="mdlg on" role="dialog" aria-modal="true" aria-labelledby="childTitle">
    <div class="mbox">
        <div class="mhead">
            <div>
                <h2 id="childTitle">{{ $childTitle[0] }}</h2>
                {{-- `p`, not `div.sub`: `.sub` is the SIDENAV's accordion class
                     (app.css:275 — a 16px ink grid that opens on hover), and
                     reusing it here handed the panel's subtitle the heading's
                     own size and colour: measured 16px `--ink` against the
                     mockup's 13px `--muted`. The dialog's own rule for this
                     line is `.mdlg .mhead p` (master.html:226). --}}
                <p>{{ $childTitle[1] }}</p>
            </div>
            <a href="{{ $childBack }}" class="grid h-8 w-8 flex-none place-items-center rounded-lg text-muted no-underline hover:bg-[var(--rowline)] hover:text-ink" aria-label="Close">
                <x-icon name="x" class="h-4 w-4" />
            </a>
        </div>

        <div class="mbody">
            @if (($childView ?? null) === 'plant')
                {{-- One plant, read-only — the mockup's `openPlantViewDlg`
                     (master.html:2699): the record's own groups, with the
                     contacts underneath. Nothing invites a keystroke here. --}}
                @php
                    $vrow = function (string $label, $value, bool $wide = false) {
                        return [$label, filled($value) ? $value : null, $wide];
                    };
                @endphp
                @foreach ([
                    ['Site', [$vrow('Customer', $plantRecord['customer']), $vrow('Plant name', $childTitle[0])]],
                    ['Location', [
                        $vrow('Street address', $plantRecord['address'], true),
                        $vrow('City, province', $plantRecord['where']),
                        $vrow('Plant phone number', $plantRecord['phone']),
                        $vrow('Plant email', $plantRecord['email']),
                    ]],
                ] as [$groupTitle, $rows])
                    <div class="{{ $loop->first ? '' : 'mt-5 border-t border-rule pt-[18px]' }}">
                        <h3 class="mb-3 text-[11px] font-bold uppercase tracking-[.11em] text-ink">{{ $groupTitle }}</h3>
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-3.5">
                            @foreach ($rows as [$label, $value, $wide])
                                <div class="{{ $wide ? 'col-span-2' : '' }}">
                                    <dt class="text-[11.5px] font-semibold uppercase tracking-wide text-faint">{{ $label }}</dt>
                                    <dd class="mt-1 text-[13px] text-ink">
                                        @if ($value === null)
                                            <span class="text-faint">Not set</span>
                                        @else
                                            {{ $value }}
                                        @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                @endforeach

                <div class="mt-5 border-t border-rule pt-[18px]">
                    <h3 class="mb-3 text-[11px] font-bold uppercase tracking-[.11em] text-ink">PICs</h3>
                    @forelse ($childRows as $p)
                        <div class="pic-row mb-2">
                            <span class="pic-av" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($p->name ?: '?'), 0, 1)) }}</span>
                            <div class="pic-info">
                                <span class="pic-name">{{ $p->name }}
                                    @if ($p->is_primary)<span class="pic-tag">Primary</span>@endif
                                </span>
                                <span class="pic-sub">{{ collect([$p->title, $p->department_name])->filter()->implode(' · ') ?: '—' }}</span>
                                @if ($p->email)<span class="pic-mail">{{ $p->email }}</span>@endif
                            </div>
                        </div>
                    @empty
                        <p class="pic-empty">No PIC on this site yet — add one from the plant's Edit form.</p>
                    @endforelse
                </div>
            @elseif ($childRows->isEmpty())
                <p class="dlgnote">
                    @if ($childTitle[0] === 'Plants')
                        This customer has no plant yet. Add one from the Plants tab.
                    @else
                        Add a water system from the Water systems tab and it appears here.
                    @endif
                </p>
            @elseif ($childTitle[0] === 'Plants')
                <ul class="plantlist">
                    @foreach ($childRows as $p)
                        @php
                            /* City and province are joined the way the table joins
                               them, and the phone only prints when the record holds
                               one — the mockup's own line (master.html:2774). */
                            $where = collect([$p->settings['city'] ?? null, $p->settings['province'] ?? null])
                                ->filter()->implode(', ');
                        @endphp
                        <li>
                            {{-- "View" opens the PLANT's own panel, not its
                                 systems: the mockup's customer popup sends a row
                                 to `openPlantViewDlg` (master.html:1988) — the
                                 site's address, phone and contacts — and the
                                 systems are one click further, from the Plants
                                 tab. Sending the row straight to a system list
                                 skipped the record the row names. --}}
                            <a class="plantrow no-underline" href="{{ ($childPanel ?? $childBack) . '&view_plant=' . $p->id }}">
                                <span class="plantrow-name">{{ $p->plant_name }}</span>
                                <span class="plantrow-go">View</span>
                                <span class="plantrow-addr">{{ $p->plant_address ?: '—' }}</span>
                                <span class="plantrow-addr">{{ $where ?: '—' }}@if ($p->plant_phone_no) · {{ $p->plant_phone_no }}@endif</span>
                                <span class="plantrow-foot">
                                    <span class="plantrow-meta"><b>{{ $p->systems_count }}</b> {{ Str::plural('system', $p->systems_count) }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <p class="dlgnote">Open a plant to read its street address, phone and contacts.</p>
            @else
                <ul class="syslist">
                    @foreach ($childRows as $s)
                        <li>
                            <a class="sysrow no-underline" href="{{ route('engineer.master', ['tab' => 'systems', 'view' => $s->id]) }}">
                                <span class="sysrow-name">{{ $s->name }}</span>
                                <span class="sysrow-type">{{ $s->system_type }}</span>
                                <span class="sysrow-tags">
                                    @if ($s->is_make_up)<span class="tag mu">Make-up</span>@endif
                                    @if ($s->is_coc_benchmark)<span class="tag coc">COC benchmark</span>@endif
                                    @if (! $s->is_make_up && ! $s->is_coc_benchmark)
                                        <span class="tag none">{{ $s->is_active ? 'None' : 'Inactive' }}</span>
                                    @endif
                                </span>
                                <span class="sysrow-go">View</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <p class="dlgnote">A system carries its own five tabs. Open one to read its settings; the Water systems tab is where they are changed.</p>
            @endif
        </div>

        <div class="mfoot">
            <a href="{{ $childBack }}" class="btn btn-primary h-[38px] px-[15px] text-[13px]">Close</a>
        </div>
    </div>
</div>

<script>
    /* The popup takes the keyboard while it is open — same reason as the record
       dialog: without it the first Tab went to the table behind the overlay and
       a keyboard reader had to walk the page to reach the panel they opened.
       Escape and the backdrop are the way out, and both say so on screen. */
    (function () {
        var dlg = document.getElementById('childDlg');
        if (!dlg) return;

        var items = function () {
            return [].slice.call(dlg.querySelectorAll(
                'a[href], button:not(:disabled), [tabindex]:not([tabindex="-1"])'
            )).filter(function (el) { return el.offsetParent !== null; });
        };

        /* The first ROW, not ✕: this panel exists to be read down, and the
           first row is where reading starts. */
        var first = items()[0];
        if (first) first.focus();

        /* Close, ✕, Escape and the backdrop are owned by the shared helper
           now — they hide this panel instead of navigating, so closing it no
           longer re-fetches the row it is sitting on. See dialog.js. */
        document.addEventListener('DOMContentLoaded', function () {
            if (!window.ekcsrDialog) return;
            window.ekcsrDialog.init({ dialog: dlg, closeSel: '.mfoot a' });
        });

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Tab') return;
            var list = items();
            if (!list.length) return;
            var i = list.indexOf(document.activeElement);
            if (e.shiftKey && i <= 0) { e.preventDefault(); list[list.length - 1].focus(); }
            else if (!e.shiftKey && (i === -1 || i === list.length - 1)) { e.preventDefault(); list[0].focus(); }
        });
    })();
</script>
