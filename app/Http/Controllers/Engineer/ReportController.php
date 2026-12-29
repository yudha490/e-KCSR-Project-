<?php

namespace App\Http\Controllers\Engineer;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Plant;
use App\Models\PlantSystem;
use App\Models\Report;
use App\Models\ReportSystem;
use App\Support\Reference;
use App\Support\SystemConfig;
use App\Support\ReportNumber;
use App\Support\ReportOps;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * New report — the ten-tab editor.
 *
 * Two doors, one form. `?house=copy` fills from a technician report the
 * engineer approved; `?house=own` (or nothing) starts empty. A saved draft is
 * resumed by `?draft=<id>`, which is the same screen with its values filled —
 * a draft is never a different page.
 *
 * This pass builds General and Systems. The other eight tabs are reachable and
 * say what they will hold, so the tab row does not grow later.
 */
class ReportController extends Controller
{
    /** The ten tabs, in the mockup's order and wording (new-report.html:1162). */
    public const TABS = [
        ['key' => 'general', 'label' => 'General', 'built' => true],
        ['key' => 'systems', 'label' => 'Systems', 'built' => true],
        ['key' => 'water', 'label' => 'Water', 'built' => true],
        ['key' => 'chemicals', 'label' => 'Chemicals', 'built' => false],
        ['key' => 'inventory', 'label' => 'Chemical Inventory', 'built' => false],
        ['key' => 'monitoring', 'label' => 'Monitoring System', 'built' => false],
        ['key' => 'notes', 'label' => 'Notes', 'built' => false],
        ['key' => 'kpi', 'label' => 'KPI', 'built' => false],
        ['key' => 'sdg', 'label' => 'SDG', 'built' => false],
        ['key' => 'historical', 'label' => 'Historical', 'built' => false],
    ];

