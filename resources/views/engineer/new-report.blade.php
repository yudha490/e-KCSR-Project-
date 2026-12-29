@extends('layouts.app')

@section('title', 'New report')
@section('crumb', 'Reports · Create my own · Draft')
@section('heading', 'New report')

@php
    $isDraft = $draft !== null;

    /* Everything a tab link has to carry. A tab is a different view OF THE SAME
       visit, so leaving the customer behind here would empty the editor on the
       first click — measured: `?tab=systems` came back with no plant, no
       program and both context cards reading "—". */
    $keep = array_filter([
        'house' => $door === 'copy' ? 'copy' : null,
        'draft' => $draft?->id,
        'customer' => $selected['customer'],
        'plant' => $selected['plant'],
        'program' => $selected['program'],
        'visit_date' => $selected['visit_date'],
        'tech' => $selected['tech'],
        'manager' => $selected['manager'],
        /* which system capsule is open — Systems and Water share it, and a tab
           link that dropped it sent the reader back to the first capsule with
           their typing stashed under a key the next page could not find */
        'system' => $sysFocus,
    ], fn ($v) => $v !== null && $v !== '');
@endphp

@section('content')
<div class="space-y-5">

    {{-- FR-18: two doors. A new report chooses one; a saved draft or a
         rejected report already HAS one, so the doors step out of the way. --}}
    @unless ($isDraft)
        <div class="doors">
            <a href="{{ route('engineer.new-report') }}"
               class="door {{ $door === 'own' ? 'pick' : '' }}">
                <span class="tick"><x-icon name="check" /></span>
                <span class="ico"><x-icon name="plus" /></span>
                <span class="min-w-0 flex-1">
                    <b>Create my own</b>
                    <p>Start an empty report on your own name. Number and contents are new.</p>
                </span>
            </a>

            <a href="{{ route('engineer.new-report', ['house' => 'copy']) }}"
               class="door {{ $door === 'copy' ? 'pick' : '' }}">
                <span class="tick"><x-icon name="check" /></span>
                <span class="ico"><x-icon name="reports" /></span>
                <span class="min-w-0 flex-1">
                    <b>Copy a technician report</b>
                    <p>Fills the form from a report you approved. Links back as its parent.</p>
                </span>
                <span class="cnt">{{ $copyCount ?? 0 }} reports</span>
            </a>
        </div>
    @endunless

    @if ($isDraft)
        <div class="rounded-card border border-rule bg-surface p-4 text-[13px] leading-relaxed text-muted">
            <b class="text-ink">Unsent draft</b>
            This report has never been submitted, so nobody else can see it. Submit it
            when it is ready; the number is kept either way.
            @if ($draft->report_identifier)
                <span class="mt-1.5 block text-[12.5px]">{{ $draft->report_identifier }}</span>
            @endif
        </div>
    @endif

    {{-- The copy door with nothing to copy is a dead end if it drops the reader
         into an empty form. It says why instead, and offers the door that does
         work. Measured: the door read "Copy a technician report · 0 reports"
         and still opened the editor. --}}
    @if ($door === 'copy' && $copyCount === 0)
        <div class="pending-panel">
            <x-icon name="reports" />
            <span>
                <b>No technician report to copy.</b>
                The copy door fills the form from a technician report you have
                already approved, and there is none yet. Start one of your own
                instead — <a href="{{ route('engineer.new-report') }}" class="font-semibold text-brand">Create my own</a>.
            </span>
        </div>
    @else
    <div class="rcard">

        <div class="report-header">
            <div>
                <h2 class="text-[16px] font-semibold text-ink">Report number</h2>
                {{-- The sub-line says what is still missing, not what the number
                     means: the reader only needs to know why it is not complete
                     yet. Two states, the mockup's own (new-report.html:1899). --}}
                <div class="sub">
                    {{ $numberComplete
                        ? 'Assigned on first save, never reused'
                        : 'Customer, plant and visit date complete the number' }}
                </div>

                {{-- FR-13 / K-07: the date sits mid-number because that is how the
                     printed form has always read. Segments 4 and 8 are not fixed
                     until the first save, so they read as pending — as the
                     placeholder the digit will land in, not as a status word.
                     Sits under the title (user, 29 Dec 2026) and one size down:
                     the number is the caption of the heading, not its peer. --}}
                <div class="rid">
                    @foreach ($segments as $i => $seg)
                        @if ($i > 0)<span class="sep">/</span>@endif
                        <span class="seg {{ $seg['pending'] ? 'pending' : ($seg['on'] ? 'new' : '') }}"
                              @if ($seg['pending']) title="Assigned on the first save" @endif>{{ $seg['v'] }}</span>
                    @endforeach
                </div>
            </div>

            <span class="report-status"><i></i> Draft in progress</span>
        </div>

        {{-- Ten tabs. Two carry a panel; eight are reachable and say what they
             will hold, so the bar does not grow later and the page does not
             change shape when the rest lands. The bar carries NO marker for a
             tab that is not built: the mockup's tab row is plain labels, and a
             dot that exists nowhere in the design reads as a notification. --}}
        {{-- A tab switch must not become a save (user, 29 Dec 2026): it keeps
             what was typed and nothing more. The values are stashed in
             `sessionStorage` on the way out and put back on the way in, keyed by
             draft + tab, so a reload of the same URL also survives. --}}
        <nav class="tabbar" aria-label="Report sections" data-report-tabs data-tab-now="{{ $tab }}">
            @foreach ($tabs as $t)
                <a href="{{ route('engineer.new-report', ['tab' => $t['key']] + $keep) }}"
                   class="{{ $tab === $t['key'] ? 'on' : '' }}"
                   data-tab-go="{{ $t['key'] }}"
                   @if ($tab === $t['key']) aria-current="page" @endif>
                    {{ $t['label'] }}
                </a>
            @endforeach
        </nav>

        @if ($tab === 'general')
            <section class="tab-panel" data-panel="general">
                <div class="panel-head">
                    <div>
                        <h3>Visit context</h3>
                        <p>Start with the customer, plant and visit. These choices load the available systems and their report fields.</p>
                    </div>
                    <span class="required-note"><i>*</i> Required before submission</span>
                </div>

                <div class="context-grid">
                    <div class="context-item">
                        <span>Customer</span>
                        <b>{{ $draft?->customer?->customer_name ?? $customers->firstWhere('id', $selected['customer'])?->customer_name ?? '—' }}</b>
                    </div>
                    <div class="context-item">
                        <span>Plant</span>
                        <b>{{ $draft?->plant?->plant_name ?? $plants?->plant_name ?? '—' }}</b>
                    </div>
                    <div class="context-item">
                        <span>Treatment program</span>
                        {{-- the mockup's own caption (new-report.html:1963): the
                             program code and how many of the plant's systems it
                             covers, not the program's long title --}}
                        <b>{{ $selected['program']
                                ? $selected['program'].' · '.$programCount
                                    .' '.\Illuminate\Support\Str::plural('system', $programCount)
                                : '—' }}</b>
                    </div>
                </div>

                {{-- GET, not POST: every choice here only decides what the page
                     loads next, so there is nothing to write until Save. --}}
                <form method="GET" action="{{ route('engineer.new-report') }}" data-no-splash>
                    <input type="hidden" name="tab" value="general">
                    @if ($door === 'copy')<input type="hidden" name="house" value="copy">@endif

                    <div class="fields">
                        <div class="f">
                            <label for="fCustomer">Customer <i>*</i></label>
                            <select id="fCustomer" name="customer" required onchange="this.form.submit()">
                                <option value="">Select a customer</option>
                                @foreach ($customers as $c)
                                    <option value="{{ $c->id }}" @selected($selected['customer'] == $c->id)>{{ $c->customer_name }} — Section {{ $c->sales_sections ? implode(', ', $c->sales_sections) : 'none' }}</option>
                                @endforeach
                            </select>
                            <span class="hint">{{ $customerHint }}</span>
                        </div>

                        <div class="f">
                            <label for="fPlant">Plant <i>*</i></label>
                            <select id="fPlant" name="plant" required onchange="this.form.submit()" @disabled($selected['customer'] === null)>
                                <option value="">{{ $selected['customer'] ? 'Select a plant' : 'Select a customer first' }}</option>
                                @foreach ($plantsOf as $p)
                                    <option value="{{ $p->id }}" @selected($selected['plant'] == $p->id)>{{ $p->plant_name }}</option>
                                @endforeach
                            </select>
                            <span class="hint">
                                @if ($selected['plant'])
                                    One plant per report.
                                @elseif ($selected['customer'])
                                    Choose this customer’s plant.
                                @else
                                    Choose the customer first.
                                @endif
                            </span>
                        </div>

                        <div class="f">
                            <label for="fVisitDate">Visit date <i>*</i></label>
                            <input type="date" id="fVisitDate" name="visit_date"
                                   value="{{ $selected['visit_date'] ? \Illuminate\Support\Carbon::parse($selected['visit_date'])->toDateString() : '' }}"
                                   onchange="this.form.submit()">
                        </div>

                        <div class="f">
                            <label for="fProgram">Treatment program <i>*</i></label>
                            {{-- The plant's programs, from the systems actually
                                 configured on it — not the four titles. A plant
                                 that runs no boiler must not offer BWS (K-27). --}}
                            <select id="fProgram" name="program" required
                                    onchange="this.form.submit()" @disabled($systemsOf->isEmpty())>
                                <option value="">{{ $selected['plant'] ? 'Select a treatment program' : 'Select a plant first' }}</option>
                                @foreach ($systemsOf->groupBy('system_type') as $code => $group)
                                    <option value="{{ $code }}" @selected($selected['program'] === $code)>{{ $code }}</option>
                                @endforeach
                            </select>
                            <span class="hint">
                                @if ($selected['plant'])
                                    @if ($systemsOf->isEmpty())
                                        This plant has no active water system yet — add one in Master data → Water systems.
                                    @else
                                        The plant's programs, from the systems configured on it. Picking one loads its operational and water-quality fields; which of its systems this report covers is chosen on the Systems tab.
                                    @endif
                                @else
                                    Choose the plant first.
                                @endif
                            </span>
                        </div>

                        <div class="f">
                            <label for="fTech">Field technician <i>*</i></label>
                            <select id="fTech" name="tech">
                                <option value="">Select a technician</option>
                                <option value="none" @selected($selected['tech'] === 'none')>No technician — I did the visit myself</option>
                                @foreach ($technicians as $t)
                                    <option value="{{ $t->name }}" @selected($selected['tech'] === $t->name)>{{ $t->name }} - Technician</option>
                                @endforeach
                            </select>
                            <span class="hint">{{ $door === 'copy' ? 'Carried from the technician report you forwarded — not editable.' : 'Recorded on the report before submission.' }}</span>
                        </div>

                        <div class="f">
                            <label for="fEngineer">Sales engineer <i>*</i></label>
                            <input type="text" id="fEngineer" value="{{ auth()->user()->name }}" readonly>
                            <span class="hint">Taken from the report owner — the engineer who signs this report.</span>
                        </div>

                        <div class="f">
                            <label for="fManager">Manager <i>*</i></label>
                            <select id="fManager" name="manager">
                                <option value="">Select a manager</option>
                                @foreach ($managers as $m)
                                    <option value="{{ $m->name }}" @selected($selected['manager'] === $m->name)>{{ $m->name }} - {{ ucfirst($m->role) }}</option>
                                @endforeach
                            </select>
                            <span class="hint">Your manager by default. Name another if a different one is taking this report.</span>
                        </div>

                        <div class="f">
                            <label for="fApprover">Approver <i>*</i></label>
                            {{-- FR-17: the approver is not a second choice. It is
                                 the manager named on this report, resolved to the
                                 account that signs — so the field FOLLOWS the
                                 manager rather than offering a list of its own.
                                 Server-rendered it was already right on load; the
                                 live mirror is what makes it follow a change
                                 without a round trip. --}}
                            <input type="text" id="fApprover" value="{{ $selected['manager'] }}" readonly>
                            <span class="hint">Follows the manager — the account that will approve this report.</span>
                        </div>
                    </div>
                </form>
            </section>
            <script>
                /* the manager field is a plain <select>; the approver below it
                   repeats its value. Bound once on DOMContentLoaded so it does
                   not depend on any module having run first. */
                document.addEventListener('DOMContentLoaded', function () {
                    var m = document.getElementById('fManager');
                    var a = document.getElementById('fApprover');
                    if (!m || !a) return;
                    m.addEventListener('change', function () {
                        a.value = m.value || '';
                    });
                });
            </script>
        @elseif ($tab === 'systems')
            <section class="tab-panel" data-panel="systems">
                <div class="panel-head">
                    <div>
                        <h3>System operational conditions</h3>
                        <p>One column per system this visit covered. Each column picks its own system from the ones configured on the plant, and shows that system's readings for the treatment program. Untick a reading this visit did not take and it stops blocking submission. Make-up systems keep the same grid — their cells are locked, because there is no circulation to measure.</p>
                    </div>
                </div>

                @if (! $selected['plant'])
                    <div class="pending-panel">
                        <x-icon name="database" />
                        <span><b>Choose a plant first.</b> The systems on the General tab decide what can be measured here.</span>
                    </div>
                @else
                    {{-- The context strip first: which customer, plant and program
                         these readings belong to (mockup new-report.html:2960). --}}
                    <div class="system-context">
                        <span class="context-chip"><span>Customer</span><b>{{ $plants?->customer?->customer_name ?? '—' }}</b></span>
                        <span class="context-sep">/</span>
                        <span class="context-chip"><span>Plant</span><b>{{ $plants?->plant_name ?? '—' }}</b></span>
                        <span class="context-sep">/</span>
                        <span class="context-chip"><span>Treatment program</span><b>{{ $selected['program'] ?: '—' }}</b></span>
                    </div>

                    @if (! $selected['program'])
                        <div class="pending-panel">
                            <x-icon name="database" />
                            <span><b>Choose a treatment program on the General tab.</b> The program decides which figures this grid asks for.</span>
                        </div>
                    @elseif ($candidates->isEmpty())
                        <div class="pending-panel">
                            <x-icon name="database" />
                            <span><b>This plant has no active {{ $selected['program'] }} system.</b> Add one in Master data → Water systems.</span>
                        </div>
                    @elseif ($reportSystems->isEmpty())
                        {{-- An empty report still has to be able to start one:
                             the `+ Add` lives in the capsule row, so removing the
                             last system used to take the only door with it
                             (mockup new-report.html:2982). --}}
                        <div class="sys-single">
                            <form method="POST" action="{{ route('engineer.new-report.system.add') }}" id="opsForm">
                                @csrf
                                <input type="hidden" name="draft" value="{{ $draft?->id }}">
                                <input type="hidden" name="customer" value="{{ $selected['customer'] }}">
                                <input type="hidden" name="plant" value="{{ $selected['plant'] }}">
                                <input type="hidden" name="program" value="{{ $selected['program'] }}">
                                <input type="hidden" name="visit_date" value="{{ $selected['visit_date'] }}">
                                <input type="hidden" name="tech" value="{{ $selected['tech'] }}">
                                <input type="hidden" name="manager" value="{{ $selected['manager'] }}">
                                <div class="sys-switch">
                                    <div class="sys-segs" aria-label="Systems in this report">
                                        <button type="button" class="sys-seg-add is-first" data-pick-open
                                                title="Add the first system to this report">
                                            <svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 3v10M3 8h10"/></svg>
                                            Add system
                                        </button>
                                    </div>
                                    <div class="sys-switch-foot">
                                        <span class="sys-progress">This report has no {{ $selected['program'] }} system yet.</span>
                                    </div>
                                </div>
                            </form>
                        </div>
                    @else
                        @php
                            $focus = $reportSystems->firstWhere('id', (int) $sysFocus) ?? $reportSystems->first();
                            $focusSys = $focus->plantSystem;
                            $isMakeUp = (bool) ($focusSys?->is_make_up ?? false);
                            $typed = \App\Support\ReportOps::typedKeys($selected['program']);
                            $vals = (array) ($focus->operational?->getAttributes() ?? []);
                            $done = count(array_filter($typed, fn ($k) => ($vals[$k] ?? null) !== null && ($vals[$k] ?? '') !== ''));
                            $formId = 'opsForm';
                            $testsCoc = collect($opsRows)->contains(fn ($r) => $r[0] === 'cycle_of_concentration');
                        @endphp

                        <form method="POST" action="{{ route('engineer.new-report.save') }}" id="{{ $formId }}">                            @csrf
                            <input type="hidden" name="draft" value="{{ $draft?->id }}">
                            <input type="hidden" name="customer" value="{{ $selected['customer'] }}">
                            <input type="hidden" name="plant" value="{{ $selected['plant'] }}">
                            <input type="hidden" name="program" value="{{ $selected['program'] }}">
                            <input type="hidden" name="visit_date" value="{{ $selected['visit_date'] }}">
                            <input type="hidden" name="tech" value="{{ $selected['tech'] }}">
                            <input type="hidden" name="manager" value="{{ $selected['manager'] }}">
                            <input type="hidden" name="system" value="{{ $focus->id }}">

                            {{-- The three computed rows, and what each reads, said
                                 once on the panel so the browser can repaint them
                                 without a server round trip. Mirrors the server's
                                 `ReportOps::derived()` — the save recomputes and
                                 stores the same numbers, so this file is display
                                 only and cannot disagree with the archive. --}}
                            <div hidden data-calc-own
                                 data-coc="{{ $focus->water?->cycle_of_concentration }}"
                                 data-ec="{{ $focus->water?->electrical_conductivity }}"
                                 data-si="{{ $focus->water?->reactive_silica }}"
                                 data-ca="{{ $focus->water?->calcium_hardness }}"></div>
                            <div hidden data-calc-bench
                                 data-sys="{{ $cocRef?->id }}"
                                 data-ec="{{ $cocBench['electrical_conductivity'] ?? '' }}"
                                 data-si="{{ $cocBench['reactive_silica'] ?? '' }}"
                                 data-ca="{{ $cocBench['calcium_hardness'] ?? '' }}"></div>

                            <div class="sys-single">
                                <div class="sys-switch">
                                    {{-- The capsules are the systems THIS REPORT
                                         covers, not every system the plant has:
                                         the grid prints readings for a report.
                                         Each is a link so the segment survives a
                                         repaint and the URL says which is open. --}}
                                    <div class="sys-segs" aria-label="Systems in this report">
                                        @foreach ($reportSystems as $rs)
                                            @php
                                                $rsSys = $rs->plantSystem;
                                                $rsVals = (array) ($rs->operational?->getAttributes() ?? []);
                                                $rsMiss = (bool) ($rsSys?->is_make_up ?? false)
                                                    ? 0
                                                    : count(array_filter($typed, fn ($k) => ($rsVals[$k] ?? '') === '' || ($rsVals[$k] ?? null) === null));
                                            @endphp
                                            <a class="sys-seg {{ $rs->id === $focus->id ? 'on' : '' }}"
                                               role="tab"
                                               @if ($rs->id === $focus->id) aria-selected="true" @endif
                                               href="{{ route('engineer.new-report', ['tab' => 'systems', 'system' => $rs->id] + $keep) }}">
                                                <span class="seg-name">{{ $rs->system_name_snapshot ?? $rsSys?->name ?? 'System' }}</span>
                                                @if ($rsSys?->is_make_up)
                                                    <span class="seg-tag is-mu" title="Make-up water: this stream feeds the systems above, so it has no circulation of its own">MAKE-UP</span>
                                                    @if ($testsCoc && $reportSystems->count() > 1 && $cocRef && $rs->id === $cocRef->id)
                                                        <span class="seg-tag is-ref" title="The reference make-up: every Cycle of Concentration in this report is divided by this stream's readings">
                                                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4v14M9 4a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM9 18c4.97 0 9-4.03 9-9h-2M9 18c-4.97 0-9-4.03-9-9h2M6 8h6"/></svg>CoC REF
                                                        </span>
                                                    @endif
                                                @endif
                                                {{-- The × is a submit that spoofs DELETE on
                                                     this same form, so it needs no second
                                                     form nested inside the first. --}}
                                                <span class="seg-x {{ $rsMiss ? 'is-miss' : '' }}"
                                                      role="button" tabindex="0"
                                                      title="{{ $rsMiss ? $rsMiss.' readings still blank · take ' : 'Take ' }}{{ $rs->system_name_snapshot ?? 'this system' }} out of this report"
                                                      data-remove-seg
                                                      data-formaction="{{ route('engineer.new-report.system.remove', $rs) }}"
                                                      data-name="{{ $rs->system_name_snapshot ?? $rsSys?->name ?? 'this system' }}"
                                                      data-miss="{{ $rsMiss }}">×</span>
                                            </a>
                                        @endforeach

                                        @if ($addable->isNotEmpty())
                                            <button type="button" class="sys-seg-add" data-pick-open
                                                    title="Add another system to this report">
                                                <svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 3v10M3 8h10"/></svg>
                                                Add
                                            </button>
                                        @endif
                                    </div>

                                    {{-- The reference band (mockup `cocRefBlock`).
                                         One report, one divisor. Four states:
                                         no CoC row anywhere → nothing to explain;
                                         one system → it is its own reference, band
                                         says nothing; no make-up → typed by hand;
                                         one make-up → it IS the divisor; more than
                                         one → the reader picks, plant benchmark
                                         default. --}}
                                    @php
                                        $band = ! ($reportSystems->count() < 2 && $makeUps->isNotEmpty());
                                    @endphp
                                    @if ($band)
                                        <div class="sys-ref" role="group" aria-label="Reference make-up">
                                            @if (! $testsCoc)
                                                <span class="sys-ref-tag is-off">No CoC</span>
                                                <span class="sys-ref-lbl">Reference make-up</span>
                                                <b>not applicable</b>
                                            @elseif ($makeUps->isEmpty())
                                                <span class="sys-ref-tag is-off">No make-up</span>
                                                <span class="sys-ref-lbl">Reference make-up</span>
                                                <b>typed by hand</b>
                                            @elseif ($makeUps->count() === 1)
                                                <span class="sys-ref-tag">CoC</span>
                                                <span class="sys-ref-lbl">Reference make-up</span>
                                                <b>{{ $makeUps->first()->system_name_snapshot ?? $makeUps->first()->plantSystem?->name }}</b>
                                                <span class="sys-ref-note">
                                                    {{ $makeUps->first()->plantSystem?->is_coc_benchmark
                                                        ? 'It is the only make-up stream in this report, and the plant flags it as the benchmark, so every other column is divided by it.'
                                                        : 'It is the only make-up stream in this report, so every other column is divided by it. The plant has not flagged it as the benchmark.' }}
                                                </span>
                                            @else
                                                @php $anyFlag = $makeUps->contains(fn ($m) => (bool) ($m->plantSystem?->is_coc_benchmark ?? false)); @endphp
                                                <span class="sys-ref-tag">CoC</span>
                                                <label class="sys-ref-lbl" for="cocRefSel">Reference make-up</label>
                                                <select class="sys-ref-sel" id="cocRefSel" name="coc_reference"
                                                        aria-label="Reference make-up stream for Cycle of Concentration"
                                                        onchange="this.form.submit()">
                                                    @foreach ($makeUps as $mu)
                                                        @php $muName = $mu->system_name_snapshot ?? $mu->plantSystem?->name; @endphp
                                                        <option value="{{ $mu->plant_system_id }}"
                                                            @selected($cocRef && $mu->id === $cocRef->id)>
                                                            {{ $muName }}{{ $mu->plantSystem?->is_coc_benchmark ? ' · plant benchmark' : ' · make-up' }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                <span class="sys-ref-note{{ $anyFlag ? '' : ' warn' }}">
                                                    Each cycle of concentration is divided by this stream's readings.
                                                    {{ $anyFlag
                                                        ? 'Default: plant benchmark.'
                                                        : 'No stream is flagged benchmark — pick the one that feeds the systems above.' }}
                                                </span>
                                            @endif
                                            <span class="sys-progress {{ $done === count($typed) && count($typed) ? 'done' : '' }}" data-progress>
                                                @if ($isMakeUp)
                                                    <b>None</b> — make-up stream, no operational readings
                                                @else
                                                    <b>{{ $done }} of {{ count($typed) }}</b> readings recorded
                                                    @if ($done === count($typed) && count($typed))
                                                        <span class="sys-progress-done">· complete</span>
                                                    @endif
                                                @endif
                                            </span>
                                        </div>
                                    @else
                                        <div class="sys-switch-foot">
                                            <span class="sys-progress {{ $done === count($typed) && count($typed) ? 'done' : '' }}" data-progress>
                                                @if ($isMakeUp)
                                                    <b>None</b> — make-up stream, no operational readings
                                                @else
                                                    <b>{{ $done }} of {{ count($typed) }}</b> readings recorded
                                                    @if ($done === count($typed) && count($typed))
                                                        <span class="sys-progress-done">· complete</span>
                                                    @endif
                                                @endif
                                            </span>
                                        </div>
                                    @endif
                                </div>

                                <div class="sys-listwrap">
                                @if ($isMakeUp)
                                    {{-- One sentence explains the whole locked column;
                                         repeating "not applicable" on nine rows is noise
                                         (mockup new-report.html:3093). --}}
                                    <div class="sys-mu-banner">
                                        <svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 5v4M8 11.5v.5"/><circle cx="8" cy="8" r="6.2"/></svg>
                                        <div><b>Make-up system.</b> It feeds the process rather than circulating through it, so it has no operational readings — its water quality is recorded on the Water tab. The grid stays visible so the report shows what was not applicable.</div>
                                    </div>
                                @endif
                                <table class="sys-list">
                                    <thead>
                                        <tr>
                                            <th class="sl-param">Parameter</th>
                                            <th class="sl-inc">Tested</th>
                                            <th class="sl-val">Reading</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($opsRows as $row)
                                            @php
                                                [$key, $label, $unit, $kind] = $row;
                                                $note = $row[4] ?? null;
                                                $options = $kind === 'sel' ? ($row[4] ?? []) : null;
                                                $isCalc = $kind === 'calc';
                                                $kept = $vals[$key] ?? null;
                                                /* a computed row reads from BOTH tabs —
                                                   the grid's own readings and the water
                                                   ones (the mockup's `derivedSources()`),
                                                   so they are merged for this call only */
                                                $calcSrc = $vals + (array) ($focus->water?->getAttributes() ?? []);
                                                $derived = $isCalc ? \App\Support\ReportOps::derived($key, $calcSrc, [
                                                    'program' => $selected['program'],
                                                    'is_demineralized' => (bool) ($focusSys?->settings['operating']['is_demineralized_as_bfw'] ?? false),
                                                    'percent_condensate_recovery' => $focusSys?->settings['operating']['percent_condensate_recovery'] ?? null,
                                                    /* the CoC row divides by the reference make-up's
                                                       readings, taken from this report's Water tab */
                                                    'coc_bench' => $cocBench,
                                                ]) : null;
                                                $dis = $isMakeUp || $isCalc;
                                                $id = 'op-' . $focus->id . '-' . $key;
                                            @endphp
                                            <tr data-key="{{ $key }}" class="{{ $dis ? 'is-off' : '' }}{{ $isMakeUp ? ' is-mu' : '' }}{{ $isCalc ? ' sl-derived' : '' }}">
                                                <td class="sl-param">
                                                    <label for="{{ $id }}">{{ $label }}</label>
                                                    @if ($isCalc && $note)<span class="sl-note">{{ $note }}</span>@endif
                                                </td>
                                                <td class="sl-inc">
                                                    @if ($isMakeUp)
                                                        <span class="tag none">None</span>
                                                    @elseif ($isCalc)
                                                        <span class="tag calc">Calculated</span>
                                                    @else
                                                        <label class="inc-switch" title="This system recorded {{ strtolower($label) }} this visit">
                                                            <input type="checkbox" name="ops_inc[{{ $key }}]" value="1" checked>
                                                            <span class="tr"></span>
                                                            <span class="tx">On</span>
                                                        </label>
                                                    @endif
                                                </td>
                                                <td class="sl-val">
                                                    <span class="sl-inwrap">
                                                        @if ($isCalc)
                                                            <span class="sl-ro" data-calc="{{ $key }}">{{ $derived === null ? '' : rtrim(rtrim(number_format($derived, $key === 'operation_journey' ? 0 : 2, '.', ''), '0'), '.') }}</span>
                                                        @elseif ($kind === 'sel')
                                                            <select class="sl-input" id="{{ $id }}" name="ops[{{ $focus->id }}][{{ $key }}]" @disabled($dis)>
                                                                <option value="">Select value</option>
                                                                @foreach ($options as $o)
                                                                    <option value="{{ $o }}" @selected($kept === $o)>{{ $o }}</option>
                                                                @endforeach
                                                            </select>
                                                        @elseif ($kind === 'date')
                                                            <input class="sl-input" type="date" id="{{ $id }}" name="ops[{{ $focus->id }}][{{ $key }}]" value="{{ $kept }}" @disabled($dis)>
                                                        @elseif ($kind === 'txt')
                                                            <input class="sl-input" type="text" id="{{ $id }}" name="ops[{{ $focus->id }}][{{ $key }}]" value="{{ $kept }}" @disabled($dis)>
                                                        @else
                                                            <input class="sl-input" inputmode="decimal" placeholder="—" id="{{ $id }}" name="ops[{{ $focus->id }}][{{ $key }}]" value="{{ $kept }}" @disabled($dis)>
                                                        @endif
                                                        @if ($unit)
                                                            <span class="sl-inunit">{{ $unit }}</span>
                                                        @endif
                                                    </span>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                <p class="sys-foot">Turn <b>Tested</b> off for a reading this visit did not take — it leaves the report and stops counting as missing.</p>
                                </div>

                            {{-- The tick's own two states, then the calculated rows
                                 kept in step with the boxes they read from. The
                                 formulas mirror `App\Support\ReportOps::derived()`
                                 row for row — one rule, printed twice, because a
                                 round trip per keystroke is not a page. --}}
                            <script>
                                document.addEventListener('DOMContentLoaded', function () {
                                    var grid = document.querySelector('[data-panel="systems"]');
                                    if (!grid) return;

                                    /* Enter in a reading box must not submit. A
                                       form's implicit submission fires its first
                                       submit button, and this form's default
                                       action is the save route — which is how a
                                       reader typing a figure ended up with a
                                       saved draft they never asked for. The
                                       reader types; Save draft is the only door
                                       (user, 29 Dec 2026). */
                                    grid.addEventListener('keydown', function (e) {
                                        if (e.key !== 'Enter') return;
                                        if (e.target.matches('.sl-input, input[type=text], input[type=number]')) {
                                            e.preventDefault();
                                            e.target.blur();
                                        }
                                    });

                                    grid.addEventListener('change', function (e) {
                                        var box = e.target;
                                        if (box.matches('.inc-switch input')) {
                                            var sw = box.closest('.inc-switch');
                                            var row = box.closest('tr');
                                            var label = row.querySelector('.tx');
                                            if (label) label.textContent = box.checked ? 'On' : 'Off';
                                            sw.classList.toggle('is-off', !box.checked);
                                            row.classList.toggle('is-off', !box.checked);
                                            row.querySelectorAll('.sl-input').forEach(function (i) { i.disabled = !box.checked; });
                                        }
                                        if (box.matches('.sl-input')) paint();
                                    });
                                    grid.addEventListener('input', function (e) {
                                        if (e.target.matches('.sl-input')) paint();
                                    });

                                    /* a script error inside this listener would otherwise
                                       die silently — measured 29 Dec 2026: `rowOf` was
                                       defined after the block that calls it, every computed
                                       row stayed at its server-rendered value, and nothing
                                       was printed anywhere. */
                                    window.addEventListener('error', function (e) {
                                        if (e.message && /rowOf|ekcsrGridCalc|paint/.test(e.message)) {
                                            console.error('[report grid]', e.message);
                                        }
                                    });

                                    /* a row that is not on THIS program's grid
                                       has no element, so every read guards for
                                       it — an OCWS report has no CIP dates and
                                       querying one threw on every keystroke. */
                                    function rowOf(key) {
                                        return grid.querySelector('[data-key="' + key + '"]');
                                    }
                                    function raw(tr) {
                                        var i = tr ? tr.querySelector('.sl-input') : null;
                                        return i ? String(i.value).trim() : '';
                                    }
                                    function val(tr) {
                                        var s = raw(tr);
                                        return s !== '' && !isNaN(s) ? Number(s) : null;
                                    }
                                    function out(key, v) {
                                        var el = grid.querySelector('[data-calc="' + key + '"]');
                                        if (!el) return;
                                        var n = v === null || !isFinite(v) ? '' : String(Math.round(v * 100) / 100);
                                        el.textContent = n;
                                    }
                                    function paint() {
                                        /* ONE definition of the computed rows lives in
                                           `resources/js/grid-calc.js`, and a PHP test runs
                                           that same file against `ReportOps::derived()` on a
                                           shared fixture — the browser cannot drift from the
                                           server's rule without turning that test red. */
                                        var own = grid.querySelector('[data-calc-own]');
                                        var bench = grid.querySelector('[data-calc-bench]');
                                        function d(el, k) {
                                            if (!el) return null;
                                            var v = el.getAttribute('data-' + k);
                                            if (v === '' || v === null) return null;
                                            var f = parseFloat(v);
                                            return isNaN(f) ? null : f;
                                        }
                                        /* Until a draft is saved, the Water tab's
                                           readings never reach the database — Save
                                           draft is deliberately off until the
                                           Reports page exists — so the grid's own
                                           CoC stayed blank no matter what the
                                           engineer typed there. The readings ARE on
                                           this device: the tab stash keeps them.
                                           Read the server's figure first (a saved
                                           draft is authority), fall back to the
                                           stash for the system this grid shows. */
                                        function stashedWater(systemId) {
                                            var scope = new URLSearchParams(location.search).get('draft') || 'new';
                                            var key = 'ekcsr:tab:' + scope + ':' + (systemId || '-') + ':water';
                                            var raw = null;
                                            try { raw = sessionStorage.getItem(key); } catch (e) { return {}; }
                                            if (!raw) return {};
                                            var o = {};
                                            try {
                                                JSON.parse(raw).forEach(function (r) {
                                                    if (r[1] !== 'text') return;
                                                    var m = /^water\[(.+)\]$/.exec(r[0]);
                                                    if (m && String(r[2]).trim() !== '') o[m[1]] = r[2];
                                                });
                                            } catch (e) { /* a stale stash is not a crash */ }
                                            return o;
                                        }
                                        var sysField = grid.querySelector('input[name="system"]');
                                        var wStash = stashedWater(sysField ? sysField.value : null);
                                        var benchStash = stashedWater(bench ? bench.getAttribute('data-sys') : null);
                                        function dw(el, k, slug, from) {
                                            var fromServer = d(el, k);
                                            if (fromServer !== null) return fromServer;
                                            var s = (from || wStash)[slug];
                                            return s === undefined ? null : parseFloat(s);
                                        }
                                        var r = window.ekcsrGridCalc({
                                            circulationRate: val(rowOf('estimated_circulation_rate')),
                                            returnTemp: val(rowOf('return_cw_temperature')),
                                            supplyTemp: val(rowOf('supply_cw_temperature')),
                                            cocStored: d(own, 'coc'),
                                            ownEc: dw(own, 'ec', 'electrical_conductivity_s_cm'),
                                            ownSi: dw(own, 'si', 'silica_mg_sio2_l'),
                                            ownCa: dw(own, 'ca', 'ca_hardness_mg_caco3_i'),
                                            benchEc: dw(bench, 'ec', 'electrical_conductivity_s_cm', benchStash),
                                            benchSi: dw(bench, 'si', 'silica_mg_sio2_l', benchStash),
                                            benchCa: dw(bench, 'ca', 'ca_hardness_mg_caco3_i', benchStash),
                                            /* an unescaped echo on purpose: the escaped
                                               form turns the quotes into entities, which is
                                               a SyntaxError that silently kills every
                                               computed row (measured 29 Dec 2026) */
                                            program: {!! json_encode($selected['program']) !!},
                                            feedRate: val(rowOf('boiler_feed_water_rate')),
                                            steamRate: val(rowOf('steam_rate')),
                                            permeateFlow: val(rowOf('permeate_flow_rate')),
                                            roFeed: val(rowOf('ro_feed_rate')),
                                            condensatePct: {{ (float) ($focusSys?->settings['operating']['percent_condensate_recovery'] ?? 0) }},
                                            cipDate: raw(rowOf('last_cip_date')) || null,
                                            gadjetDate: raw(rowOf('gadjet_stamp_date')) || null,
                                        });
                                        Object.keys(r).forEach(function (k) { out(k, r[k]); });
                                    }

                                    paint();

                                    /* `select.js` wraps the reference picker after this
                                       script has run, so the amber REF pill has to be
                                       dropped in after that — the closed control is
                                       rebuilt, not painted over. A short timeout, not a
                                       rAF: the wrap happens inside the module's own
                                       DOMContentLoaded pass, which is registered after
                                       this inline handler and so runs after it. */
                                    setTimeout(function () {
                                        var sel = grid.querySelector('#cocRefSel');
                                        if (!sel) return;
                                        var wrap = sel.closest('.native-choice');
                                        var face = wrap && wrap.querySelector('.field-control');
                                        if (face && !face.querySelector('.ref-pill')) {
                                            var pill = document.createElement('span');
                                            pill.className = 'ref-pill';
                                            pill.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4v14M9 4a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM9 18c4.97 0 9-4.03 9-9h-2M9 18c-4.97 0-9-4.03-9-9h2M6 8h6"/></svg>REF';
                                            face.insertBefore(pill, face.lastElementChild);
                                        }
                                    }, 0);

                                    /* The progress badge and the × follow what is
                                       typed, not what was saved: the reader is
                                       looking at the screen, not the database. */
                                    var prog = grid.querySelector('[data-progress]');
                                    var typed = {{ count($typed) }};
                                    function recount() {
                                        if (!prog || prog.dataset.makeup) return;
                                        var n = 0;
                                        grid.querySelectorAll('tbody tr:not(.sl-derived):not(.is-mu)').forEach(function (tr) {
                                            var i = tr.querySelector('.sl-input');
                                            if (i && String(i.value).trim() !== '') n++;
                                        });
                                        var b = prog.querySelector('b');
                                        if (b) b.textContent = n + ' of ' + typed;
                                        prog.classList.toggle('done', n === typed && typed > 0);
                                        var done = prog.querySelector('.sys-progress-done');
                                        if (n === typed && typed > 0 && !done) {
                                            done = document.createElement('span');
                                            done.className = 'sys-progress-done';
                                            done.textContent = '· complete';
                                            prog.appendChild(done);
                                        } else if ((n !== typed || !typed) && done) {
                                            done.remove();
                                        }
                                        var x = grid.querySelector('.sys-seg.on .seg-x');
                                        if (x) x.classList.toggle('is-miss', n < typed);
                                    }
                                    grid.addEventListener('input', recount);
                                    grid.addEventListener('change', recount);

                                    /* `×` spoofs a DELETE on this form rather than
                                       nesting a second form in the first — nested
                                       forms are not legal HTML and the inner one
                                       would post the outer one's fields anyway.
                                       The question is the mockup's own `.cdlg`
                                       (mockup new-report.html:3153 `mockConfirm`),
                                       not the browser's `confirm()`: same shape
                                       `confirm.js` gives every other delete. */
                                    grid.addEventListener('click', function (e) {
                                        var x = e.target.closest('[data-remove-seg]');
                                        if (!x) return;
                                        e.preventDefault();
                                        var f = document.getElementById('{{ $formId }}');
                                        /* the delete endpoint and the spoofed
                                           `_method` are written by the confirm's
                                           yes-press (confirm.js), never here —
                                           a Cancel leaves the form untouched */
                                        f.dataset.confirmAction = x.dataset.formaction;
                                        f.dataset.confirmMethod = 'DELETE';
                                        f.dataset.confirm = 'Take this system out of the report?';
                                        f.dataset.confirmName = x.dataset.name;
                                        f.dataset.confirmLead = 'goes with its columns and every reading typed for it. The plant keeps the system.';
                                        f.dataset.confirmYes = 'Take it out';
                                        f.requestSubmit ? f.requestSubmit() : f.submit();
                                    });
                                    grid.addEventListener('keydown', function (e) {
                                        if (e.key !== 'Enter' && e.key !== ' ') return;
                                        if (e.target.closest('[data-remove-seg]')) { e.preventDefault(); e.target.click(); }
                                    });
                                });
                            </script>
                        </div>
                        </form>
                    @endif
                @endif
            </section>
        @elseif ($tab === 'water')
            <section class="tab-panel" data-panel="water">
                <div class="panel-head">
                    <div>
                        <h3>Water quality parameters</h3>
                        <p>Enter the sampled value exactly as observed.</p>
                    </div>
                </div>

                @if (! $selected['plant'])
                    <div class="pending-panel">
                        <x-icon name="database" />
                        <span><b>Choose a plant first.</b> The systems on the General tab decide what can be measured here.</span>
                    </div>
                @elseif (! $selected['program'])
                    <div class="pending-panel">
                        <x-icon name="database" />
                        <span><b>Choose a treatment program on the General tab.</b> The program decides which figures this sample asks for.</span>
                    </div>
                @elseif ($reportSystems->isEmpty())
                    <div class="pending-panel">
                        <x-icon name="database" />
                        <span><b>This report covers no system yet.</b> Add one on the Systems tab; its parameters are recorded here.</span>
                    </div>
                @else
                    @php
                        $wFocus = $reportSystems->firstWhere('id', (int) $sysFocus) ?? $reportSystems->first();
                        $wSys = $wFocus->plantSystem;
                        $wStored = (array) ($wFocus->water?->getAttributes() ?? []);
                        $wTime = $wStored['sampling_time'] ?? null;
                        $wBanded = count(array_filter($waterRows, fn ($r) => $r['lo'] !== null));
                        $wNotTested = count(array_filter($waterRows, fn ($r) => $r['not_tested']));
                        $wCalc = collect($waterRows)->where('calc', true)->pluck('key')->all();

                        /* the Water tab's own CoC: this system's readings over the
                           reference make-up's, the same ratio the save stores */
                        $cocNow = null;
                        $cocParts = [];
                        foreach (['electrical_conductivity', 'reactive_silica', 'calcium_hardness'] as $ck) {
                            $mine = $wStored[$ck] ?? null;
                            $theirs = $cocBench[$ck] ?? null;
                            if (is_numeric($mine) && is_numeric($theirs) && (float) $theirs > 0) {
                                $cocParts[] = (float) $mine / (float) $theirs;
                            }
                        }
                        if ($cocParts !== []) {
                            $cocNow = round(max($cocParts), 2);
                        }
                    @endphp

                    <form method="POST" action="{{ route('engineer.new-report.save') }}" id="waterForm">
                        {{-- The three computed rows divide by / read the reference
                             make-up stream; its id lets the live repaint find that
                             stream's own readings in the tab stash. --}}
                        <span hidden data-wq-bench data-sys="{{ $cocRef?->id }}" data-own="{{ $wFocus->id }}"
                              data-ret="{{ $wFocus->operational?->return_cw_temperature }}"></span>
                        @csrf
                        <input type="hidden" name="draft" value="{{ $draft?->id }}">
                        <input type="hidden" name="customer" value="{{ $selected['customer'] }}">
                        <input type="hidden" name="plant" value="{{ $selected['plant'] }}">
                        <input type="hidden" name="program" value="{{ $selected['program'] }}">
                        <input type="hidden" name="visit_date" value="{{ $selected['visit_date'] }}">
                        <input type="hidden" name="tech" value="{{ $selected['tech'] }}">
                        <input type="hidden" name="manager" value="{{ $selected['manager'] }}">
                        <input type="hidden" name="system" value="{{ $wFocus->id }}">

                        {{-- The capsule row is this tab's own: the reader changes
                             which system they are reading without leaving the tab.
                             No `+ Add` and no × here — one door per room (mockup
                             new-report.html:1214-1218). --}}
                        <div class="sys-switch wq-switch" aria-label="Systems in this report">
                            <div class="sys-segs">
                                @foreach ($reportSystems as $rs)
                                    <a class="sys-seg {{ $rs->id === $wFocus->id ? 'on' : '' }}"
                                       role="tab"
                                       @if ($rs->id === $wFocus->id) aria-selected="true" @endif
                                       href="{{ route('engineer.new-report', ['tab' => 'water', 'system' => $rs->id] + $keep) }}">
                                        <span class="seg-name">{{ $rs->system_name_snapshot ?? $rs->plantSystem?->name ?? 'System' }}</span>
                                        @if ($rs->plantSystem?->is_make_up)
                                            <span class="seg-tag is-mu" title="Make-up water: it feeds the process rather than circulating through it">MAKE-UP</span>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </div>

                        {{-- Sample identity. The time is a per-system fact stored
                             with the readings; the name is the system's own, as
                             production writes it for every row (mockup
                             new-report.html:3330), so it is printed, not typed. --}}
                        <div class="context-grid wq-ctx">
                            <div class="context-item">
                                <span>Sampling time <i>*</i></span>
                                <b class="ctx-tb">
                                    {{-- One control, not a box plus a stray button: the
                                         wrapper carries the border and the clock sits inside
                                         its right edge. The popover is the mockup's two-column
                                         picker (new-report.html:3266) — the wrapper promised one
                                         with `aria-haspopup` and had none, which is a dead end
                                         for anyone who presses it. --}}
                                    <span class="ctx-time-wrap" role="button" tabindex="0"
                                          aria-haspopup="listbox" aria-expanded="false"
                                          aria-label="Sampling time, opens the picker">
                                        <input class="ctx-time" type="text" name="water_time"
                                               inputmode="numeric" maxlength="5" placeholder="HH:MM"
                                               value="{{ $wTime }}" aria-label="Sampling time">
                                        <svg class="ctx-time-ico" viewBox="0 0 24 24" aria-hidden="true">
                                            <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
                                        </svg>
                                        <div class="tp-pop" role="listbox" aria-label="Choose time">
                                            <div class="tp-head">
                                                <input class="tp-in tp-in-h" type="text" inputmode="numeric" maxlength="2"
                                                       value="{{ substr((string) $wTime, 0, 2) }}" aria-label="Hour">
                                                <span aria-hidden="true">:</span>
                                                <input class="tp-in tp-in-m" type="text" inputmode="numeric" maxlength="2"
                                                       value="{{ substr((string) $wTime, 3, 2) }}" aria-label="Minute">
                                            </div>
                                            <div class="tp-cols">
                                                <div class="tp-col" data-col="h">
                                                    @for ($h = 0; $h < 24; $h++)
                                                        <button type="button" role="option" data-h="{{ str_pad($h, 2, '0', STR_PAD_LEFT) }}">{{ str_pad($h, 2, '0', STR_PAD_LEFT) }}</button>
                                                    @endfor
                                                </div>
                                                <div class="tp-col" data-col="m">
                                                    @for ($m = 0; $m < 60; $m += 5)
                                                        <button type="button" role="option" data-m="{{ str_pad($m, 2, '0', STR_PAD_LEFT) }}">{{ str_pad($m, 2, '0', STR_PAD_LEFT) }}</button>
                                                    @endfor
                                                </div>
                                            </div>
                                        </div>
                                    </span>
                                </b>
                            </div>
                            <div class="context-item">
                                <span>Sample name</span>
                                <b aria-label="Sample name">{{ $wFocus->system_name_snapshot ?? $wSys?->name }}</b>
                            </div>
                            @if ($cocRef && $reportSystems->count() > 1 && $wFocus->id !== $cocRef->id)
                                <div class="context-item">
                                    <span>Reference make-up</span>
                                    <b>{{ $cocRef->system_name_snapshot ?? $cocRef->plantSystem?->name }}</b>
                                </div>
                            @endif
                        </div>

                        <div class="limit-source">
                            <span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 8h.01"/></svg></span>
                            <span><b>{{ $wSys?->name }}</b> — limits are this system’s active water-quality settings
                                ({{ $wBanded }} of {{ count($waterRows) }} parameters have a band).
                                They are read-only on a report; changing them is a plant-configuration job, not a visit one.</span>
                        </div>

                        <div class="wq-toolbar">
                            <div class="meta"><b>Active parameters</b>
                                <span data-wq-count>{{ count($waterRows) }} configured for {{ $wFocus->system_name_snapshot ?? $wSys?->name }}@if ($wNotTested) · {{ $wNotTested }} not tested this visit @endif</span>
                            </div>
                            <span>Accepts lab notation: <b>&lt;0.1</b>, <b>ND</b></span>
                        </div>

                        <div class="wq-scroll">
                            <table class="data-table water-tbl">
                                <thead>
                                    <tr>
                                        <th>Parameter</th>
                                        <th>Actual result</th>
                                        <th>Limit min</th>
                                        <th>Limit max</th>
                                        <th>Status</th>
                                        <th>Include</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($waterRows as $row)
                                        @php
                                            $k = $row['key'];
                                            $v = $row['value'];
                                            /* unticked = not tested this visit. A blank
                                               reading is an omission, not a choice. */
                                            $off = $row['not_tested'];
                                        @endphp
                                        @if ($row['calc'])
                                            @php
                                                /* the stored column names differ from the
                                                   catalogue slugs the row is configured with */
                                                $ruleOf = ['langelier_inder' => 'langelier_saturation_index', 'ryznar_index' => 'ryznar_corrosion_index'];
                                                $rule = $ruleOf[$k] ?? $k;
                                                /* computed from the readings on this very
                                                   page, so the cell answers as the engineer
                                                   types instead of waiting for a save */
                                                $calcVal = $rule === 'cycle_of_concentration'
                                                    ? $cocNow
                                                    : \App\Support\ReportOps::derived($rule, $wStored + ['return_cw_temperature' => $wFocus->operational?->return_cw_temperature]);
                                                /* a computed figure is stored, not recomputed at
                                                   print time — the value shown is what the report
                                                   recorded, so the screen and the printed form agree */
                                                $shown = $wStored[$row['column']] ?? $calcVal;
                                            @endphp
                                            <tr class="is-calc" data-wq-calc="{{ $k }}">
                                                <td><b>{{ $row['name'] }}</b></td>
                                                <td>
                                                    <span class="unit-in">
                                                        <input class="tbl-input" readonly tabindex="-1" data-param="{{ $k }}"
                                                               aria-label="{{ $row['name'] }} calculated"
                                                               value="{{ $shown === null ? '' : rtrim(rtrim(number_format((float) $shown, 2, '.', ''), '0'), '.') }}"
                                                               placeholder="—">
                                                        @if ($row['unit'])<span class="unit-tag">{{ $row['unit'] }}</span>@endif
                                                    </span>
                                                </td>
                                                <td class="muted">{{ $row['lo'] ?? '—' }}</td>
                                                <td class="muted">{{ $row['hi'] ?? '—' }}</td>
                                                <td><span class="tag calc">Calculated</span></td>
                                                <td><span class="muted">Set by calculation</span></td>
                                            </tr>
                                        @else
                                            <tr class="{{ $off ? 'is-excluded' : '' }}" data-wq-row="{{ $k }}">
                                                <td><b>{{ $row['name'] }}</b></td>
                                                <td>
                                                    <span class="unit-in">
                                                        <input class="tbl-input" data-param="{{ $k }}" name="water[{{ $k }}]"
                                                               aria-label="{{ $row['name'] }} actual" value="{{ $v }}"
                                                               @if ($off) disabled @endif>
                                                        @if ($row['unit'])<span class="unit-tag">{{ $row['unit'] }}</span>@endif
                                                    </span>
                                                </td>
                                                <td class="muted">{{ $row['lo'] ?? '—' }}</td>
                                                <td class="muted">{{ $row['hi'] ?? '—' }}</td>
                                                <td data-wq-status>{!! view('engineer._wq-status', ['v' => $v, 'lo' => $row['lo'], 'hi' => $row['hi'], 'off' => $off]) !!}</td>
                                                <td>
                                                    {{-- Switch ON = in the report, as the mockup draws it
                                                         (renderWater:3496). The server still stores the
                                                         complement (`not_tested`), but the control a person
                                                         presses must not read backwards. --}}
                                                    <label class="inc-switch {{ $off ? 'is-off' : '' }}">
                                                        <input type="checkbox" data-wq-inc="{{ $k }}"
                                                               name="water_include[]" value="{{ $k }}" @checked(! $off)>
                                                        <span class="tr" aria-hidden="true"></span>
                                                        <span class="tx">{{ $off ? 'Not tested' : 'In report' }}</span>
                                                    </label>
                                                </td>
                                            </tr>
                                        @endif
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </form>

                    <script>
                        document.addEventListener('DOMContentLoaded', function () {
                            var panel = document.querySelector('[data-panel="water"]');
                            if (!panel) return;

                            /* the status is the row's own answer to its own two
                               limits, so it is repainted per row — a full
                               repaint would steal the caret (mockup:3543) */
                            function statusFor(v, lo, hi) {
                                if (v === '' || v === null) return ['idle', 'Not recorded'];
                                var n = parseFloat(String(v).replace(/[^\d.\-]/g, ''));
                                if (isNaN(n) || lo === null) return ['', 'Recorded'];
                                if (n > hi) return ['warn', 'Above limit'];
                                if (n < lo) return ['warn', 'Below limit'];
                                return ['', 'Within limit'];
                            }
                            /* Cycle of Concentration, Langelier and Ryznar are the
                               tab's own computed rows and the mockup repaints them
                               on every keystroke (`repaintWaterCalc()`, :3242).
                               Without this they were printed once from the database
                               — and an unsaved draft has no row there, so all three
                               stayed `—` no matter what the engineer typed (user,
                               29 Dec 2026). The rule itself lives in `waterCalc()`
                               in grid-calc.js, the same file the grid uses. */
                            var calcIn = {};
                            panel.querySelectorAll('tr.is-calc [data-param]').forEach(function (x) {
                                calcIn[x.dataset.param] = x;
                            });

                            /* the reference make-up's readings, typed on ITS capsule
                               of this same tab and stashed under its own system id */
                            function benchValues() {
                                var bench = panel.querySelector('[data-wq-bench]');
                                var id = bench ? bench.getAttribute('data-sys') : null;
                                var out = {};
                                if (!id) return out;
                                var scope = new URLSearchParams(location.search).get('draft') || 'new';
                                var raw = null;
                                try { raw = sessionStorage.getItem('ekcsr:tab:' + scope + ':' + id + ':water'); } catch (e) { return out; }
                                if (!raw) return out;
                                try {
                                    JSON.parse(raw).forEach(function (r) {
                                        if (r[1] !== 'text') return;
                                        var m = /^water\[(.+)\]$/.exec(r[0]);
                                        if (m && String(r[2]).trim() !== '') out[m[1]] = r[2];
                                    });
                                } catch (e) { /* a stale stash is not a crash */ }
                                return out;
                            }

                            function paintCalc() {
                                if (!window.ekcsrWaterCalc) return;
                                var read = function (slug) {
                                    var el = panel.querySelector('[data-wq-row] [data-param="' + slug + '"]');
                                    return el && el.value.trim() !== '' ? parseFloat(el.value) : null;
                                };
                                var b = benchValues();
                                var benchNum = function (slug) {
                                    var v = b[slug];
                                    return v === undefined ? null : parseFloat(v);
                                };
                                /* the CW return temperature is a SYSTEMS-tab figure,
                                   and both indices read it. It is not on this page,
                                   so the tab stash of the grid is the other source —
                                   the server-rendered value is the last resort. */
                                var readReturnTemp = function () {
                                    var v = panel.querySelector('[data-wq-bench]');
                                    var scope = new URLSearchParams(location.search).get('draft') || 'new';
                                    var own = v ? v.getAttribute('data-own') : null;
                                    try {
                                        var raw = sessionStorage.getItem('ekcsr:tab:' + scope + ':' + own + ':systems');
                                        if (raw) {
                                            var hit = JSON.parse(raw).filter(function (r) {
                                                return /\[return_cw_temperature\]$/.test(r[0]) && String(r[2]).trim() !== '';
                                            })[0];
                                            if (hit) return parseFloat(hit[2]);
                                        }
                                    } catch (e) { /* fall through */ }
                                    var d = v ? v.getAttribute('data-ret') : null;
                                    return d !== null && d !== '' ? parseFloat(d) : null;
                                };

                                var out = window.ekcsrWaterCalc({
                                    ownEc: read('electrical_conductivity_s_cm'),
                                    ownSi: read('silica_mg_sio2_l'),
                                    ownCa: read('ca_hardness_mg_caco3_i'),
                                    benchEc: benchNum('electrical_conductivity_s_cm'),
                                    benchSi: benchNum('silica_mg_sio2_l'),
                                    benchCa: benchNum('ca_hardness_mg_caco3_i'),
                                    alkalinity: read('m_alkalinity_mg_caco3_i'),
                                    ph: read('ph_at_25_c'),
                                    returnTemp: readReturnTemp(),
                                });
                                Object.keys(out).forEach(function (k) {
                                    var el = calcIn[k];
                                    if (!el) return;
                                    var v = out[k];
                                    el.value = (v === null || !isFinite(v))
                                        ? ''
                                        : String(Math.round(v * 100) / 100);
                                });
                            }
                            window.__ekcsrPaintWaterCalc = paintCalc;

                            /* paint on arrival: the stash that just refilled these
                               inputs is newer than whatever the server printed */
                            paintCalc();
                            document.addEventListener('ekcsr:stash-restored', paintCalc);

                            panel.addEventListener('input', function (e) {
                                var inp = e.target;
                                if (inp.matches('[data-param]')) paintCalc();
                                if (!inp.matches('[data-param]')) return;
                                var tr = inp.closest('tr');
                                if (!tr || tr.classList.contains('is-calc')) return;
                                var cell = tr.querySelector('[data-wq-status]');
                                if (!cell) return;
                                var tds = tr.children;
                                var lo = tds[2].textContent.trim(), hi = tds[3].textContent.trim();
                                var st = statusFor(inp.value, lo === '—' ? null : parseFloat(lo), hi === '—' ? null : parseFloat(hi));
                                cell.innerHTML = '<span class="status-dot ' + st[0] + '"><i></i>' + st[1] + '</span>';
                            });

                            /* Include off = "not tested this visit": the box is
                               unreadable and the value leaves the report, which
                               is exactly what the tick means (mockup:3496) */
                            panel.addEventListener('change', function (e) {
                                var box = e.target;
                                if (!box.matches('[data-wq-inc]')) return;
                                var tr = box.closest('tr');
                                var off = !box.checked;   // ON = in the report
                                tr.classList.toggle('is-excluded', off);
                                var inp = tr.querySelector('[data-param]');
                                if (inp) inp.disabled = off;
                                var sw = box.closest('.inc-switch');
                                if (sw) sw.classList.toggle('is-off', off);
                                var tx = sw && sw.querySelector('.tx');
                                if (tx) tx.textContent = off ? 'Not tested' : 'In report';
                            });

                            /* the two-column picker, as the mockup draws it: a
                               clicked column keeps the popover open so hour then
                               minute can both be picked in one go (3266-3420) */
                            var wrap = panel.querySelector('.ctx-time-wrap');
                            if (wrap) {
                                var pop = wrap.querySelector('.tp-pop');
                                var inH = pop.querySelector('.tp-in-h');
                                var inM = pop.querySelector('.tp-in-m');
                                var timeBox = wrap.querySelector('.ctx-time');
                                var PAD = function (n) { return (n < 10 ? '0' : '') + n; };

                                var sync = function () {
                                    var cur = /^\d{2}:\d{2}$/.test(timeBox.value) ? timeBox.value : (timeBox.value || '');
                                    var hh = cur.slice(0, 2), mm = cur.slice(3, 5);
                                    inH.value = hh; inM.value = mm;
                                    /* a typed minute off the 5-step grid still has
                                       to mark something, so the nearest step is it */
                                    var mi = parseInt(mm, 10), best = 1e9, near = null;
                                    pop.querySelectorAll('[data-m]').forEach(function (b) {
                                        var d = Math.abs(parseInt(b.dataset.m, 10) - (isNaN(mi) ? 0 : mi));
                                        if (d < best) { best = d; near = b.dataset.m; }
                                    });
                                    pop.querySelectorAll('[data-h]').forEach(function (b) {
                                        b.setAttribute('aria-selected', b.dataset.h === hh ? 'true' : 'false');
                                    });
                                    pop.querySelectorAll('[data-m]').forEach(function (b) {
                                        b.setAttribute('aria-selected', b.dataset.m === near ? 'true' : 'false');
                                    });
                                };
                                var commit = function () {
                                    var h = Math.min(23, Math.max(0, parseInt(inH.value.replace(/\D/g, ''), 10) || 0));
                                    var m = Math.min(59, Math.max(0, parseInt(inM.value.replace(/\D/g, ''), 10) || 0));
                                    timeBox.value = PAD(h) + ':' + PAD(m);
                                    inH.value = PAD(h); inM.value = PAD(m);
                                };
                                var open = function () {
                                    pop.classList.add('on');
                                    wrap.setAttribute('aria-expanded', 'true');
                                    sync();
                                };
                                var close = function () {
                                    pop.classList.remove('on');
                                    wrap.setAttribute('aria-expanded', 'false');
                                    commit();
                                };

                                wrap.addEventListener('click', function (e) {
                                    e.stopPropagation();
                                    if (pop.contains(e.target)) return;
                                    if (!pop.classList.contains('on')) open();
                                    if (e.target === timeBox) timeBox.focus();
                                });
                                wrap.addEventListener('keydown', function (e) {
                                    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); }
                                    if (e.key === 'Escape') close();
                                });
                                /* commit on blur or Enter only: committing per
                                   keystroke zeroes a half-typed `05` to `00:05` */
                                [inH, inM].forEach(function (i) { i.addEventListener('blur', commit); });
                                pop.addEventListener('click', function (e) {
                                    var b = e.target.closest('[data-h],[data-m]');
                                    if (!b) return;
                                    e.stopPropagation();
                                    var cur = (/^\d{2}:\d{2}$/.test(timeBox.value) ? timeBox.value : '00:00').split(':');
                                    timeBox.value = (b.dataset.h || cur[0]) + ':' + (b.dataset.m || cur[1]);
                                    sync();
                                });
                                document.addEventListener('click', function (e) {
                                    if (!pop.classList.contains('on')) return;
                                    if (e.target.closest && e.target.closest('.ctx-time-wrap')) return;
                                    close();
                                });
                            }

                            /* HH:MM only. A native `type=time` opens a ~260px
                               spinner that lands on the table below it — this
                               box is 5 characters and stays typable (mockup:3268). */
                            var t = panel.querySelector('.ctx-time');
                            if (t) {
                                t.addEventListener('blur', function () {
                                    var raw = t.value.replace(/[^\d:.]/g, ''), h = null, mi = 0, m;
                                    if (/^\d{3,4}$/.test(raw)) {
                                        var s = raw.length === 3 ? '0' + raw : raw;
                                        h = parseInt(s.slice(0, 2), 10); mi = parseInt(s.slice(2), 10);
                                    } else if ((m = /^(\d{1,2})[:.](\d{0,2})$/.exec(raw))) {
                                        h = parseInt(m[1], 10); mi = parseInt(m[2] || '0', 10);
                                    } else if ((m = /^(\d{1,2})$/.exec(raw))) {
                                        h = parseInt(m[1], 10);
                                    }
                                    if (h != null && isFinite(h)) {
                                        h = Math.min(23, Math.max(0, h)); mi = Math.min(59, Math.max(0, mi || 0));
                                        t.value = (h < 10 ? '0' : '') + h + ':' + (mi < 10 ? '0' : '') + mi;
                                    } else if (!raw) {
                                        t.value = '';
                                    }
                                });
                            }
                        });
                    </script>
                @endif
            </section>
        @else
            <section class="tab-panel">
                <div class="panel-head">
                    <div>
                        <h3>{{ collect($tabs)->firstWhere('key', $tab)['label'] }}</h3>
                        <p>This section is part of the report editor and is being built now.</p>
                    </div>
                </div>
                <div class="pending-panel">
                    <x-icon name="hammer" />
                    <span>
                        <b>Not built yet.</b>
                        {{ $pending[$tab] ?? '' }}
                        Nothing is stored for this section until it lands;
                        <b>Submit for approval</b> stays disabled.
                    </span>
                </div>
            </section>
        @endif

        <div class="acts">
            <button type="button" class="btn btn-primary" disabled
                    title="Every section has to work before a report can be submitted">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13"></path><path d="m12 5 7 7-7 7"></path></svg>
                Submit for approval
            </button>
            {{-- Save draft stays OFF until the Reports page exists (user:
                 "3 tombol di bawah itu nanti dulu aja, termasuk save draft —
                 save draft masuknya ke page laporan"). A draft is meant to be
                 listed, opened by its author, and submitted from there, so a
                 button here that writes a row nobody can find is a dead end.
                 The forms still post (the tab bar no longer submits them), so
                 wiring the button back is one attribute, not a rebuild. --}}
            <button type="submit" form=""
                    class="btn btn-ghost" disabled
                    title="Saving opens with the Reports page">
                Save draft
            </button>
            <button type="button" class="btn btn-ghost" disabled
                    title="Preview lands with the print page">
                Preview
            </button>
            {{-- mockup new-report.html:1387,5498 — the note under the buttons
                 says when this draft was last written, not which door was
                 taken: "Saved at 14:32 — still a draft". "New report · no
                 parent report" is the door-picker's own line and only fits a
                 report that has never been saved. --}}
            <span class="save" id="saveNote"
                  @if ($door !== 'copy' && $draft?->updated_at) data-saved-at="{{ $draft->updated_at->toIso8601String() }}" @endif
            ><span class="dot"></span>{{ $door === 'copy'
                ? 'Copy source selected'
                : ($draft?->updated_at
                    ? 'Saved at '.$draft->updated_at->format('H:i').' — still a draft'
                    : 'New report · no parent report') }}</span>
        </div>
    </div>
    @endif
</div>

{{-- Typed values survive a tab switch without a save.
     The reader leaves Systems for Water and comes back; the page is a fresh
     GET, so without this the grid they filled is re-rendered from the database
     and their typing is gone. Nothing is written here — a draft is saved when
     the reader presses Save draft, and not before (user, 29 Dec 2026).

     `sessionStorage`, not a GET query: a report grid is pages of values, and a
     URL that carried them is one bookmark away from someone else's edit. The
     key is draft + tab, so two drafts never share a stash and closing the tab
     clears it. --}}
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var nav = document.querySelector('[data-report-tabs]');
        if (!nav) return;

        /* Draft + tab + the system the panel is showing.
           The system MUST be in the key for the Water tab: its inputs are named
           `water[ca_hardness_mg_caco3_i]` for every system, with no id anywhere
           in the name, so a stash keyed only by tab poured cooling tower A's
           readings into the make-up stream the moment the capsule was switched
           (measured 29 Dec 2026, user screenshot: 123 / 233 / 1233 appeared in
           Make-up water). The Systems grid names do carry the id
           (`ops[50][…]`), but the same key serves both tabs, so it is read the
           same way for each.
           Read from the panel's own hidden `system` field, not from the URL: a
           page opened without `?system=` defaults to the first system, and
           keying on the URL then filed its typing under `-` while the next page
           — whose tab link now carries the id — looked under `50`. That was the
           empty grid. Measured 29 Dec 2026. */
        var draftScope = new URLSearchParams(location.search).get('draft') || 'new';
        var keyOf = function (tab, form) {
            var sys = form && form.querySelector('input[name="system"]');
            return 'ekcsr:tab:' + draftScope + ':' + (sys ? sys.value : '-') + ':' + tab;
        };

        /* Only the fields a person can type into. A checkbox keeps its checked
           state, everything else its value; a hidden field is server state and
           is not the reader's to restore. */
        /* A checkbox here is many-in-one-name (`water_notest[]` is one per
           parameter, `ops_inc[...]` one per row), so the VALUE has to travel
           with it: restoring by name alone ticked all ten Include switches
           after one tab switch. Both states are kept — an unticked box is a
           decision the reader made and must survive too. */
        function snapshot(form) {
            var out = [];
            form.querySelectorAll('input[name], textarea[name], select[name]').forEach(function (el) {
                if (el.type === 'hidden') return;
                if (el.tagName === 'SELECT' && el.multiple) {
                    out.push([el.name, 'select-multiple', out.length + ':' + el.name,
                        [].filter.call(el.options, function (o) { return o.selected; })
                          .map(function (o) { return o.value; }).join('\u0001')]);
                    return;
                }
                if (el.type === 'checkbox' || el.type === 'radio') {
                    out.push([el.name, el.type, el.value, el.checked ? '1' : '0']);
                    return;
                }
                out.push([el.name, el.type, el.value]);
            });
            return out;
        }

        /* One stash row, one element — matched by name AND value for the boxes
           that share a name, so ticking `silica` cannot tick the other nine. */
        function restore(form, rows) {
            if (!form || !rows) return;
            rows.forEach(function (r) {
                var els = [].slice.call(form.querySelectorAll('[name="' + CSS.escape(r[0]) + '"]'));
                if (!els.length) return;

                if (r[1] === 'select-multiple') {
                    var picked = String(r[3] || '').split('\u0001');
                    [].forEach.call(els[0].options, function (o) { o.selected = picked.indexOf(o.value) > -1; });
                    return;
                }
                if (r[1] === 'checkbox' || r[1] === 'radio') {
                    els.forEach(function (el) {
                        if (el.type === r[1] && el.value === r[2]) el.checked = r[3] === '1';
                    });
                    return;
                }
                if (els[0].type !== 'hidden') els[0].value = r[2];
            });

            /* Setting `.checked` does not fire `change`, and every Include switch
               keeps its row in step from a delegated `change` handler (dim the
               row, lock the input, relabel it). Restoring the box without the
               event left the row saying "In report" while its box said the
               opposite — measured 29 Dec 2026. Fire it once per box, bubbling,
               so the handlers that own that sync get the last word. */
            form.querySelectorAll('input[type=checkbox][name]').forEach(function (el) {
                el.dispatchEvent(new Event('change', { bubbles: true }));
            });

            /* The computed rows were printed from the SERVER's numbers, and the
               stash has just put different ones in the inputs. One synthetic
               `input` makes the grid repaint them from what is actually on
               screen — measured 29 Dec 2026: after a tab switch the cell said
               47.41 while its own inputs said 56.9. */
            var firstTyped = form.querySelector('.sl-input, input[type=text]:not([type=hidden])');
            if (firstTyped) {
                firstTyped.dispatchEvent(new Event('input', { bubbles: true }));
            }
            /* the Water tab repaints its own computed rows from a listener of its
               own; a plain event on an element it does not own would miss it */
            document.dispatchEvent(new CustomEvent('ekcsr:stash-restored'));
        }

        /* the tab being left, read from the server-rendered marker rather than
           from `?tab=`: the two agree, but only one of them is there on a POST
           that redirected */
        var current = nav.dataset.tabNow;

        /* General is a GET filter, not a grid: customer, plant and program are
           in the URL, and the server has already decided them. Stashing it
           meant a stale empty `plant` from an earlier click was poured back
           OVER the plant the URL had just chosen — measured 29 Dec 2026:
           `?customer=15&plant=13` came back with the picker empty and the
           program picker disabled, which the user read as "picking the
           program reset everything". Its state lives in the URL; it needs no
           stash. */
        if (current === 'general') {
            try { sessionStorage.removeItem(keyOf('general', null)); } catch (e) { /* ignore */ }
            return;
        }

        var form = document.querySelector('[data-panel="' + current + '"] form');
        if (form) {
            var saved = sessionStorage.getItem(keyOf(current, form));
            if (saved) {
                try { restore(form, JSON.parse(saved)); } catch (e) { /* a stale stash is not a crash */ }
            }
            form.addEventListener('input', function () {
                sessionStorage.setItem(keyOf(current, form), JSON.stringify(snapshot(form)));
            });
            /* A capsule switch leaves the panel and reloads; the reader is not
               going anywhere, so save on the way out too (the click handler
               below covers tab links, which are anchors). */
            Array.prototype.forEach.call(form.querySelectorAll('a[href]'), function (a) {
                a.addEventListener('click', function () {
                    sessionStorage.setItem(keyOf(current, form), JSON.stringify(snapshot(form)));
                });
            });
        }

        nav.querySelectorAll('[data-tab-go]').forEach(function (a) {
            a.addEventListener('click', function () {
                if (form) sessionStorage.setItem(keyOf(current, form), JSON.stringify(snapshot(form)));
            });
        });
    });
</script>

{{-- The `+ Add` picker: a dialog, as in the mockup (`#pickSysDlg`). It sits at
     body level — outside the tab's form — because a `<form>` inside a `<form>`
     is dropped by the browser; the rows inside post through `form="opsForm"`. --}}
@if ($tab === 'systems' && $selected['plant'] && $selected['program'] && $addable->isNotEmpty())
    <div id="pickSysDlg" class="mdlg pickdlg" role="dialog" aria-modal="true" aria-labelledby="pickSysTitle">
        <div class="mbox">
            <div class="mhead">
                <div>
                    <h2 id="pickSysTitle">Add a system to this report</h2>
                    <p class="sub">Only the systems configured on this plant for the program can be added. A make-up system keeps the same grid; its cells are locked.</p>
                </div>
                <button class="mclose" type="button" data-pick-close aria-label="Close">
                    <x-icon name="x" class="h-4 w-4" />
                </button>
            </div>
            <div class="mbody">
                <div class="pick-list">
                    @include('engineer._pick-systems')
                </div>
            </div>
            <div class="mfoot">
                <button class="btn" type="button" data-pick-close>Cancel</button>
            </div>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var dlg = document.getElementById('pickSysDlg');
            if (!dlg) return;
            function open() { dlg.classList.add('on'); var f = dlg.querySelector('.pick-row'); if (f) f.focus(); }
            function close() { dlg.classList.remove('on'); }
            document.addEventListener('click', function (e) {
                if (e.target.closest && e.target.closest('[data-pick-open]')) { e.preventDefault(); open(); return; }
                if (e.target.closest && e.target.closest('[data-pick-close]')) { e.preventDefault(); close(); return; }
                if (e.target === dlg) close();
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && dlg.classList.contains('on')) close();
            });
        });
    </script>
@endif

{{-- The save note is authored in UTC (APP_TIMEZONE) but read by someone in
     their own zone: a draft saved at 06:24 UTC is 13:24 here, and a note that
     disagrees with the wall clock reads as stale. Same fallback as the blade:
     no `data-saved-at` and no clock to correct. --}}
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var note = document.getElementById('saveNote');
        if (!note) return;
        var iso = note.dataset.savedAt;
        if (iso) {
            var t = new Date(iso);
            if (!isNaN(t)) {
                var hh = String(t.getHours()).padStart(2, '0');
                var mm = String(t.getMinutes()).padStart(2, '0');
                note.innerHTML = '';
                var dot = document.createElement('span');
                dot.className = 'dot';
                note.appendChild(dot);
                note.appendChild(document.createTextNode('Saved at ' + hh + ':' + mm + ' — still a draft'));
            }
        }
    });
</script>
@endsection
