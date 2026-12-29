@php
    /* The chemicals tab opens the mockup's View plants panel, which is not this
       field list: it is one name and the plants dosing it, with the counted
       sentence as the panel's subtitle. Every other tab reads the record back
       field by field, one click from the Edit form that holds those names. */
    $isLedger = $tab === 'chemicals' && isset($record->ledger);
@endphp

@unless ($isLedger)
    @php
        $show = function (string $col) use ($record, $customers, $plants, $systemTypes) {
            $v = match ($col) {
                'customer_id' => $customers->firstWhere('id', $record->customer_id)?->customer_name,
                'plant_id' => $plants->firstWhere('id', $record->plant_id)?->plant_name,
                'system_type' => $systemTypes[$record->system_type] ?? $record->system_type,
                /* a name is not filed under ONE program: five of them sit in two or
                   three pickers (NaOH-48% is in OCWS, BWS and RO), so the panel says
                   which ones offer it rather than picking the stored row's word.
                   Read from the record's own `programs` list — what the engineer
                   ticked — falling back to the catalogue for rows seeded before
                   the column existed. */
                'programs' => implode(' · ', (array) ($record->programs ?? []))
                    ?: implode(' · ', \App\Support\ChemicalCatalogue::programsOf((string) $record->chemical_name)) ?: null,
                'sales_sections' => implode(', ', $record->sales_sections ?? []),
                default => $record->{$col},
            };

            return is_bool($v) ? ($v ? 'Yes' : 'No') : (filled($v) ? $v : null);
        };

        /* The same grouping the form uses: a field whose hint starts `section:`
           opens a block, so the panel and the form cannot tell different stories
           about where a value lives (master.html:2807 — the View dialog is the
           form's own groups in the form's own order). */
        $groups = [];
        foreach ($fields as $f) {
            $hint = $f[6] ?? null;
            if (is_string($hint) && str_starts_with($hint, 'section:')) {
                $groups[] = ['title' => substr($hint, 8), 'fields' => []];
                $f[6] = null;
            } elseif (! $groups) {
                $groups[] = ['title' => null, 'fields' => []];
            }
            $groups[count($groups) - 1]['fields'][] = $f;
        }

        $pics = match (true) {
            $tab === 'plants' && $record->exists => $record->contactRows(),
            $tab === 'customers' && $record->exists => $record->pics,
            default => collect(),
        };
        $extra = $tab === 'customers' ? (array) ($record->custom_fields ?? []) : [];
    @endphp

    @foreach ($groups as $group)
        <div class="{{ $loop->first ? '' : 'mt-5 border-t border-rule pt-[18px]' }}">
            @if ($group['title'])
                <h3 class="mb-3 text-[11px] font-bold uppercase tracking-[.11em] text-ink">{{ $group['title'] }}</h3>
            @endif
            <dl class="grid grid-cols-2 gap-x-4 gap-y-3.5">
                @foreach ($group['fields'] as $f)
                    @php
                        [$col, $label, $kind, , $span] = $f + [null, null, 'text', false, ''];
                        $v = $show($col);
                    @endphp
                    <div class="{{ $span }}">
                        <dt class="text-[11.5px] font-semibold uppercase tracking-wide text-faint">{{ $label }}</dt>
                        <dd class="mt-1 text-[13px] text-ink">
                            @if ($v === null)
                                <span class="text-faint">Not set</span>
                            @elseif ($kind === 'check')
                                <span class="badge {{ $v === 'Yes' ? 'bg-[var(--tag-ok)] text-ok' : 'bg-surface text-muted ring-1 ring-rule' }}">{{ $v }}</span>
                            @else
                                {{ $v }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </div>
    @endforeach

    @if ($pics->isNotEmpty())
        <div class="mt-5 border-t border-rule pt-[18px]">
            <h3 class="mb-3 text-[11px] font-bold uppercase tracking-[.11em] text-ink">PICs</h3>
            @foreach ($pics as $p)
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
            @endforeach
        </div>
    @endif

    @if ($extra)
        <div class="mt-5 border-t border-rule pt-[18px]">
            <h3 class="mb-3 text-[11px] font-bold uppercase tracking-[.11em] text-ink">Additional fields</h3>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-3.5">
                @foreach ($extra as $cf)
                    <div>
                        <dt class="text-[11.5px] font-semibold uppercase tracking-wide text-faint">{{ $cf['field'] ?? '—' }}</dt>
                        <dd class="mt-1 text-[13px] text-ink">{{ filled($cf['value'] ?? null) ? $cf['value'] : '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    @endif
@endunless

@if ($isLedger)
    {{-- the plants that dose this name, each with its own reading. Nothing here
         is editable: a stock figure arrives through an approved report, not
         through the master screen.

         A row is plant × SYSTEM, not plant: one plant runs several systems and
         two of them can dose the same name from the same stock, so collapsing
         them would hide which system is drawing and print one figure for two
         pumps. Columns and widths follow the mockup's `plants-tbl`. --}}
    @php
        $ledger = $record->ledger;
        $fmt = fn ($v, $suffix = '') => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.') . $suffix;
        $un = $ledger->first()?->unit ?? '';
    @endphp

    @if ($ledger->isEmpty())
        <p class="dlgnote">Dosing is configured on the water system that uses the name. Until a
            system names it, there is nothing to report against it.</p>
    @else
        <div class="overflow-x-auto">
            <table class="plants-tbl mt-0.5 w-full border-collapse text-[13.5px]">
                <thead>
                    <tr class="text-faint">
                        <th class="border-b border-rule px-[14px] pb-[11px] pt-0 text-left text-[10px] font-semibold uppercase tracking-[.08em]">Plant · System</th>
                        <th class="border-b border-rule px-[14px] pb-[11px] pt-0 text-right text-[10px] font-semibold uppercase tracking-[.08em]">Previous</th>
                        <th class="border-b border-rule px-[14px] pb-[11px] pt-0 text-right text-[10px] font-semibold uppercase tracking-[.08em]">Current</th>
                        <th class="border-b border-rule px-[14px] pb-[11px] pt-0 text-right text-[10px] font-semibold uppercase tracking-[.08em]">Tank</th>
                        <th class="border-b border-rule px-[14px] pb-[11px] pt-0 text-right text-[10px] font-semibold uppercase tracking-[.08em]">Coverage</th>
                        <th class="border-b border-rule px-[14px] pb-[11px] pt-0 pr-[26px] text-right text-[10px] font-semibold uppercase tracking-[.08em]">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ledger as $r)
                        @php
                            /* "new" means nothing has been written to the row yet —
                               not merely that its counters are zero. Coverage is the
                               published figure; if a report produced one, the row has
                               a history even at 0 kg. A zero is printed as a figure,
                               not as a dash: the reading is known, it is 0. */
                            $empty = ! $r->current_stock && ! $r->strength;
                            $days = $r->strength ?: null;
                        @endphp
                        <tr class="hover:bg-[var(--blue-tint2)] {{ $empty ? 'text-muted' : '' }}">
                            <td class="border-b border-[var(--rowline)] px-[14px] py-3">
                                <div class="text-[13.5px] font-semibold {{ $empty ? 'text-muted' : 'text-ink' }}">
                                    {{ $r->plant?->plant_name ?? 'Not assigned' }}
                                    {{-- the verdict sits on the NAME because that is what
                                         the eye scans; the Coverage figure then supplies the
                                         reason. "Low", not "Low stock". --}}
                                    @if ($days !== null && $days < 3)
                                        <span class="badge ml-[9px] bg-[var(--tag-bad)] text-[10.5px] text-bad">Low</span>
                                    @endif
                                </div>
                                <div class="mt-[3px] text-[11.5px] leading-[1.45] text-faint">
                                    {{-- the system's own name already says what it is; the
                                         OCWS/CCWS token beside it would only repeat it --}}
                                    {{ $r->system?->name ?? ($r->system?->system_type ?? '') }}
                                </div>
                            </td>
                            <td class="whitespace-nowrap border-b border-[var(--rowline)] px-[14px] py-3 text-right tabular-nums">
                                {{ $fmt($r->previous_stock ?? 0) }} {{ $un }}
                            </td>
                            <td class="whitespace-nowrap border-b border-[var(--rowline)] px-[14px] py-3 text-right font-semibold tabular-nums {{ $empty ? 'text-muted' : 'text-ink' }}">
                                {{ $fmt($r->current_stock ?? 0) }} {{ $un }}
                            </td>
                            {{-- Tank is the half of Stock a reader cannot otherwise see:
                                 live stores current warehouse stock + (tank% × capacity), so
                                 1800 against 1000 kg looks like a typo without it. --}}
                            <td class="whitespace-nowrap border-b border-[var(--rowline)] px-[14px] py-3 text-right tabular-nums text-muted">
                                {{ $r->tank_level === null ? '0' : $fmt($r->tank_level) }}%
                            </td>
                            <td class="whitespace-nowrap border-b border-[var(--rowline)] px-[14px] py-3 text-right tabular-nums">
                                @if ($days === null)
                                    {{-- "no flag is set" is a state, not a missing value, so it
                                         gets a word of its own in a dashed pill rather than the
                                         em dash every blank cell on the page shares. --}}
                                    <span class="badge border border-dashed border-rule bg-transparent font-medium text-faint">None</span>
                                @else
                                    <span class="{{ $days < 3 ? 'font-semibold text-bad' : 'text-muted' }}">
                                        {{ (string) (round($days * 10) / 10) }} days
                                    </span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap border-b border-[var(--rowline)] py-3 pl-[14px] pr-[26px] text-right">
                                {{-- amber, not red: an abnormal reading is a plant to look at,
                                     while red is stock that will run out. Two severities. --}}
                                <span class="badge {{ $r->status === 'Abnormal' ? 'bg-[var(--tag-warn)] text-warn' : 'bg-[var(--tag-ok)] text-ok' }}">{{ $r->status }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="dlgnote">A report moves these figures only once a manager approves it.</p>
    @endif
@endif