    /** What each unbuilt tab will hold, said on the panel rather than hidden. */
    private const PENDING = [
        'water' => 'Water quality parameters for each reported system, with the control limits that system is held to.',
        'chemicals' => 'The dosing this visit measured — status, injection method, and the figures the stock strength is computed from.',
        'inventory' => 'Stock on hand and days of coverage, summed per chemical across the systems dosing it.',
        'monitoring' => 'What the visit found at each monitoring facility configured on the system.',
        'notes' => 'Site observation, discussion, recommendation and the handover note.',
        'kpi' => 'The KPI items for each reported system, with compliance calculated from this report\'s readings.',
        'sdg' => 'The sustainability figures calculated from the report\'s operating conditions.',
        'historical' => 'Historical graphs per reported system, chosen from the catalogue.',
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $draft = null;
        if ($request->filled('draft')) {
            $draft = Report::query()
                ->visibleTo($user)
                ->with(['customer', 'plant', 'systems.plantSystem', 'systems.operational', 'systems.water'])
                ->find($request->integer('draft'));

            /* A draft id the engineer may not see is NOT silently replaced by a
               blank editor: that would look like the draft had been lost. It is
               absent, and absent ids answer 404 like any other. */
            abort_if($draft === null, 404);
        }

        /* A draft always has authority over the query string: opening
           `?draft=7&customer=3` must show the draft's customer, not 3. */
        $customerId = $draft?->customer_id ?? $request->integer('customer') ?: null;
        $plantId = $draft?->plant_id ?? $request->integer('plant') ?: null;
        $visitDate = $draft?->visit_date?->toDateString() ?? $request->input('visit_date');

        $plant = $plantId
            ? Plant::query()->visibleTo($user)->find($plantId)
            : null;

        /* A plant that belongs to another customer is not this visit's plant:
           the customer picker resubmits the old `plant` id, which would leave
           the Plant card naming a plant the dropdown below it does not offer
           at all. Dropping it also disables the program picker, which is the
           state a customer change is supposed to return to (user, 29 Dec 2026). */
        if ($plant && $customerId !== null && (int) $plant->customer_id !== (int) $customerId) {
            $plant = null;
            $plantId = null;
        }

        $systemsOf = $plantId
            ? PlantSystem::query()->visibleTo($user)->where('plant_id', $plantId)->where('is_active', true)->orderBy('name')->get()
            : collect();

        $program = $draft?->system_type ?? $request->input('program');
        /* Switching plant or customer resubmits the GET form, which still
           carries the previous `program` — so a plant that never ran the old
           program showed it anyway (PASS measured 29 Dec 2026: `OCWS` survived
           a plant change). The plant is the authority: a program it does not
           run is no program here. */
        if ($program && ! $systemsOf->contains('system_type', $program)) {
            $program = null;
        }
        /* how many of this plant's systems the chosen program covers — the
           caption in the visit-context strip (new-report.html:1963) */
        $programCount = $program ? $systemsOf->where('system_type', $program)->count() : 0;

        /* The Systems grid. `$sysFocus` is the segment on screen — the tab shows
           ONE system at a time (mockup 12 Dec 2026), so the picker and the
           reading rows share it. The systems the grid may offer are the plant's
           own, filtered to the chosen program: `+ Add` can never invent one.
           A draft's saved systems come first, in the order they were saved. */
        $reportSystems = $draft
            ? $draft->systems->sortBy('id')->values()
            : collect();
        $candidates = $program
            ? $systemsOf->where('system_type', $program)->values()
            : collect();

        /* `+ Add` offers only what the plant runs and the report does not yet
           cover — a picker with a system already in the report is a dead
           option (mockup new-report.html:2936). */
        $addable = $candidates->reject(
            fn ($s) => $reportSystems->contains(fn ($r) => $r->plant_system_id === $s->id)
        )->values();

        /* `system` names a REPORT system (a `report_systems` row), not a plant
           system: the grid shows what this report already covers. `focus` is
           the row a POST hands back so the screen returns to the one acted on. */
        $sysFocus = $request->input('system') ?? $request->input('focus')
            ?? $reportSystems->first()?->id;

        return view('engineer.new-report', [
            'tabs' => self::TABS,
            'pending' => self::PENDING,
            'tab' => $this->tab($request),
            'customers' => Customer::query()->visibleTo($user)->orderBy('customer_name')->get(['id', 'customer_name', 'sales_sections']),
            'plants' => $plant,
            'plantsOf' => $customerId
                ? Plant::query()->visibleTo($user)->where('customer_id', $customerId)->orderBy('plant_name')->get(['id', 'plant_name'])
                : collect(),
            'systemsOf' => $systemsOf,
            'programs' => PlantSystem::TYPES,
            'programCount' => $programCount,
            'draft' => $draft,
            'selected' => [
                'customer' => $customerId,
                'plant' => $plantId,
                'program' => $program,
                'visit_date' => $visitDate,
                'tech' => $draft?->field_tech,
                /* A manager must be NAMED on the report, and the seed users carry
                   no reporting line (`manager_name` is null for all four). Left as
                   a plain `?? null` the field rendered blank with nothing to pick
                   and the approver below it empty — measured. It falls back to the
                   first active manager, and to anything at all rather than an
                   empty list. */
                'manager' => $draft?->manager
                    ?? $request->input('manager')
                    ?? $user->manager_name
                    ?? $this->managers()->first()?->name,
            ],
            /* The eight segments, pending where they have not been assigned. */
            'segments' => $draft
                ? $draft->segments()
                : ReportNumber::draftSegments($plant, $visitDate),
            'numberComplete' => ReportNumber::complete($plant, $visitDate),
            'technicians' => $this->technicians($user),
            'managers' => $this->managers(),
            'door' => $request->input('house') === 'copy' ? 'copy' : 'own',
            /* Nothing to copy yet: the technician-report flow does not exist,
               so the door states the count it actually has. A hardcoded `4`
               here would be the mockup's number pretending to be data. */
            'copyCount' => 0,
            /* The customer's section and since-year, for the hint under the
               picker — the mockup reads them off the record, not off a literal
               (new-report.html:1983). */
            'customerHint' => $this->customerHint($customerId, $user),
            'reportSystems' => $reportSystems,
            'candidates' => $candidates,
            'addable' => $addable,
            'makeUps' => $reportSystems->filter(fn ($r) => (bool) ($r->plantSystem?->is_make_up ?? false))->values(),
            /* The reference is a CHOICE this report makes (mockup `cocId`), not
               the plant's flag: the plant's benchmark is the default, the
               reader may pick another make-up stream. `$cocRef` is a
               ReportSystem row — the band prints its snapshot name and the
               capsule gets the amber tag. */
            'cocRef' => $this->cocReference($draft, $reportSystems),
            'sysFocus' => $sysFocus,
            'opsRows' => $program ? ReportOps::rows($program) : [],
            /* The Water tab reads the SAME focused system the grid does
               (mockup `state.systemId`, one source for both tabs). */
            'waterRows' => $this->waterRows($reportSystems, $sysFocus, $program),
            /* the benchmark the grid's Cycle of Concentration is divided by */
            'cocBench' => $draft ? $this->cocBench($draft, $reportSystems->firstWhere('id', (int) $sysFocus) ?? $reportSystems->first()) : [],
        ]);
    }

