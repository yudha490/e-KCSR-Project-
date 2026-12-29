<?php

namespace App\Http\Controllers\Engineer;

use App\Http\Controllers\Controller;
use App\Models\ChemicalInventory;
use App\Models\Customer;
use App\Models\Plant;
use App\Models\PlantSystem;
use App\Models\User;
use App\Support\Reference;
use App\Support\SystemConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Master data, ported from mockup/master.html: four entities, one screen, one
 * shared toolbar. Row Edit and View open as a query string (`?edit=3`,
 * `?view=3`) rather than a dialog script, so the panel is server-rendered, the
 * URL is the state, and Back closes it.
 *
 * The system's five-tab editor is `engineer/_system-editor`, a drawer rather
 * than the centred dialog the other three tabs use: five panels of
 * configuration do not fit a box. Its panels read `App\Support\SystemConfig`.
 */
class MasterController extends Controller
{
    private const TABS = ['customers', 'plants', 'systems', 'chemicals'];

    /* The five dropdown catalogues used to be constants here — `UNITS`,
       `BIZ_TYPES`, `INDUSTRIES`, `SECTIONS` — and a fourth lived on
       `PlantSystem::TYPES`. On 27 Dec 2026 they moved into five database tables
       read through `App\Support\Reference`, because the build rule set on
       10 Dec 2026 is that a dropdown's options come from an endpoint, never from
       a literal array. The constants are gone rather than kept as a fallback: a
       second copy of a list is a copy that drifts, and the whole point of the
       move was to have one. `ReferenceSeed` holds the initial values. */

    /**
     * What the filter beside the search box asks, per tab — the question a
     * reader arrives with, not the column the schema files a row by:
     * customers by industry, plants by their owner, systems and chemicals by
     * plant. [label, placeholder, column read]
     */
    private const FILTERS = [
        'customers' => ['Industry', 'All industries', 'industry'],
        'plants' => ['Customer', 'All customers', 'customer_name'],
        'systems' => ['Plant', 'All plants', 'plant_name'],
        'chemicals' => ['Plant', 'All plants', 'plant_name'],
    ];


