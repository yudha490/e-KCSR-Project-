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
        <nav class="tabbar" aria-label="Report sections">
            @foreach ($tabs as $t)
                <a href="{{ route('engineer.new-report', ['tab' => $t['key']] + $keep) }}"
                   class="{{ $tab === $t['key'] ? 'on' : '' }}"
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
                                                $derived = $isCalc ? \App\Support\ReportOps::derived($key, $vals, [
                                                    'program' => $selected['program'],
                                                    'is_demineralized' => (bool) ($focusSys?->settings['operating']['is_demineralized_as_bfw'] ?? false),
                                                    'percent_condensate_recovery' => $focusSys?->settings['operating']['percent_condensate_recovery'] ?? null,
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

                                    /* a row that is not on THIS program's grid
                                       has no element, so every read guards for
                                       it — an OCWS report has no CIP dates and
                                       querying one threw on every keystroke. */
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
                                        var circ = val(rowOf('estimated_circulation_rate'));
                                        var ret = val(rowOf('return_cw_temperature'));
                                        var sup = val(rowOf('supply_cw_temperature'));
                                        var coc = val(rowOf('cycle_of_concentration'));
                                        var evap = (circ === null || ret === null || sup === null) ? null : circ * (ret - sup) / 580;
                                        var blow = (evap === null || coc === null || coc <= 1) ? null : evap / (coc - 1);
                                        out('windage_loss', circ === null ? null : circ * 5e-4);
                                        out('leakage_rate', circ === null ? null : circ * 5e-4);
                                        out('estimated_evaporation_loss', evap);
                                        out('est_mu_water_rate', (evap === null || blow === null) ? null : evap + blow);
                                        var feed = val(rowOf('boiler_feed_water_rate'));
                                        var steam = val(rowOf('steam_rate'));
                                        var perc = {{ (float) ($focusSys?->settings['operating']['percent_condensate_recovery'] ?? 0) }};
                                        var isBws = {{ $selected['program'] === 'BWS' ? 'true' : 'false' }};
                                        out('condensate_recovery', (steam === null || !perc) ? null : perc / 100 * steam);
                                        out('estimated_total_blowdown', isBws
                                            ? ((feed === null || steam === null) ? null : steam - feed)
                                            : blow);
                                        /* OCWS takes its CoC from the Water tab (server-side);
                                           repainting it here from a grid cell that is not an
                                           input would clear what the page just printed. */
                                        if (isBws) {
                                            out('cycle_of_concentration',
                                                (feed === null || steam === null || feed - steam <= 0) ? null : feed / (feed - steam));
                                        }
                                        var per = val(rowOf('permeate_flow_rate'));
                                        var feedRate = val(rowOf('ro_feed_rate'));
                                        out('recovery_rate', (per === null || !feedRate) ? null : per / feedRate * 100);
                                        var da = raw(rowOf('gadjet_stamp_date')), db = raw(rowOf('last_cip_date'));
                                        out('operation_journey', (da && db) ? Math.abs(new Date(da) - new Date(db)) / 86400000 : null);
                                    }
                                    function rowOf(key) {
                                        return grid.querySelector('[data-key="' + key + '"]');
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
            {{-- Save belongs to the grid's own form: a draft is the readings on
                 screen, so the button that writes them sits with them. --}}
            <button type="submit" form="{{ $tab === 'systems' ? 'opsForm' : '' }}"
                    class="btn btn-ghost"
                    @if ($tab !== 'systems' || ! $selected['plant'] || ! $selected['program']) disabled
                    title="A draft saves from the Systems tab" @endif>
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

{{-- The `+ Add` picker: a dialog, as in the mockup (`#dlgPickSys`). It sits at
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
                    @include('engineer._pick-systems', ['formId' => 'opsForm'])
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