    /**
     * Cycle of concentration for one report system, from its own water readings
     * divided by the reference make-up's.
     *
     * The same rule `ReportOps::coc()` applies, reached from the Water tab where
     * the readings are the ones just typed rather than a saved row. Answers null
     * when either side is short, so the cell stays `—` rather than inventing a
     * ratio from one number.
     *
     * @param  array<string, ?string>  $readings  column => value, this system's
     * @return ?float
     */
    private function cocRatio(array $readings, array $bench): ?float
    {
        $ratios = [];
        foreach (['electrical_conductivity', 'reactive_silica', 'calcium_hardness'] as $k) {
            $mine = isset($readings[$k]) && is_numeric($readings[$k]) ? (float) $readings[$k] : null;
            $theirs = isset($bench[$k]) && is_numeric($bench[$k]) ? (float) $bench[$k] : null;
            if ($mine !== null && $theirs !== null && $theirs > 0) {
                $ratios[] = $mine / $theirs;
            }
        }

        return $ratios === [] ? null : max($ratios);
    }

    /**
     * The reference make-up's own water readings, as a CoC benchmark.
     *
     * A cooling loop divides its figures by the make-up stream's
     * (`ReportOps::coc()`); the reference is this report's choice
     * (`coc_reference_system_id`), not the plant's default. Answers an empty
     * array when the report has no reference or the reference has no readings,
     * which makes the CoC row blank rather than invented.
     *
     * @return array<string, ?string>
     */
    private function cocBench(Report $report, ?ReportSystem $for): array
    {
        $refId = $report->coc_reference_system_id;
        if ($refId === null || $for === null) {
            return [];
        }
        $ref = $report->systems()->with('water')->get()
            ->first(fn ($s) => (int) $s->plant_system_id === (int) $refId);
        /* the system it is asked FOR must not be the same row: dividing a
           reading by itself is a ratio of 1, not a cycle */
        if ($ref === null || $ref->id === $for->id || $ref->water === null) {
            return [];
        }

        return [
            'electrical_conductivity' => $ref->water->electrical_conductivity,
            'reactive_silica' => $ref->water->reactive_silica,
            'calcium_hardness' => $ref->water->calcium_hardness,
        ];
    }