    public function index(Request $request)
    {
        $tab = (string) $request->query('tab', 'systems');
        if (! in_array($tab, self::TABS, true)) $tab = 'systems';

        $q = trim((string) $request->query('q', ''));
        $filter = trim((string) $request->query('filter', ''));
        $view = $request->integer('view') ?: null;
        $add = $request->boolean('add');
        /* The catalogue is reference data: a name and its unit, nothing a reader
           edits here. `?edit=` on this tab is ignored rather than served, so a
           bookmarked URL cannot open a form the row does not offer. */
        $edit = $tab === 'chemicals' ? null : ($request->integer('edit') ?: null);

        $meta = [
            'customers' => ['subtitle' => 'companies · sales section is required, and unsigned ones are flagged', 'columns' => ['Customer', 'Address', 'City', 'Industry', 'Business', 'Section', 'Since']],
            'plants' => ['subtitle' => 'sites · each plant belongs to one customer and carries its own PIC', 'columns' => ['Plant', 'Customer', 'Location', 'PIC at site', 'Systems']],
            'systems' => ['subtitle' => 'systems · OCWS, CCWS, BWS, RO · a system carries five tabs of configuration and the report reads all of them back', 'columns' => ['System', 'Plant · Customer', 'Type', 'Flags', 'Settings']],
            'chemicals' => ['subtitle' => 'names · the reference list a water system draws from · a name stays New until an approved report writes a figure into it', 'columns' => ['Chemical', 'Treatment program', 'Plants using', 'Status', 'Coverage']],
        ];

        $user = $request->user();

        $counts = [
            'customers' => Customer::visibleTo($user)->count(),
            'plants' => Plant::visibleTo($user)->count(),
            'systems' => PlantSystem::visibleTo($user)->count(),
            /* a name is what the tab lists, not a ledger row — see rows() */
            'chemicals' => ChemicalInventory::distinct()->count('chemical_name'),
        ];

        $record = $edit ? $this->find($tab, $edit, $user) : ($view ? $this->find($tab, $view, $user) : null);

        /* A record outside this account's sections is 404, not an empty dialog:
           the URL is the only way in, and a 404 is what a URL with no record
           behind it answers anyway. */
        abort_if(($edit || $view) && ! $add && $record === null, 404);

        /* The two child lists open IN PLACE, not as a tab jump: the reader is
           asking about THIS row, and leaving the table to answer would lose
           their place (mockup master.html:3282, 3300 — `openSystemsDlg` and
           `openCustomerPlantsDlg`). One query parameter per list, so Back
           closes the panel and the URL says which one is open. */
        $childOf = $request->integer('plants_of') ?: null;
        $systemsOf = $request->integer('systems_of') ?: null;
        $childRows = null;
        $childTitle = null;

        /* The Sales Team block is a roster the SECTION selects, not a list
           somebody types (mockup/master.html:2230-2232, `teamForSection`).
           One entry per section number, read from the people whose own record
           carries that section — so ticking a name here can never email a
           report to somebody the section does not employ. Built once, before
           any panel returns early, so every branch of the dialog gets it. */
        $teamBySection = [];
        \App\Models\User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'sales_sections'])
            ->each(function ($u) use (&$teamBySection) {
                foreach ((array) ($u->sales_sections ?? []) as $sec) {
                    $sec = (string) $sec;
                    if ($sec === '') continue;
                    $teamBySection[$sec][] = ['id' => $u->id, 'name' => $u->name, 'email' => $u->email];
                }
            });

        /* the roster blocks follow the same section rule as the rows: a
           scoped account only carries the people whose section it holds */
        if (! $user->seesAllSections()) {
            $teamBySection = array_intersect_key($teamBySection, array_flip($user->visibleSectionIds()));
        }

        if ($tab === 'customers' && $childOf) {
            /* `view_plant` inside the popup: one plant, read-only — the mockup's
               `openPlantViewDlg` (master.html:2699), reached by the View button
               on a row of this panel. It carries the street, the phone and the
               contacts, none of which the customer popup's row prints. */
            $viewPlant = $request->integer('view_plant') ?: null;
            if ($viewPlant) {
                $plant = Plant::visibleTo($user)->with('customer:id,customer_name')->findOrFail($viewPlant);
                $childRows = $plant->contactRows();
                $where = collect([$plant->settings['city'] ?? null, $plant->settings['province'] ?? null])
                    ->filter()->implode(', ');
                $childTitle = [$plant->plant_name, 'View only. Nothing here can be changed — open Edit on the same row to change this plant.'];
                $plantRecord = [
                    'customer' => $plant->customer?->customer_name,
                    'address' => $plant->plant_address,
                    'where' => $where,
                    'phone' => $plant->plant_phone_no,
                    'email' => $plant->plant_email,
                ];

                return view('engineer.master', [
                    'tab' => $tab, 'q' => $q, 'filter' => $filter,
                    'rows' => $this->rows($tab, $q, $filter, $user),
                    'filterLabel' => self::FILTERS[$tab][0],
                    'filterPlaceholder' => self::FILTERS[$tab][1],
                    'filterOptions' => $this->filterOptions($tab, $user),
                    'counts' => $counts, 'record' => null, 'mode' => null,
                    'subtitle' => $counts[$tab] . ' ' . $meta[$tab]['subtitle'],
                    'columns' => $meta[$tab]['columns'],
                    'recordTitle' => null, 'recordSubtitle' => null,
                    'customers' => Customer::visibleTo($user)->orderBy('customer_name')
                        ->get(['id', 'customer_name', 'hq_address', 'province', 'city']),
                    'plants' => Plant::visibleTo($user)->orderBy('plant_name')->get(['id', 'plant_name', 'customer_id']),
                    'systemTypes' => Reference::options('programs'), 'units' => Reference::values('units'),
                    'fields' => self::fields($tab),
                    'teamBySection' => $teamBySection,
                    'childRows' => $childRows, 'childTitle' => $childTitle,
                    /* back to the customer's plant LIST, not out of the popup:
                       the View panel was opened from that list, so Close means
                       "the list I came from". */
                    'childBack' => route('engineer.master', array_filter([
                        'tab' => $tab, 'q' => $q ?: null, 'filter' => $filter ?: null,
                        'plants_of' => $childOf,
                    ])),
                    'childPanel' => route('engineer.master', array_filter([
                        'tab' => $tab, 'q' => $q ?: null, 'filter' => $filter ?: null,
                        'plants_of' => $childOf,
                    ])),
                    'plantRecord' => $plantRecord,
                    'childView' => 'plant',
                ]);
            }

            $owner = Customer::visibleTo($user)->withCount('systems')->findOrFail($childOf);
            $childRows = Plant::visibleTo($user)->withCount('systems')
                ->where('customer_id', $owner->id)
                ->orderBy('plant_name')->get();
            $childTitle = ['Plants', $owner->customer_name . ' — ' . (
                $childRows->count()
                    ? $childRows->count() . ' ' . Str::plural('plant', $childRows->count()) . ' under this customer.'
                    : 'No plant under this customer yet.'
            )];
        }

        if ($tab === 'plants' && $systemsOf) {
            $owner = Plant::visibleTo($user)->with('customer:id,customer_name')->findOrFail($systemsOf);
            $childRows = $owner->systems()->orderBy('name')->get();
            $childTitle = ['Systems', $owner->plant_name
                . ($owner->customer ? ' · ' . $owner->customer->customer_name : '')
                . ' — ' . ($childRows->count()
                    ? $childRows->count() . ' ' . Str::plural('system', $childRows->count()) . ' configured at this site.'
                    : 'No system configured at this site yet.')];
        }

        /* Add opens the same dialog on an empty record, so the form is written
           once: the only difference is the method and the button's word. */
        if ($add) {
            $record = match ($tab) {
                'customers' => new Customer(['sales_sections' => []]),
                'plants' => new Plant,
                'systems' => new PlantSystem(['is_active' => true]),
                'chemicals' => new ChemicalInventory(['unit' => 'kg']),
            };
        }

        /* A tab/search/filter/page change asks this same URL for the SAME panel
           it already shows. Answering with the whole document would re-send the
           rail, the topbar and the font chain to replace a table — that reload
           is the white frame between tabs. When the request says it already has
           the shell, send only `.mstack` and let panel.js swap it in place.
           Headers from a browser extension or a crafted request can only ever
           choose WHICH of two renderings of the same authorisation-checked data
           they get, so this needs no extra guard. */
        if ($request->header('X-Panel') === '1') {
            return response()->view('engineer._master-panel', [
                'tab' => $tab, 'q' => $q, 'filter' => $filter,
                'rows' => $this->rows($tab, $q, $filter, $user),
                'filterLabel' => self::FILTERS[$tab][0],
                'filterPlaceholder' => self::FILTERS[$tab][1],
                'filterOptions' => $this->filterOptions($tab, $user),
                'counts' => $counts,
                'subtitle' => $counts[$tab] . ' ' . $meta[$tab]['subtitle'],
                'columns' => $meta[$tab]['columns'],
            ]);
        }

        return view('engineer.master', [
            'tab' => $tab,
            'q' => $q,
            'filter' => $filter,
            'rows' => $this->rows($tab, $q, $filter, $user),
            'filterLabel' => self::FILTERS[$tab][0],
            'filterPlaceholder' => self::FILTERS[$tab][1],
            'filterOptions' => $this->filterOptions($tab, $user),
            'counts' => $counts,
            'record' => $record,
            'childRows' => $childRows,
            'childTitle' => $childTitle,
            /* TWO addresses, because the panel needs both and they are not the
               same thing:
                 · `childPanel` keeps `plants_of` / `systems_of` — it is the
                   panel's own address, and a plant row appends `view_plant` to
                   it. Without the parameter the controller renders no panel.
                 · `childBack` is the way OUT — the table, not the popup. It
                   carried `plants_of` too at first, so the Close button
                   re-opened the very panel it was closing. */
            'childPanel' => $base = route('engineer.master', array_filter([
                'tab' => $tab, 'q' => $q ?: null, 'filter' => $filter ?: null,
                'plants_of' => $childOf, 'systems_of' => $systemsOf,
            ])),
            'childBack' => $base = route('engineer.master', array_filter([
                'tab' => $tab, 'q' => $q ?: null, 'filter' => $filter ?: null,
            ])),
            'plantRecord' => null,
            'childView' => null,
            'mode' => $add ? 'add' : ($edit ? 'edit' : ($view ? 'view' : null)),
            'subtitle' => $counts[$tab] . ' ' . $meta[$tab]['subtitle'],
            'columns' => $meta[$tab]['columns'],
            'recordTitle' => $record && ! $add ? $this->label($tab, $record) : 'Add ' . rtrim($tab, 's'),
            'recordSubtitle' => $add
                ? 'A new record joins this list as soon as it is saved.'
                : ($edit
                    ? 'Changes apply to every report that names this record.'
                    : ($tab === 'chemicals'
                        /* the panel is the plants dosing this name, so its subtitle is
                           the count — one system, or several, at one plant or many.
                           Every number is read off the ledger, never written down. */
                        ? $this->ledgerSubtitle($record)
                        : 'View only. Open Edit on the same row to change it.')),
            /* The address columns travel with the picker because Add Plant's
               autofill switch copies them (mockup/master.html:2535); a query
               that selects only the name leaves every box blank, which is what
               the switch would then "fill" — measured, all three copies empty. */
            'customers' => Customer::visibleTo($user)->orderBy('customer_name')
                ->get(['id', 'customer_name', 'hq_address', 'province', 'city']),
            'plants' => Plant::visibleTo($user)->orderBy('plant_name')->get(['id', 'plant_name', 'customer_id']),
            'teamBySection' => $teamBySection,
            'systemTypes' => Reference::options('programs'),
            'units' => Reference::values('units'),
            'fields' => self::fields($tab),
            /* The chemical picker on a system's dosing set is the catalogue, and
               the catalogue is FILED BY TREATMENT PROGRAM — a name offered under
               OCWS is not the same list as the one under BWS. Handing every set
               all 376 names is what let a BWS system be dosed with a cooling-
               water product in the first place.
               `ChemicalCatalogue::byProgram()` keeps the API/DB as the source of
               names and uses the catalogue's own four lists to decide which
               program a name belongs to; a name the catalogue does not carry is
               filed under every program so it can never become unselectable. */
            'chemicalsByProgram' => \App\Support\ChemicalCatalogue::byProgram(
                ChemicalInventory::query()
                    ->distinct()->orderBy('chemical_name')->pluck('chemical_name')->all()
            ),
        ]);
    }

    /**
     * One field list per entity, used by BOTH the View panel and the Edit form,
     * so a label can never differ between what is read and what is edited.
     * A field is [column, label, kind, required?, colspan?, options?, hint?].
     */
    public static function fields(string $tab): array
    {
        return match ($tab) {
            'customers' => [
                /* Block order follows the mockup's CUSTOMER_SPEC
                   (master.html:2369, opened at 2390): Customer · Commercial,
                   the two groups the live Add Customer prints. The `section`
                   below is the mockup's own block marker — a field that starts
                   a new group opens it, so a list of fields carries the layout
                   instead of a second table saying where each one goes. */
                ['customer_name', 'Customer name', 'text', true, 'col-span-2', null, 'section:Customer', 'PT Example Company'],
                ['hq_address', 'HQ address', 'text', true, 'col-span-2', null, null, 'Street, city, province'],
                ['province', 'Province', 'text', true, '', null, null, 'Banten'],
                ['city', 'City', 'text', true, '', null, null, 'Anyer'],
                ['hq_phone_no', 'HQ phone', 'text', true, '', null, null, '+62 21 123456'],
                ['tax_no', 'Tax number', 'text', false, '', null, null, '01.234.567.8-901.000'],
                ['customer_since_year', 'Customer since', 'year', false, '', null, 'section:Commercial', null],
                ['business_type', 'Business type', 'select', true, '', Reference::values('business_types')],
                ['industry', 'Industry', 'select', true, '', Reference::values('industries')],
                /* ONE section, not a list. The mockup is explicit
                   (master.html:1281): the record form's picker is a single
                   select, so a cell of tags would promise a list the form
                   cannot save. The column stays the same JSON list — a settled
                   record is read as "the list with nought or one entry" — so
                   nothing in the database has to be reshaped for this. */
                ['sales_sections', 'Sales section', 'section', true, '', null,
                    'Without a section only an admin can see the customer.', null],
                ['brief_info', 'Brief info', 'textarea', false, 'col-span-2',
                    null, null, 'Short description of the customer'],
            ],
            /* Matches the live Add Plant (mockup/master.html:2506, read off
               ekcsr.com/plants/new): Customer · Plant name · address · province
               · city are all required, because the report header prints the
               site's address and a plant without one is a report that cannot
               be finished. Province and city have no column of their own —
               they live in `settings`, which is exactly where this tab's
               Location cell already reads them from. */
            'plants' => [
                ['customer_id', 'Customer', 'customer', true, 'col-span-2'],
                ['plant_name', 'Plant name', 'text', true, 'col-span-2', null, null, 'Example Plant'],
                /* The switch belongs to the boxes it fills, so it sits above
                   them: read top-down, "copies this from the customer" comes
                   before the values it would write. */
                ['autofill', 'Autofill address, province, and city from customer', 'autofill', false, 'col-span-2',
                    null, 'Pick a customer first — the address is copied from that record.', null],
                ['plant_address', 'Plant address', 'text', true, 'col-span-2', null, null, 'Street'],
                ['province', 'Province', 'text', true, '', null, null, 'Banten'],
                ['city', 'City', 'text', true, '', null, null, 'Cilegon'],
                ['plant_phone_no', 'Plant phone number', 'text', false, '', null, null, '+62 21 123456'],
                ['plant_email', 'Plant email', 'email'],
                /* The report's banner: a picture chosen once per site, drawn on
                   the PDF (mockup PLANT_SPEC master.html:2522-2523; "kind:'file',
                   full:true" appears before the PICs block). It lives in
                   `settings.banner_path` rather than a column — see payload(). */
                ['banner_image', 'Promotional banner image', 'file', false, 'col-span-2',
                    null, 'Stored on the plant record. The preview page is still a static sheet, so it does not draw this yet.', null],
            ],
            'systems' => [
                ['plant_id', 'Plant', 'plant', true],
                ['name', 'System name', 'text', true],
                ['system_type', 'Treatment program', 'type', true],
                ['is_active', 'Active', 'check'],
                ['is_make_up', 'Make-up / boiler feed / permeate system', 'check'],
                ['is_coc_benchmark', 'COC benchmark', 'check'],
            ],
            /* A chemical is CATALOGUE — a name, the unit it is counted in, and
               the programs whose pickers offer it. Nothing here is per-plant, so
               the tab has no Edit: the mockup gives the row "View plants" and
               "Delete" only, and Add is how a name joins the list. The program
               is therefore asked once, on Add, and read on View. */
            'chemicals' => [
                ['chemical_name', 'Chemical name', 'chem', true, '', null, null, 'Example 2100'],
                /* Unit sits in the middle, programs on the right — the chip row
                   needs the most width and wraps to two lines, so it gets the
                   last column (user, 28 Dec 2026: "treatment di paling kanan").
                   The mockup's order was name · program · unit, but its program
                   is one select; ours is a chip set. */
                ['unit', 'Unit', 'unit', true],
                /* A CHIP SET, not the mockup's single `kind:'program'` select:
                   five names sit in two or three pickers (NaOH-48% is in OCWS,
                   BWS and RO), so a single choice would file a name under one
                   program and hide it from the others — the tab's Treatment
                   program column and the record itself would then disagree. */
                ['programs', 'Treatment programs', 'programs', true, '',
                    null, 'Pick every program that uses this chemical.'],
            ],
        };
    }

    /**
     * Delete a record. A chemical NAME is what its row is — the catalogue folds
     * every plant's inventory row for it into one line — so deleting the line
     * deletes the name everywhere it is held, which is what the mockup does.
     * The rest cascade through their foreign keys.
     */
    public function destroy(Request $request, string $entity, int $id)
    {
        $user = $request->user();

        $model = match ($entity) {
            'customers' => Customer::visibleTo($user)->findOrFail($id),
            'plants' => Plant::visibleTo($user)->findOrFail($id),
            'systems' => PlantSystem::visibleTo($user)->findOrFail($id),
            'chemicals' => ChemicalInventory::findOrFail($id),
            default => abort(404),
        };

        $label = $this->label($entity, $model);

        $entity === 'chemicals'
            ? ChemicalInventory::where('chemical_name', $label)->delete()
            : $model->delete();

        return redirect()
            ->route('engineer.master', ['tab' => $entity])
            ->with('status', 'Deleted: ' . $label . '.');
    }

    /**
     * The View plants panel's subtitle is a COUNTED sentence, as the mockup's is:
     * "3 systems dose this chemical at 2 plants." Every figure comes off the
     * ledger, so the sentence cannot disagree with the table under it.
     */
    private function ledgerSubtitle(?ChemicalInventory $record): string
    {
        $rows = collect($record?->ledger)->filter(fn ($r) => $r->plant_id);
        if ($rows->isEmpty()) {
            return 'No plant doses this chemical yet — it is in the catalogue, waiting to be configured on a system.';
        }
        $systems = $rows->count();
        $plants = $rows->pluck('plant_id')->unique()->count();

        return $systems . ($systems === 1 ? ' system doses' : ' systems dose') . ' this chemical at '
            . $plants . ($plants === 1 ? ' plant.' : ' plants.')
            . ' Each keeps its own figures; a report writes them and this tab only reads them.';
    }

    private function label(string $tab, $record): string
    {
        return match ($tab) {
            'customers' => $record->customer_name,
            'plants' => $record->plant_name,
            'systems' => $record->name,
            'chemicals' => $record->chemical_name,
        };
    }

    /**
     * Add a record. A chemical name joins the catalogue as ONE plantless row —
     * registered, nothing dosing it — which is exactly the state the row calls
     * "New". Inventing a stock figure here would put a number in front of the
     * engineer that no system produced.
     */
    public function store(Request $request, string $entity)
    {
        $data = $this->payload($request, $entity, null);

        /* The child lists are not columns of the parent: they arrive on the same
           POST and are written after it, because a contact needs the customer's
           id. Pulled OUT of `$data` first so `create()` never sees a key the
           table cannot hold. A PLANT has no child lists of its own — its PICs
           are the customer's, read through the customer it belongs to. */
        $children = in_array($entity, ['customers', 'plants'], true)
            ? $this->pullChildren($data, $entity) : null;

        $record = match ($entity) {
            'customers' => Customer::create($data),
            'plants' => Plant::create($data),
            'systems' => PlantSystem::create($data),
            'chemicals' => null,
            default => abort(404),
        };

        if ($entity === 'chemicals') {
            $this->addChemicalName($data);
        } elseif ($children !== null) {
            $this->syncChildren($record, $children);
        }

        $label = $data['customer_name'] ?? $data['plant_name'] ?? $data['name'] ?? $data['chemical_name'];

        return redirect()
            ->route('engineer.master', ['tab' => $entity])
            ->with('status', 'Added: ' . $label . '.');
    }

    /**
     * Lift the child lists off the validated payload.
     *
     * They are a REPLACE, never a diff: a contact, a roster entry and a custom
     * field have no meaning outside the record they hang off, so the form always
     * posts the whole list it shows. A row with nothing in it is the empty row
     * a reader never filled, not a record — it is dropped here rather than
     * stored as a blank name in the address book.
     *
     * A PLANT carries PICs and nothing else; a CUSTOMER carries all three.
     */
    private function pullChildren(array &$data, string $entity): array
    {
        $pics = collect((array) ($data['pics'] ?? []))
            ->map(fn ($r) => [
                'name' => trim((string) ($r['name'] ?? '')),
                'email' => trim((string) ($r['email'] ?? '')) ?: null,
                'title' => trim((string) ($r['title'] ?? '')) ?: null,
                'department_name' => trim((string) ($r['department_name'] ?? '')) ?: null,
                'phone_number' => trim((string) ($r['phone_number'] ?? '')) ?: null,
                'is_primary' => ! empty($r['is_primary']),
            ])
            ->filter(fn ($r) => $r['name'] !== '')
            ->values();

        /* ONE primary at a time: a second tick is not "both", it is a record
           with two answers to "who do I call". The first ticked row wins. */
        $seenPrimary = false;
        $pics = $pics->map(function ($r) use (&$seenPrimary) {
            if ($r['is_primary'] && ! $seenPrimary) { $seenPrimary = true; return $r; }
            $r['is_primary'] = false;
            return $r;
        });
        if ($pics->isNotEmpty() && ! $pics->contains('is_primary', true)) {
            $first = $pics->shift(); $first['is_primary'] = true; $pics->prepend($first);
        }

        /* A plant's contacts post under the same `pics[i][…]` names the customer
           form uses; the roster and the extra fields belong to the customer. */
        if ($entity === 'plants') {
            unset($data['pics']);
            return ['pics' => $pics, 'roster' => collect()];
        }

        /* The roster is a set of TICKED PEOPLE, not typed text: the form posts
           one id per ticked row, and the three columns beside it are a copy of
           what the person record already says. Read from `users` here so the
           copy can never drift from the name the login actually has. A row with
           no id (or an id nobody carries) is dropped — the same way an
           untouched row is. */
        $roster = collect((array) ($data['roster'] ?? []))
            ->map(fn ($r) => (int) ($r['user_id'] ?? 0))
            ->filter()
            ->unique()
            ->values();

        $people = $roster->isEmpty()
            ? collect()
            : \App\Models\User::whereIn('id', $roster)->get(['id', 'name', 'email'])
                ->keyBy('id');

        $roster = $roster->map(fn ($id) => $people->get($id))
            ->filter()
            ->map(fn ($u) => [
                'user_id' => $u->id,
                'name' => $u->name,
                'position' => null,
                'email' => $u->email,
                'phone' => null,
            ])
            ->values();

        unset($data['pics'], $data['roster'], $data['custom']);
        $data['custom_fields'] = $data['custom_fields'] ?? [];

        return ['pics' => $pics, 'roster' => $roster];
    }

    /** Write a record's child lists, replacing what was there. */
    private function syncChildren(\Illuminate\Database\Eloquent\Model $record, array $children): void
    {
        if ($record instanceof Plant) {
            /* A plant edited here now owns a real list, so the flat columns that
               used to hold its one contact are cleared: leaving them set would
               let the Plants table print a name the engineer had just deleted
               from the list (see Plant::contactRows()). */
            $record->pics()->delete();
            foreach ($children['pics'] as $row) {
                $record->pics()->create($row);
            }
            $record->forceFill([
                'customer_pic_name' => null,
                'pic_title' => null,
                'pic_department' => null,
                'pic_contact_no' => null,
            ])->save();

            return;
        }

        $record->pics()->delete();
        foreach ($children['pics'] as $row) {
            $record->pics()->create($row);
        }

        $record->salesTeams()->delete();
        foreach ($children['roster'] as $row) {
            $record->salesTeams()->create($row);
        }
    }


    /** A name already in the list is not a second row — the catalogue is a set. */
    private function addChemicalName(array $data): string
    {
        $name = $data['chemical_name'];

        if (! ChemicalInventory::where('chemical_name', $name)->exists()) {
            ChemicalInventory::create([
                'chemical_name' => $name,
                'unit' => $data['unit'],
                'programs' => array_values($data['programs']),
            ]);
        }

        return $name;
    }

    public function update(Request $request, string $entity, int $id)
    {
        $user = $request->user();

        $model = match ($entity) {
            'customers' => Customer::visibleTo($user)->findOrFail($id),
            'plants' => Plant::visibleTo($user)->findOrFail($id),
            'systems' => PlantSystem::visibleTo($user)->findOrFail($id),
            'chemicals' => ChemicalInventory::findOrFail($id),
            default => abort(404),
        };

        $data = $this->payload($request, $entity, $id, $model->settings ?? []);

        /* Same split as store(): the child lists leave `$data` before `update()`
           touches the table, and are written after it. */
        $children = in_array($entity, ['customers', 'plants'], true)
            ? $this->pullChildren($data, $entity) : null;

        /* The tab lists a NAME once but the ledger holds it once per plant, so an
           edit rewrites the unit everywhere the name is carried. The name is the
           catalogue's and is not retyped; the per-plant readings (stock, pump,
           status) arrive through an approved report, not this screen. */
        if ($entity === 'chemicals') {
            ChemicalInventory::where('chemical_name', $model->chemical_name)
                ->update([
                    'unit' => $data['unit'],
                    'programs' => json_encode(array_values($data['programs'])),
                ]);
        } else {
            $model->update($data);
            if ($children !== null) $this->syncChildren($model, $children);
        }

        $label = $data['customer_name'] ?? $data['plant_name'] ?? $data['name'] ?? $data['chemical_name'];

        return redirect()
            ->route('engineer.master', ['tab' => $entity])
            ->with('status', 'Changes saved: ' . $label . '.');
    }

    /** The choices the filter offers: the values the rows themselves carry. */
    private function filterOptions(string $tab, User $user): array
    {
        return match ($tab) {
            'customers' => Customer::visibleTo($user)->whereNotNull('industry')->distinct()
                ->orderBy('industry')->pluck('industry')->all(),
            'plants' => Customer::visibleTo($user)->orderBy('customer_name')->pluck('customer_name')->all(),
            'systems', 'chemicals' => Plant::visibleTo($user)->orderBy('plant_name')->pluck('plant_name')->all(),
        };
    }


    /**
     * Query a page link carries: the list state ONLY. `withQueryString()`
     * copied `add`/`edit`/`view`/`plants_of`/`systems_of`/`view_plant` into
     * every page URL too, so clicking page 2 re-opened the popup the reader
     * had already left.
     */
    private function sticky(): array
    {
        return array_intersect_key((array) request()->query(), array_flip(['tab', 'q', 'filter']));
    }

    /** @return \Illuminate\Contracts\Pagination\LengthAwarePaginator */
    private function rows(string $tab, string $q, string $filter, User $user)
    {
        return match ($tab) {
            'customers' => Customer::visibleTo($user)
                ->withCount(['plants', 'systems'])
                ->when($q !== '', fn ($w) => $w->where('customer_name', 'like', "%{$q}%"))
                ->when($filter !== '', fn ($w) => $w->where('industry', $filter))
                ->orderBy('customer_name')->paginate(20)->appends($this->sticky()),

            'plants' => Plant::visibleTo($user)
                ->with('customer:id,customer_name')->withCount('systems')
                ->when($q !== '', fn ($w) => $w->where('plant_name', 'like', "%{$q}%"))
                ->when($filter !== '', fn ($w) => $w->whereHas('customer', fn ($c) => $c->where('customer_name', $filter)))
                ->orderBy('plant_name')->paginate(20)->appends($this->sticky()),

            'systems' => PlantSystem::visibleTo($user)
                ->with('plant.customer:id,customer_name')
                ->when($q !== '', fn ($w) => $w->where('name', 'like', "%{$q}%"))
                ->when($filter !== '', fn ($w) => $w->whereHas('plant', fn ($p) => $p->where('plant_name', $filter)))
                ->orderBy('name')->paginate(20)->appends($this->sticky()),

            /* One row per NAME, not per ledger: the tab is the reference list a
               system draws from, and two plants dosing KURITA S-206 is one name
               with two plants, not two names.
               `rows_with_a_reading` answers the "New" question in SQL: a name is
               New until something has written a number into it. A plant assigned
               but no report submitted yet still reads all zeros, and that is New
               too — the same rule the mockup's `chemRow()` applies.
               `tightest_days` is the mockup's Coverage: the SMALLEST positive
               `strength` across the plants holding the name, never an average —
               a mean would hide the site about to run dry behind five
               comfortable ones. NULL means nothing holds it.
               `abnormal` counts the plants outside range, so Status can answer
               "Normal" or "N Abnormal" rather than picking one row's word. */
            /* The catalogue is reference data with no section of its own, so
               every NAME is listed; the figures beside a name only count the
               plants this account can read (FR-06). `min(id)` therefore stays
               on the row the catalogue picked, not on a hidden ledger row. */
            'chemicals' => (function () use ($q, $filter, $user) {
                $ids = Plant::visibleTo($user)->pluck('id')->all();
                $in = $ids ? implode(',', array_map('intval', $ids)) : '0';
                $vis = "plant_id in ($in)";

                return ChemicalInventory::query()
                    ->selectRaw("min(id) as id, chemical_name,
                             min(unit) as unit,
                             min(programs) as programs,
                             count(distinct case when $vis then plant_id end) as plants_using,
                             min(case when $vis and coalesce(strength, 0) > 0 then strength end) as tightest_days,
                             count(distinct case when $vis and coalesce(strength, 0) > 0 and strength < 3 then plant_id end) as low_stock,
                             sum(case when $vis and status = ? then 1 else 0 end) as abnormal,
                             sum(case when $vis and (coalesce(current_stock,0) <> 0
                                        or coalesce(strength,0) <> 0)
                                      then 1 else 0 end) as rows_with_a_reading", ['Abnormal'])
                    ->when($q !== '', fn ($w) => $w->where('chemical_name', 'like', "%{$q}%"))
                    ->when($filter !== '', fn ($w) => $w->whereExists(
                        fn ($sub) => $sub->selectRaw('1')->from('plants')->join('chemical_inventories as ci', 'ci.plant_id', '=', 'plants.id')
                            ->whereColumn('ci.chemical_name', 'chemical_inventories.chemical_name')
                            ->where('plants.plant_name', $filter)
                            ->whereIn('plants.customer_id', Customer::visibleTo($user)->select('id'))
                    ))
                    ->groupBy('chemical_name')
                    ->orderBy('chemical_name')
                    ->paginate(25)
                    ->appends($this->sticky());
            })(),
        };
    }

    private function find(string $tab, int $id, User $user)
    {
        return match ($tab) {
            'customers' => Customer::visibleTo($user)->withCount('plants')->find($id),
            'plants' => Plant::visibleTo($user)->with('customer')->withCount('systems')->find($id),
            'systems' => PlantSystem::visibleTo($user)->with('plant.customer')->find($id),
            /* the NAME is the catalogue's, not a section's: every role lists
               all of them, so the record itself is not scoped — only the
               plants beside it are (FR-06). */
            'chemicals' => tap(
                ChemicalInventory::with(['plant:id,plant_name', 'system:id,name,system_type'])->find($id),
                function (?ChemicalInventory $row) use ($user) {
                    if (! $row) return;
                    /* the ledger is the PLANTS that dose the name — a catalogue row
                       with no plant is the name itself, not a plant using it, and
                       counting it here made "Plants using (1)" for a name nobody
                       buys yet. Read once and handed to the view as a plain
                       collection rather than a second relation. */
                    $row->ledger = ChemicalInventory::visibleTo($user)
                        ->with(['plant:id,plant_name', 'system:id,name,system_type'])
                        ->where('chemical_name', $row->chemical_name)
                        ->whereNotNull('plant_id')
                        ->orderBy('plant_id')->get();
                }
            ),
        };
    }

    /**
     * $current is the record's settings as saved, so a form that renders only
     * some of the blocks merges into them instead of erasing the rest.
     */
    private function payload(Request $request, string $entity, ?int $id, ?array $current = null): array
    {
        $rules = match ($entity) {
            'customers' => [
                'customer_name' => ['required', 'string', 'max:255'],
                'hq_address' => ['nullable', 'string', 'max:255'],
                'hq_phone_no' => ['nullable', 'string', 'max:40'],
                'city' => ['nullable', 'string', 'max:120'],
                'province' => ['nullable', 'string', 'max:120'],
                /* The column exists and the form asks for it, so it has to be
                   ruled: `validate()` returns ONLY the keys a rule names, and a
                   tax number typed in the box was dropped on the floor before
                   the save. */
                'tax_no' => ['nullable', 'string', 'max:40'],
                'industry' => ['nullable', Rule::in(Reference::values('industries'))],
                'business_type' => ['nullable', Rule::in(Reference::values('business_types'))],
                'customer_since_year' => ['nullable', 'integer', 'min:1900', 'max:2100'],
                /* ONE section, and only from the catalogue the picker offers.
                   `in:` is what stops a hand-made request filing a customer
                   under a section no screen can show. REQUIRED, because the
                   section is what makes the customer visible to non-admins —
                   the mockup states the consequence in the field's own note
                   (master.html:2383). `No section` therefore survives only as
                   a flag on records written before this rule. */
                'sales_sections' => ['required', Rule::in(Reference::values('sections'))],
                'brief_info' => ['nullable', 'string', 'max:1000'],
                /* The three child blocks the record form repeats. Ruled as
                   arrays because the controller REBUILDS each list on save — a
                   contact, a roster entry and a custom field have no meaning
                   outside the record they hang off, so an edit is a replace,
                   not a diff. `pics.*.name` is the only required one: a row with
                   no name is a blank row the reader never filled. */
                'pics' => ['nullable', 'array'],
                'pics.*.name' => ['nullable', 'string', 'max:255'],
                /* The mockup marks four boxes required and Title alone
                   optional (master.html:2117-2136: name, email, contact
                   number and department each carry `.rq`). Stated as
                   `required_with` rather than `required` because an untouched
                   row is dropped by pullChildren() and must not fail a save
                   the reader never asked for — but a row that HAS a name is a
                   contact, and a contact with no way to reach them is not. */
                'pics.*.email' => ['nullable', 'required_with:pics.*.name', 'email', 'max:254'],
                'pics.*.title' => ['nullable', 'string', 'max:255'],
                'pics.*.department_name' => ['nullable', 'required_with:pics.*.name', 'string', 'max:255'],
                'pics.*.phone_number' => ['nullable', 'required_with:pics.*.name', 'string', 'max:50'],
                'pics.*.is_primary' => ['nullable'],
                'roster' => ['nullable', 'array'],
                /* The roster is TICKED, not typed: every row names a person the
                   chosen sales section already carries, so what the form posts
                   is their id. `name`/`position`/`email` survive in the rules
                   because the table keeps them as a copy — a roster entry can
                   name somebody who never signs in — but the form no longer
                   draws a box for any of the three. */
                'roster.*.user_id' => ['nullable', 'integer', 'exists:users,id'],
                'roster.*.name' => ['nullable', 'string', 'max:255'],
                'roster.*.position' => ['nullable', 'string', 'max:255'],
                'roster.*.email' => ['nullable', 'email', 'max:254'],
                'roster.*.phone' => ['nullable', 'string', 'max:50'],
                'custom' => ['nullable', 'array'],
                'custom.*.field' => ['nullable', 'string', 'max:255'],
                'custom.*.value' => ['nullable', 'string', 'max:1000'],
            ],
            'plants' => [
                'customer_id' => ['required', Rule::in(
                    Customer::visibleTo($request->user())->pluck('id')->all()
                )],
                'plant_name' => ['required', 'string', 'max:255'],
                'plant_address' => ['required', 'string', 'max:255'],
                'plant_phone_no' => ['nullable', 'string', 'max:40'],
                'plant_email' => ['nullable', 'email', 'max:255'],
                /* The promotional banner: an image, kept on the public disk and
                   named in `settings.banner_path` (no column — see payload()). */
                'banner_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
                /* `settings` keys, not columns: `migrate` has no province/city on
                   `plants`, and the tab's Location cell reads them straight out
                   of the JSON block. Ruled here so `validate()` — which returns
                   ONLY the keys a rule names — lets them through to the save. */
                'province' => ['required', 'string', 'max:120'],
                'city' => ['required', 'string', 'max:120'],
                /* A plant's contacts are a LIST, not four columns: mockup's plant
                   drawer gives PICs the same row model the customer drawer has
                   (master.html:2501-2505, `picSection`), and a site names more
                   than one person it is reached through. */
                'pics' => ['nullable', 'array'],
                'pics.*.name' => ['nullable', 'string', 'max:255'],
                /* same four required boxes as the customer's list — the mockup
                   draws one PIC dialog for both records (master.html:2117) */
                'pics.*.email' => ['nullable', 'required_with:pics.*.name', 'email', 'max:254'],
                'pics.*.title' => ['nullable', 'string', 'max:255'],
                'pics.*.department_name' => ['nullable', 'required_with:pics.*.name', 'string', 'max:255'],
                'pics.*.phone_number' => ['nullable', 'required_with:pics.*.name', 'string', 'max:50'],
                'pics.*.is_primary' => ['nullable'],
            ],
            'systems' => [
                'plant_id' => ['required', Rule::in(
                    Plant::visibleTo($request->user())->pluck('id')->all()
                )],
                'system_type' => ['required', Rule::in(Reference::values('programs'))],
                'name' => ['required', 'string', 'max:255'],
                'is_active' => ['boolean'],
                'is_make_up' => ['boolean'],
                'is_coc_benchmark' => ['boolean'],

                /* ── the five tabs ────────────────────────────────────────────
                   Every one is optional at the schema level: a make-up system
                   has no operating figures and no chemicals at all, so a rule
                   that demanded them would make the tab unreachable for it.
                   The required ones are checked per program in
                   requiredOperating() below, where the program is known. */
                'tab_active' => ['nullable', 'string', Rule::in(array_keys(SystemConfig::TABS))],
                'operating' => ['nullable', 'array'],
                /* NOT `operating.* => numeric`. Only the FIGURES are numbers:
                   `forced_blowdown_setting` is a `<select>` ("Continuous"), and
                   the eight HEX / chiller names are free text. A blanket numeric
                   rule made those unsavable — measured: posting
                   `forced_blowdown_setting=Continuous` answered "The
                   operating.forced_blowdown_setting field must be a number."
                   The kinds live in SystemConfig::operating(), so the rule is
                   built from it: a figure must be numeric, a word must not be. */
                'operating.*' => ['nullable'],
                'water' => ['nullable', 'array'],
                'water.params' => ['nullable', 'array'],
                /* `on` and `trace` are the tick boxes, and they need naming
                   EXPLICITLY: validate() returns only keys a rule names, so a
                   rule on `.lo` / `.hi` alone drops the tick that says the
                   parameter applies at all. Measured — `on` disappeared and the
                   whole parameter was then skipped by settingsPayload(). */
                'water.params.*.on' => ['nullable'],
                'water.params.*.lo' => ['nullable', 'numeric'],
                'water.params.*.hi' => ['nullable', 'numeric'],
                'water.params.*.trace' => ['nullable'],
                /* No `water.extra` rules: the Water tab offers only the 46
                   catalogued parameters, exactly as the mockup's paintWater()
                   does. Accepting a made-up name here would let a crafted POST
                   store a parameter no report formula reads. */
                /* A KPI is a figure OR a picked word ("1x/month"), so the rule
                   cannot be plain `numeric`; `max:64` keeps a paragraph out of
                   a column that is meant to hold a reading or a pick. */
                'kpi' => ['nullable', 'array'],
                'kpi.*' => ['nullable', 'max:64'],
                'chem_sets' => ['nullable', 'array'],
                'chem_sets.*.name' => ['nullable', 'string', 'max:255'],
                'chem_sets.*.method' => ['nullable', Rule::in(SystemConfig::INJECTION_METHODS)],
                /* ── the rest of a dosing set ─────────────────────────────────
                   `validate()` returns ONLY the keys a rule names. Naming just
                   `name` and `method` meant the other eleven — frequency,
                   injection ON, dosage, pump / tank capacity, gravity,
                   concentration, level, stock, strength — were validated away
                   BEFORE settingsPayload() ever saw them, so the Chemical tab
                   silently saved a name and a method and dropped everything the
                   reader typed. Measured: 11 of 13 fields lost.

                   The figures are `double precision` in the production
                   `chemical_inventories`; frequency is a picked word. */
                'chem_sets.*.freq' => ['nullable', 'string', 'max:60'],
                'chem_sets.*.on' => ['nullable', 'numeric'],
                'chem_sets.*.dosage' => ['nullable', 'numeric'],
                'chem_sets.*.pump' => ['nullable', 'numeric'],
                'chem_sets.*.tank' => ['nullable', 'numeric'],
                'chem_sets.*.grav' => ['nullable', 'numeric'],
                'chem_sets.*.conc' => ['nullable', 'numeric'],
                'chem_sets.*.level' => ['nullable', 'numeric'],
                'chem_sets.*.stock' => ['nullable', 'numeric'],
                'chem_sets.*.chemstock' => ['nullable', 'numeric'],
                'chem_sets.*.strength' => ['nullable', 'numeric'],
                'monitoring_units' => ['nullable', 'array'],
                'monitoring_units.*' => ['string'],
            ],
            'chemicals' => [
                'chemical_name' => ['required', 'string', 'max:255'],
                /* a picker, not free text: "kgs", "Kg" and "kilogram" are the
                   same quantity spelled three ways in the column a stock figure
                   is read from. The list is the production one (_data.js
                   CHEM_UNITS), so New Report writes the same spelling. */
                'unit' => ['required', Rule::in(Reference::values('units'))],
                /* ONE NAME CAN SIT IN SEVERAL PICKERS. NaOH-48% is offered by the
                   cooling, boiler and RO lists, so a single program column made
                   the other two look unsupported. A list, checked against the
                   programs that exist; the tab still derives the display from
                   the catalogue, so this is the record's own answer. */
                'programs' => ['required', 'array', 'min:1'],
                'programs.*' => [Rule::in(Reference::values('programs'))],
            ],
        };

        /* The figures on the Operating tab must arrive as numbers, and the
           words (a picked blowdown setting, a HEX name) must not be forced
           through `numeric`. The kinds are already declared per program in
           SystemConfig::operating(), so the rule is DERIVED rather than
           guessed — a blanket `operating.* => numeric` rejected every select
           and text field on that tab. */
        if ($entity === 'systems') {
            $program = (string) ($request->input('system_type') ?? '');
            $isMakeUp = (bool) $request->input('is_make_up');

            /* ── required fields, enforced HERE ───────────────────────────
               `requiredOperating()` and `chemicalRequired()` existed only to
               draw the red asterisk: no caller on the save path, so Save
               accepted a blank circulation rate on an open tower and a nameless
               dosing set. The mockup refuses both (master.html:4084-4087 and
               4093-4105), and its refusal is NARROWER than its own stars:
                 • operating  — skipped entirely on a make-up system;
                 • chemical   — only for BWS and RO. An OCWS/CCWS set is stored
                   with whatever it holds even though its fields are starred;
                   the star is the form's rule, the refusal is the save path's.
               Both exceptions are the mockup's, copied rather than invented. */
            /* Only judge a tab the submission actually CARRIES. A form that
               never rendered `operating` says nothing about it, and refusing it
               would make a partial edit impossible — while a form that DID
               render it always posts the key, blank values included, so the
               required check still fires where it should. Measured: a POST that
               omitted `operating` was refused with "Please complete required
               field: Circulation rate." for a tab it never sent. */
            $ops = (array) ($request->input('operating') ?? []);
            $hasOps = $request->has('operating');
            if ($hasOps && ! $isMakeUp) {
                foreach (SystemConfig::requiredOperating($program) as $k) {
                    $v = $ops[$k] ?? null;
                    if ($v === null || $v === '' || $v === []) {
                        $label = self::operatingLabel($program, $k);
                        throw ValidationException::withMessages([
                            'operating.' . $k => "Please complete required field: {$label}.",
                        ]);
                    }
                }
            }

            if ($request->has('chem_sets') && ! $isMakeUp && in_array($program, ['BWS', 'RO'], true)) {
                foreach ((array) ($request->input('chem_sets') ?? []) as $i => $row) {
                    if (blank($row['name'] ?? null)) continue;
                    $method = (string) ($row['method'] ?? '');
                    foreach (SystemConfig::chemicalFields() as $f) {
                        $key = $f[0];
                        if (! SystemConfig::chemicalRequired($key, $method)) continue;
                        $v = $row[$key] ?? null;
                        if ($v === null || $v === '') {
                            throw ValidationException::withMessages([
                                "chem_sets.$i.$key" => 'Please complete required chemical field in Set '
                                    . ($i + 1) . ': ' . $f[1] . '.',
                            ]);
                        }
                    }
                }
            }

            foreach (SystemConfig::operating($program) as $fields) {
                foreach ($fields as $f) {
                    $kind = $f[3] ?? 'num';
                    $rules['operating.' . $f[0]] = $kind === 'num'
                        ? ['nullable', 'numeric']
                        : ['nullable'];
                }
            }
        }

        $data = $request->validate($rules);

        /* ONE section per customer. The column is a JSON list and stays one —
           a settled record is simply the list with nought or one entry — so
           nothing in the database is reshaped for this. Reading the old
           comma-separated text is kept for the rows that still carry it. */
        if ($entity === 'customers') {
            $sect = trim((string) ($data['sales_sections'] ?? ''));
            $first = trim(explode(',', $sect)[0] ?? '');
            $data['sales_sections'] = $first === '' ? [] : [$first];

            /* The three child lists travel on the same POST but are not columns
               of `customers`, so they leave `$data` here and are written by
               syncChildren() once the parent has an id. A custom field with no
               name AND no value is a row the reader never filled — dropped, the
               same way an untouched chemical set is. */
            $data['custom_fields'] = collect((array) ($data['custom'] ?? []))
                ->map(fn ($r) => [
                    'field' => trim((string) ($r['field'] ?? '')),
                    'value' => trim((string) ($r['value'] ?? '')),
                ])
                ->filter(fn ($r) => $r['field'] !== '' || $r['value'] !== '')
                ->values()->all();
        }

        /* Province and city are `settings`, not columns, and MERGED rather than
           replaced: the water-system seeder and the report already write into
           the same JSON block, so a wholesale write would erase whatever this
           form does not render. `array_replace` over the current block keeps
           those keys and rewrites the two this form owns. */
        if ($entity === 'plants') {
            $current = is_array($current) ? $current : [];

            /* The banner is a FILE, so it cannot travel through `validate()`:
               the rule only says it is a usable image, the path is what the
               record keeps. Stored on the public disk and named in `settings`,
               where the report reads it — a column would need a migration for
               one optional picture per site. */
            if ($request->hasFile('banner_image')) {
                $current['banner_path'] = $request->file('banner_image')
                    ->store('plant-banners', 'public');
            }

            $data['settings'] = array_replace($current, [
                'province' => $data['province'] ?? null,
                'city' => $data['city'] ?? null,
            ]);
            unset($data['province'], $data['city'], $data['autofill'], $data['banner_image']);
        }

        /* An unchecked box posts nothing at all, so a missing key means false —
           without this a ticked flag could never be unticked. */
        if ($entity === 'systems') {
            foreach (['is_active', 'is_make_up', 'is_coc_benchmark'] as $flag) {
                $data[$flag] = (bool) ($data[$flag] ?? false);
            }

            /* The five tabs are the system's configuration, and they live in
               `settings` rather than in thirty columns: a closed loop has no
               tower figures and a boiler has no HEX, so a column per field would
               be mostly null. One JSON block per tab keeps the shape the report
               reads back, and the blank values are dropped so a saved system
               does not claim a figure nobody entered.

               MERGED, never replaced: the seeder and the Water tab both write
               here, and `water_quality` is the key `parameterCount()` and the
               report already read. A wholesale write would erase a block this
               form does not render.

               A make-up system keeps none of the dosed-loop tabs: the drawer does
               not render them, but a crafted POST could, and the honest answer
               to "what does this permeate line dose" is nothing. */
            $payload = self::settingsPayload($data);
            $kept = $data['is_make_up']
                ? array_intersect_key($payload, array_flip(SystemConfig::MAKE_UP_TABS))
                : $payload;

            $current = is_array($current) ? $current : [];
            /* REPLACE what this submission CARRIES; keep only what it does not.
               A recursive merge cannot express removal: untick a water
               parameter and settingsPayload drops the row, but the merge puts
               the stored row straight back — so an Edit could never un-tick
               anything, and a dosing set removed with × came back on the next
               save. Measured: untick `turbidity_ftu`, save, reload, still
               ticked. `array_replace` keeps the keys this form did not post
               (a partial edit, a seeder block) and rewrites the ones it did. */
            if ($data['is_make_up']) {
                /* switching a system to make-up must not leave the dosed-loop
                   blocks behind: they are not in MAKE_UP_TABS, so a replace
                   would never touch them */
                unset($current['operating'], $current['chemical_information']);
            }
            $data['settings'] = array_replace($current, $kept);
            unset($data['tab_active'], $data['operating'], $data['water'], $data['kpi'], $data['chem_sets']);

            $data['monitoring_units'] = array_values(array_intersect(
                (array) ($data['monitoring_units'] ?? []),
                /* the catalogue for this program — a unit from another program's
                   list is not offered here, so accepting it would store a facility
                   the plant cannot have */
                SystemConfig::monitoringUnits((string) ($data['system_type'] ?? ''))
            ));
        }

        return $data;
    }

    /**
     * The printed name of an operating field, so a refusal says "Please complete
     * required field: Circulation rate." rather than naming a column. Read from
     * the same table the tab renders, so the two can never drift.
     */
    private static function operatingLabel(string $program, string $key): string
    {
        foreach (SystemConfig::operating($program) as $fields) {
            foreach ($fields as $f) {
                if ($f[0] === $key) return (string) $f[1];
            }
        }
        return $key;
    }

    /**
     * The drawer's five tabs, trimmed to what was actually filled in.
     * Shape: settings['operating'|'water'|'kpi'|'chem_sets'].
     */
    private static function settingsPayload(array $data): array
    {
        $out = [];

        /* Every figure the drawer collects is numeric, and every column that
           receives one is `double precision` in production
           (water_quality_parameter_settings.lower/upper_control_limit, and the
           `plants_*settings` figures). The old code normalised `operating`
           only, so a limit typed "6,5" and a KPI typed "abc" were stored as
           those exact STRINGS — values no report can compare and no import can
           read. `blank()` is not enough to catch them: "6,5" is not blank.

           A `0` is a real reading (a tower with no blower has 0 blowers) and
           must survive, so the emptiness test is `null`/`''`, never falsiness. */
        $num = static function ($v) {
            if ($v === null || $v === '') return null;
            return is_numeric($v) ? $v + 0 : $v;
        };

        foreach ((array) ($data['operating'] ?? []) as $key => $value) {
            $value = $num($value);
            if ($value === null) continue;
            $out['operating'][$key] = $value;
        }

        /* water: two cards — the ticked standard parameters with their own
           limits, then the additional rows. An unticked standard row is not
           saved at all, which is how the report knows it does not apply. */
        $params = [];
        foreach ((array) ($data['water']['params'] ?? []) as $key => $row) {
            if (empty($row['on'])) continue;
            $params[$key] = array_filter([
                'lo' => $num($row['lo'] ?? null),
                'hi' => $num($row['hi'] ?? null),
                /* a ticked trace is a fact worth keeping; an unticked one is the
                   default and is dropped by the filter below */
                'trace' => ! empty($row['trace']) ? true : null,
            ], fn ($v) => $v !== null && $v !== '');

            /* A ticked parameter with no limits is still a tick — the report
               lists it and shows the reading without a band. `array_filter`
               leaves that as `[]`, and the column it lands in cannot tell an
               empty list from an empty object: `settings` is cast `'array'`,
               which round-trips `{}` back out as `[]` anyway. So an empty row
               keeps one key that says exactly what it means — `trace: false` —
               and every row reaches the column as an object. Measured on a
               fresh system: 8 of 11 parameters stored `[]`, so a report could
               not tell "ticked, no band" from "not ticked" by shape alone. */
            if ($params[$key] === []) $params[$key] = ['trace' => false];
        }
        if ($params) $out['water']['params'] = $params;

        $extra = [];
        foreach ((array) ($data['water']['extra'] ?? []) as $row) {
            if (blank($row['name'] ?? null)) continue;
            $extra[] = array_filter([
                'name' => $row['name'],
                'unit' => $row['unit'] ?? null,
                'lo' => $num($row['lo'] ?? null),
                'hi' => $num($row['hi'] ?? null),
                'trace' => ! empty($row['trace']) ? true : null,
            ], fn ($v) => $v !== null && $v !== '');
        }
        if ($extra) $out['water']['extra'] = $extra;

        /* A KPI is either a figure (corrosion rate, LTD, recovery rate) or a
           PICKED WORD (CIP frequency: "1x/month"). Both share this array, so
           only the numeric ones are converted — `$num` leaves a word alone.

           Only the keys THIS program declares are kept. The mockup does the
           same when the program changes (`keepKpi`, master.html:4282-4286):
           otherwise a reading filed under an open tower's "Corrosion rate-CS"
           would still be in the block after the system became a boiler, ready
           to be read back by a report that has no such column. */
        $allowed = array_column(SystemConfig::kpis((string) ($data['system_type'] ?? '')), 0);
        foreach ((array) ($data['kpi'] ?? []) as $key => $value) {
            if ($allowed && ! in_array($key, $allowed, true)) continue;
            $value = $num($value);
            if ($value === null) continue;
            $out['kpi_data'][$key] = $value;
        }

        /* a dosing set with no chemical named is not a set — it is the empty
           row the reader never filled in */
        $sets = [];
        foreach ((array) ($data['chem_sets'] ?? []) as $row) {
            if (blank($row['name'] ?? null)) continue;
            $clean = [];
            foreach ($row as $k => $v) {
                if ($v === null || $v === '') continue;
                /* every field but the two words is a `double precision` figure
                   in the production chemical_inventories */
                $clean[$k] = in_array($k, ['name', 'method', 'freq'], true) ? $v : $num($v);
            }
            $sets[] = $clean;
        }
        if ($sets) $out['chemical_information'] = $sets;

        return $out;
    }
}