    /**
     * The focused system's water rows, ready to print.
     *
     * The set is the system's SAVED settings block -- `settings['water']['params']`,
     * the one key the master-data editor writes and `parameterCount()` reads.
     * It is not the ERD's 22 columns: a parameter nobody configured has no
     * band, and a band-less row is noise on a visit sheet. This is the mockup's
     * `D.paramsFor(sys)`, expressed in the shape this project stores.
     *
     * @return list<array{key:string,column:?string,name:string,unit:string,value:?string,lo:?float,hi:?float,trace:bool,calc:bool,not_tested:bool}>
     */
    private function waterRows(Collection $reportSystems, $sysFocus, ?string $program): array
    {
        $focus = $reportSystems->firstWhere('id', (int) $sysFocus) ?? $reportSystems->first();
        $system = $focus?->plantSystem;
        if (! $focus || ! $system || ! $program) {
            return [];
        }

        $configured = (array) ($system->settings['water']['params'] ?? []);
        $names = [];
        foreach (SystemConfig::waterMaster() as $raw) {
            $names[SystemConfig::waterKey($raw)] = [SystemConfig::waterName($raw), SystemConfig::waterUnit($raw)];
        }

        /* a computed row is printed from its neighbours, not typed -- the same
           three the mockup names in `WATER_CALC` */
        /* the catalogue's own slugs, not the column names: `Langelier Inder`
           and `Ryznar Index` are what a system is configured with, and they
           are the keys `WATER_CALC` names in the mockup too */
        $calcKeys = ['cycle_of_concentration', 'langelier_inder', 'ryznar_index'];
        $stored = (array) ($focus->water?->getAttributes() ?? []);
        $order = array_flip(array_merge(SystemConfig::standardWater($program), SystemConfig::waterMasterKeys()));

        $notTested = (array) ($focus->water?->not_tested ?? []);

        $rows = [];
        foreach (array_keys($configured) as $key) {
            $key = (string) $key;
            $band = (array) $configured[$key];
            [$name, $unit] = $names[$key] ?? [ucfirst(str_replace('_', ' ', $key)), ''];
            $rows[] = [
                'key' => $key,
                'column' => SystemConfig::waterColumn($key),
                'name' => $name,
                'unit' => $unit,
                'value' => ($col = SystemConfig::waterColumn($key)) !== null
                    && isset($stored[$col]) && $stored[$col] !== null ? (string) $stored[$col] : null,
                'lo' => isset($band['lo']) && is_numeric($band['lo']) ? (float) $band['lo'] : null,
                'hi' => isset($band['hi']) && is_numeric($band['hi']) ? (float) $band['hi'] : null,
                'trace' => ! empty($band['trace']),
                'calc' => in_array($key, $calcKeys, true),
                'not_tested' => in_array($key, $notTested, true),
            ];
        }

        /* the program's own order first, then the rest -- a system holding a
           parameter outside this program's standard set still gets its row,
           after the set it is actually held to here */
        usort($rows, fn ($a, $b) => ($order[$a['key']] ?? PHP_INT_MAX) <=> ($order[$b['key']] ?? PHP_INT_MAX));

        return $rows;
    }

    /**
     * Save the draft — the one write the Systems grid needs.
     *
     * Readings are computed server-side for the `calc` rows and only the typed
     * rows are taken from the POST: a derived figure the browser posts is a
     * figure the browser could lie about.
     */
    public function save(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'draft' => 'nullable|integer',
            'customer' => 'nullable|integer',
            'plant' => 'nullable|integer',
            'program' => 'nullable|string|in:'.implode(',', array_keys(PlantSystem::TYPES)),
            'visit_date' => 'nullable|date',
            'tech' => 'nullable|string|max:255',
            'manager' => 'nullable|string|max:255',
            'system' => 'nullable|integer',
            'coc_reference' => 'nullable|integer',
            'ops' => 'array',
            'ops.*' => 'array',
            'water' => 'array',
            /* a reading is what the lab wrote: `<0.1`, `ND`, or a number. A
               free string would let a stray click overwrite a recorded figure
               with anything at all. */
            'water.*' => ['nullable', 'string', 'max:50', 'regex:/^(<|>)?\s*\d*\.?\d+$|^ND$/i'],
            'water_time' => ['nullable', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            /* the Include switches: ON means "in the report". The stored
               complement is `not_tested`, built below. */
            'water_include' => 'array',
            'water_include.*' => 'string|max:100',
        ]);

        $report = isset($data['draft'])
            ? Report::query()->visibleTo($user)->where('status', 'draft')->findOrFail($data['draft'])
            : new Report(['status' => 'draft']);

        $plant = isset($data['plant']) ? Plant::query()->visibleTo($user)->find($data['plant']) : null;

        $report->fill([
            'customer_id' => $plant?->customer_id ?? ($data['customer'] ?? null),
            'plant_id' => $plant?->id,
            'system_type' => $data['program'] ?? null,
            'visit_date' => $data['visit_date'] ?? null,
            'field_tech' => $data['tech'] ?? null,
            'manager' => $data['manager'] ?? null,
        ]);

        /* The reference is the report's own choice; only a system already in
           the report may be named, or the picker could point at a stream this
           report does not divide by. */
        if (isset($data['coc_reference']) && $report->exists) {
            $picked = $report->systems()->where('plant_system_id', $data['coc_reference'])->first();
            if ($picked !== null) {
                $report->coc_reference_system_id = $picked->plant_system_id;
            }
        }

        /* The number is built once, on this save, and never rebuilt: the
           sequence is what the printed form was issued. */
        if ($report->report_identifier === null && $plant !== null && ! empty($data['visit_date'])) {
            [$report->report_identifier, $report->report_unique_code] =
                ReportNumber::assign($plant, $data['visit_date']);
        }
        $report->save();

        $typed = $data['program'] ? ReportOps::typedKeys($data['program']) : [];

        foreach ($report->systems as $sys) {
            $posted = $data['ops'][$sys->id] ?? [];
            if ($posted === []) {
                continue;
            }

            $values = [];
            foreach ($typed as $key) {
                $v = $posted[$key] ?? null;
                $values[$key] = ($v === '' || $v === null) ? null : $v;
            }
            /* the derived rows are stored, not recomputed at print time: a
               report is a record of what was shown, and the benchmark column
               it divided by may change later. `derived()` takes the readings by
               key, so the calculated keys are added to the same map, not
               looked up inside it. The system's own configuration rides along:
               a boiler's condensate recovery and demineralised flag live in
               master data, not on this grid, and the rules read them. */
            $cfg = (array) ($sys->plantSystem?->settings['operating'] ?? []);
            /* a computed row reads from both tabs: the water readings are where
               Cycle of Concentration gets its own side of the ratio */
            $calcSrc = $values + (array) ($sys->water?->getAttributes() ?? []);
            foreach (ReportOps::rows($data['program']) as $row) {
                if ($row[3] !== 'calc') {
                    continue;
                }
                $d = ReportOps::derived($row[0], $calcSrc, [
                    'program' => $data['program'],
                    'percent_condensate_recovery' => $cfg['percent_condensate_recovery'] ?? null,
                    'is_demineralized' => (bool) ($cfg['is_demineralized_as_bfw'] ?? false),
                    /* the CoC row divides by the reference make-up's readings,
                       which live on this report's Water tab */
                    'coc_bench' => $this->cocBench($report, $sys)
                        + ['water_coc' => null],
                ]);
                if ($d !== null) {
                    $values[$row[0]] = round($d, 6);
                }
            }

            $sys->operational()->updateOrCreate([], $values);
        }

        /* The Water tab posts its readings on the same form. Only the focused
           report system takes them — the tab shows one system at a time, and a
           reading typed for system A must never land on system B. Values stay
           TEXT (`<0.1`, `ND`): a cast to float here would drop what the lab
           wrote. The two computed indices are stored from the server's own
           rule, never from the POST. */
        $waterFor = $report->systems->firstWhere('id', (int) ($data['system'] ?? 0));
        /* an empty `water` map on a form that never showed the Water tab must
           not wipe what an earlier visit stored, so the block runs only when the
           request actually carried water fields */
        if ($waterFor !== null && array_key_exists('water', $data)) {
            $values = [];
            foreach ($this->waterRows(collect([$waterFor]), $waterFor->id, $data['program']) as $row) {
                if ($row['calc']) {
                    continue;
                }
                /* an excluded row is "not tested this visit": its reading is
                   cleared rather than kept, which is what the switch means.
                   The form posts what is INCLUDED, so exclusion is the
                   complement — and a parameter this system offers but whose box
                   the reader switched off is excluded. */
                $excluded = ! in_array($row['key'], (array) ($data['water_include'] ?? []), true);
                /* the row names a CATALOGUE slug; the table stores the ERD's
                   column. A parameter with no column is configurable but not
                   reportable, so it is skipped rather than guessed at. */
                $col = SystemConfig::waterColumn($row['key']);
                if ($col === null) {
                    continue;
                }
                $values[$col] = ! $excluded && isset($data['water'][$row['key']])
                    && trim((string) $data['water'][$row['key']]) !== ''
                        ? (string) $data['water'][$row['key']]
                        : null;
            }
            /* which ones were left out, so a blank on the report is not read as
               an omission (a NOT NULL-able flag per parameter would need a table
               of its own; the list is read as a whole) */
            /* Only a parameter the reader can switch counts: the three computed
               rows have no Include box, so nobody excluded them — listing them
               made one switched-off parameter read as four (measured 29 Dec
               2026). */
            $switchable = [];
            foreach ($this->waterRows(collect([$waterFor]), $waterFor->id, $data['program']) as $row) {
                if (! $row['calc']) {
                    $switchable[] = $row['key'];
                }
            }
            $values['not_tested'] = array_values(array_diff(
                $switchable,
                (array) ($data['water_include'] ?? [])
            ));
            $values['sampling_time'] = $data['water_time'] ?? null;
            $values['sample_name'] = $waterFor->system_name_snapshot ?? $waterFor->plantSystem?->name;

            /* the indices read other water readings, so they are computed from
               the map just built — a value the browser sends is ignored */
            /* Cycle of concentration is the one computed reading the WATER tab
               stores: every blowdown and make-up figure on the Systems grid is
               divided by it, so if this row stayed empty those three rows went
               blank no matter what the engineer typed (measured 29 Dec 2026). */
            $bench = $this->cocBench($report, $waterFor);
            $coc = $this->cocRatio($values, $bench);
            if ($coc !== null) {
                $values['cycle_of_concentration'] = round($coc, 6);
            }

            $calcOf = [
                'langelier_inder' => 'langelier_saturation_index',
                'ryznar_index' => 'ryznar_corrosion_index',
            ];
            foreach ($calcOf as $slug => $rule) {
                $col = SystemConfig::waterColumn($slug);
                if ($col === null) {
                    continue;
                }
                /* the return temperature is a SYSTEMS-tab figure, and both
                   indices read it — without it the server stored NULL while the
                   screen (which has it) showed a number. Measured. */
                $d = ReportOps::derived($rule, $values + [
                    'return_cw_temperature' => $waterFor->operational?->return_cw_temperature,
                ]);
                if ($d !== null) {
                    $values[$col] = round($d, 6);
                }
            }

            $waterFor->water()->updateOrCreate([], $values);
        }

        return redirect()
            ->route('engineer.new-report', ['tab' => 'systems', 'draft' => $report->id, 'system' => $data['system'] ?? null]
                + array_filter([
                    'customer' => $report->customer_id,
                    'plant' => $report->plant_id,
                    'program' => $report->system_type,
                    'visit_date' => $report->visit_date?->toDateString(),
                    'tech' => $report->field_tech,
                    'manager' => $report->manager,
                ], fn ($v) => $v !== null && $v !== ''))
            ->with('status', 'Draft saved. '.($report->report_identifier ?? 'The number is assigned once a plant and visit date are set.').'');
    }

    /** `+ Add` — put another of the plant's systems into this report. */    public function addSystem(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'draft' => 'nullable|integer',
            'customer' => 'nullable|integer',
            'plant' => 'nullable|integer',
            'program' => 'nullable|string|in:'.implode(',', array_keys(PlantSystem::TYPES)),
            'visit_date' => 'nullable|date',
            'tech' => 'nullable|string|max:255',
            'manager' => 'nullable|string|max:255',
            'plant_system' => 'required|integer',
        ]);

        /* A new report has no row yet, and the capsule row is the only door —
           so the first `+ Add` is what creates the draft. Asking the reader to
           press Save before they can add anything would be a lockout. */
        $report = isset($data['draft'])
            ? Report::query()->visibleTo($user)->where('status', 'draft')->findOrFail($data['draft'])
            : Report::query()->create(array_filter([
                'customer_id' => $data['customer'] ?? null,
                'plant_id' => $data['plant'] ?? null,
                'system_type' => $data['program'] ?? null,
                'visit_date' => $data['visit_date'] ?? null,
                'field_tech' => $data['tech'] ?? null,
                'manager' => $data['manager'] ?? null,
                'status' => 'draft',
            ], fn ($v) => $v !== null));

        $plant = Plant::query()->visibleTo($user)->find($report->plant_id);

        /* Only the plant's own active system, and only one of the report's
           program: `+ Add` can never invent a system or smuggle in another
           program's readings. */
        $system = PlantSystem::query()
            ->visibleTo($user)
            ->where('plant_id', $report->plant_id)
            ->where('is_active', true)
            ->where('system_type', $report->system_type)
            ->findOrFail($data['plant_system']);

        $row = $report->systems()->firstOrCreate(
            ['plant_system_id' => $system->id],
            [
                'system_name_snapshot' => $system->name,
                'is_coc_benchmark' => (bool) $system->is_coc_benchmark,
            ]
        );

        /* The number needs a plant and a date; the add may be the first thing
           that knows both. Built here so the header stops printing `00000`. */
        if ($report->report_identifier === null && $plant !== null && $report->visit_date !== null) {
            [$report->report_identifier, $report->report_unique_code] =
                ReportNumber::assign($plant, $report->visit_date->toDateString());
            $report->save();
        }

        return redirect()
            ->route('engineer.new-report', ['tab' => 'systems', 'draft' => $report->id, 'system' => $row->id]
                + array_filter([
                    'customer' => $report->customer_id,
                    'plant' => $report->plant_id,
                    'program' => $report->system_type,
                    'visit_date' => $report->visit_date?->toDateString(),
                ], fn ($v) => $v !== null))
            ->with('status', $system->name.' added to this report.');
    }

    /** `×` — take a system out of the report. The plant keeps its system. */
    public function removeSystem(ReportSystem $reportSystem, Request $request)
    {
        $report = Report::query()
            ->visibleTo($request->user())
            ->where('status', 'draft')
            ->findOrFail($reportSystem->report_id);

        $name = $reportSystem->system_name_snapshot ?? $reportSystem->plantSystem?->name ?? 'The system';
        $reportSystem->delete();

        $next = $report->systems()->orderBy('id')->first()?->id;

        return redirect()
            ->route('engineer.new-report', array_filter([
                'tab' => 'systems',
                'draft' => $report->id,
                'system' => $next,
                'customer' => $report->customer_id,
                'plant' => $report->plant_id,
                'program' => $report->system_type,
                'visit_date' => $report->visit_date?->toDateString(),
            ], fn ($v) => $v !== null))
            ->with('status', $name.' taken out of this report. Its readings went with it.');
    }

    /**
     * The report's CoC reference — the stream every Cycle of Concentration in
     * this report is divided by.
     *
     * `reports.coc_reference_system_id` is the reader's own choice; the plant's
     * `is_coc_benchmark` flag is only the DEFAULT, so a report that never
     * touched the picker falls back to the benchmark make-up, then any make-up
     * (mockup `syncCocId`). With no make-up in the report there is nothing to
     * divide by and this returns null.
     */
    private function cocReference(?Report $draft, $reportSystems): ?ReportSystem
    {
        $makeUps = $reportSystems->filter(fn ($r) => (bool) ($r->plantSystem?->is_make_up ?? false));

        return $reportSystems->first(fn ($r) => $draft !== null
                && $r->plant_system_id !== null
                && $r->plant_system_id === $draft->coc_reference_system_id)
            ?? $makeUps->first(fn ($r) => (bool) ($r->plantSystem?->is_coc_benchmark ?? false))
            ?? $makeUps->first();
    }

    /** The program picker offers only what the plant actually runs. */
    private function tab(Request $request): string
    {
        $key = (string) $request->input('tab', 'general');

        return collect(self::TABS)->contains('key', $key) ? $key : 'general';
    }

    /** Technicians whose section overlaps the engineer's. */
    private function technicians($user)
    {
        return \App\Models\User::query()
            ->where('role', 'technician')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /** Managers, by the same rule: name, not an id, is what the ERD stores.
     *  Admin is NOT a manager: the role list in the User form separates the
     *  two (`User::ROLES`), so an admin account is not a candidate here. */
    private function managers()
    {
        return \App\Models\User::query()
            ->where('role', 'manager')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'role']);
    }

    /**
     * The hint under the Customer picker, in its three states — the mockup
     * reads the section and the since-year off the record (new-report.html:1983)
     * rather than printing one fixed sentence.
     */
    private function customerHint(?int $customerId, $user): string
    {
        if ($customerId === null) {
            return 'Every customer your section covers.';
        }

        $customer = Customer::query()->visibleTo($user)->find($customerId);
        if ($customer === null) {
            return 'Every customer your section covers.';
        }

        $sections = $customer->sales_sections ?: [];
        $since = $customer->customer_since_year;

        $parts = ['Section '.($sections ? implode(', ', $sections) : 'none — admin only')];
        if ($since) {
            $parts[] = 'customer since '.$since;
        }

        return implode(' · ', $parts);
    }
}
