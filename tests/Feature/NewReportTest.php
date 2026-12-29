<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Plant;
use App\Models\PlantSystem;
use App\Models\Report;
use App\Models\ReportSystem;
use App\Models\User;
use App\Support\ReportNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The report editor's first pass: the two doors, the eight-segment number, the
 * ten tabs, and the rule that an unbuilt tab says so instead of vanishing.
 *
 * What is worth testing here is what a Blade template gets wrong silently — a
 * tab that stops being reachable, a number whose segments drift, a plant's
 * program picker offering a program the plant does not run (K-27).
 */
class NewReportTest extends TestCase
{
    use RefreshDatabase;

    private function engineer(): User
    {
        return User::factory()->create([
            'role' => 'engineer', 'is_active' => true,
            'sales_sections' => ['1', '2', '3', '4', '5', '6', '7', '8', '9'],
        ]);
    }

    private function plant(string $name = 'Anyer Plant'): Plant
    {
        return Plant::query()->create([
            'customer_id' => Customer::query()->create([
                'customer_name' => 'PT Asahimas Subentra Chemical',
                'sales_sections' => ['3'],
            ])->id,
            'plant_name' => $name,
        ]);
    }

    public function test_all_ten_tabs_are_reachable_on_a_new_report(): void
    {
        $res = $this->actingAs($this->engineer())->get('/engineer/new-report');
        $res->assertOk();

        foreach (['General', 'Systems', 'Water', 'Chemicals', 'Chemical Inventory',
                  'Monitoring System', 'Notes', 'KPI', 'SDG', 'Historical'] as $label) {
            $res->assertSee($label);
        }
    }

    /** A tab that is not built must still answer 200 when asked for by name. */
    public function test_an_unbuilt_tab_answers_with_a_panel_not_a_404(): void
    {
        $res = $this->actingAs($this->engineer())->get('/engineer/new-report?tab=sdg');
        $res->assertOk();
        $res->assertSee('Not built yet');
        $res->assertSee('sustainability figures', false);
        /* and it still draws the tab row, so the reader is not stranded */
        $res->assertSee('Historical');
    }

    /** An unknown tab falls back to General rather than rendering nothing. */
    public function test_an_unknown_tab_falls_back_to_general(): void
    {
        $this->actingAs($this->engineer())
            ->get('/engineer/new-report?tab=nonsense')
            ->assertOk()
            ->assertSee('Visit context');
    }

    /** General carries eight fields; the two read-only ones repeat an owner. */
    public function test_general_offers_a_customer_plant_and_program(): void
    {
        $plant = $this->plant();
        foreach (['Cooling tower 1', 'Cooling tower 2'] as $name) {
            PlantSystem::query()->create([
                'plant_id' => $plant->id, 'system_type' => 'OCWS',
                'name' => $name, 'is_active' => true,
            ]);
        }

        $engineer = $this->engineer();
        $res = $this->actingAs($engineer)
            ->get('/engineer/new-report?tab=general&customer='.$plant->customer_id
                .'&plant='.$plant->id.'&program=OCWS');

        $res->assertOk();
        $res->assertSee('PT Asahimas Subentra Chemical');
        $res->assertSee('Anyer Plant');
        /* The picker offers the plant's PROGRAMS, plain codes — the mockup's
           own options (new-report.html:1952). A plant with no boiler must not
           be offered BWS (K-27). */
        $res->assertSee('<option value="OCWS"', false);
        $res->assertDontSee('<option value="BWS"', false);
        /* the visit-context strip names the program and how many systems it
           covers, not the program's long title */
        $res->assertSee('OCWS · 2 systems', false);
        /* the sales engineer is the report owner, read-only */
        $res->assertSee($engineer->name);
    }

    /** The picker's rows must not be able to submit the grid: they used to carry
     *  `form="opsForm"`, so every click on a pick row submitted the whole form
     *  and Enter in a reading box did the same (measured 29 Dec 2026). */
    public function test_a_pick_row_belongs_to_its_own_form(): void
    {
        $user = $this->engineer();
        $plant = $this->plant();
        $taken = PlantSystem::query()->create(['plant_id' => $plant->id, 'system_type' => 'OCWS',
            'name' => 'Cooling tower 1', 'is_active' => true]);
        PlantSystem::query()->create(['plant_id' => $plant->id, 'system_type' => 'OCWS',
            'name' => 'Cooling tower 2', 'is_active' => true]);
        $report = Report::query()->create([
            'customer_id' => $plant->customer_id, 'plant_id' => $plant->id,
            'system_type' => 'OCWS', 'visit_date' => '2026-12-01', 'status' => 'draft',
        ]);
        ReportSystem::query()->create([
            'report_id' => $report->id, 'plant_system_id' => $taken->id,
            'system_name_snapshot' => $taken->name, 'system_type_snapshot' => 'OCWS',
        ]);

        $html = $this->actingAs($user)
            ->get("/engineer/new-report?tab=systems&draft={$report->id}"
                ."&customer={$plant->customer_id}&plant={$plant->id}&program=OCWS&visit_date=2026-12-01")
            ->assertOk()->getContent();

        preg_match('/<div id="pickSysDlg".*?<\/div>\s*<\/div>\s*<\/div>/s', $html, $m);
        $this->assertNotEmpty($m, 'the picker dialog is missing');
        $this->assertStringNotContainsString('form="opsForm"', $m[0],
            'a pick row still submits the grid form');
        $this->assertStringContainsString('class="pick-form"', $m[0],
            'a pick row has no form of its own');
    }

    /** A tab switch is NOT a save: it keeps what was typed in the browser and
     *  writes nothing (user, 29 Dec 2026). The form must therefore carry no
     *  `next` field, and the tab bar no save hook. */
    public function test_the_tab_bar_does_not_save_the_grid(): void
    {
        $user = $this->engineer();
        $plant = $this->plant();
        $system = PlantSystem::query()->create(['plant_id' => $plant->id, 'system_type' => 'OCWS',
            'name' => 'Cooling tower 1', 'is_active' => true]);
        $report = Report::query()->create([
            'customer_id' => $plant->customer_id, 'plant_id' => $plant->id,
            'system_type' => 'OCWS', 'visit_date' => '2026-12-01', 'status' => 'draft',
        ]);
        ReportSystem::query()->create([
            'report_id' => $report->id, 'plant_system_id' => $system->id,
            'system_name_snapshot' => $system->name, 'system_type_snapshot' => 'OCWS',
        ]);

        $html = $this->actingAs($user)
            ->get("/engineer/new-report?tab=systems&draft={$report->id}"
                ."&customer={$plant->customer_id}&plant={$plant->id}&program=OCWS&visit_date=2026-12-01")
            ->assertOk()->getContent();

        $this->assertStringNotContainsString('data-tab-save', $html,
            'the tab bar still submits the grid');
        $this->assertStringNotContainsString('name="next"', $html,
            'the form still carries a next-tab field');
        $this->assertStringContainsString('data-report-tabs', $html,
            'the stash/restore hook is gone');
        /* and Save draft is still off: it lands with the Reports page */
        $this->assertMatchesRegularExpression(
            '/<button type="submit" form=""\s+class="btn btn-ghost" disabled/', $html,
            'Save draft was switched on before the Reports page exists');
    }

    /** General keeps its state in the URL, so the stash must skip it. A stale
     *  empty `plant` poured back over the plant the URL had just chosen made
     *  the picker blank and the program picker disabled — read by the user as
     *  "choosing the program resets customer and plant" (29 Dec 2026). */
    public function test_the_stash_skips_the_general_tab(): void
    {
        $html = $this->actingAs($this->engineer())
            ->get('/engineer/new-report?tab=general')->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            "/if \(current === 'general'\)/", $html,
            'the general tab is back in the sessionStorage stash');
        $this->assertStringContainsString("sessionStorage.removeItem(keyOf('general', null))", $html);
    }

    /** Every system on the Water tab uses the same input names
     *  (`water[ca_hardness_mg_caco3_i]`), so a stash keyed only by tab poured
     *  cooling tower A's readings into the make-up stream the moment the
     *  capsule was switched (user screenshot, 29 Dec 2026). The key must carry
     *  the system the panel is showing, read from the form's own hidden field. */
    public function test_the_stash_key_carries_the_system(): void
    {
        $html = $this->actingAs($this->engineer())
            ->get('/engineer/new-report?tab=general')->assertOk()->getContent();

        $this->assertStringContainsString("form.querySelector('input[name=\"system\"]')", $html,
            'the stash key no longer reads the system the panel is showing');
        $this->assertStringContainsString("'ekcsr:tab:' + draftScope + ':' + (sys ? sys.value : '-') + ':' + tab", $html);
    }

    /** A program the new plant does not run must not survive the switch
     *  (measured 29 Dec 2026: `OCWS` stayed selected after the plant changed,
     *  because the GET form resubmits the old program). */
    public function test_switching_plant_drops_a_program_it_does_not_run(): void
    {
        $user = $this->engineer();
        $plantA = $this->plant('Anyer Plant');
        PlantSystem::query()->create(['plant_id' => $plantA->id, 'system_type' => 'OCWS',
            'name' => 'Cooling tower A1', 'is_active' => true]);

        $plantB = Plant::query()->create(['customer_id' => $plantA->customer_id,
            'plant_name' => 'Cilegon Plant']);
        PlantSystem::query()->create(['plant_id' => $plantB->id, 'system_type' => 'BWS',
            'name' => 'Boiler B1', 'is_active' => true]);

        $this->actingAs($user)
            ->get("/engineer/new-report?customer={$plantB->customer_id}"
                ."&plant={$plantB->id}&program=OCWS")
            ->assertOk()
            ->assertDontSee('value="OCWS" selected', false);

        $this->actingAs($user)
            ->get("/engineer/new-report?customer={$plantA->customer_id}"
                ."&plant={$plantA->id}&program=OCWS")
            ->assertOk()
            ->assertSee('value="OCWS" selected', false);
    }

    /** A customer change has to leave the program picker disabled: the old
     *  plant is not the new customer's, so it is dropped, and with no plant
     *  there is no program to offer (user, 29 Dec 2026). */
    public function test_switching_customer_drops_the_plant_and_disables_the_program(): void
    {
        $user = $this->engineer();
        $plantA = $this->plant('Anyer Plant');
        PlantSystem::query()->create(['plant_id' => $plantA->id, 'system_type' => 'OCWS',
            'name' => 'Cooling tower A1', 'is_active' => true]);
        $other = $this->plant('Cilegon Plant');   // its own customer

        $html = $this->actingAs($user)
            ->get("/engineer/new-report?customer={$other->customer_id}"
                ."&plant={$plantA->id}&program=OCWS")
            ->assertOk()
            ->getContent();

        /* the old plant must not be the one loaded: its name is what the
           context cards and the dropdown read from */
        $this->assertStringNotContainsString(
            '<option value="'.$plantA->id.'" selected', $html,
            'the previous customer\'s plant survived the customer change');
        $this->assertMatchesRegularExpression(
            '/<select id="fProgram"[^>]*\bdisabled\b/', $html,
            'the program picker is still enabled with no plant chosen');
    }

    /** Nothing a plant does not run may be offered as its program (K-27). */
    public function test_the_program_picker_is_empty_until_a_plant_is_chosen(): void
    {
        $res = $this->actingAs($this->engineer())->get('/engineer/new-report');
        $res->assertSee('Select a plant first');
        $res->assertDontSee('<option value="OCWS"', false);
    }

    /**
     * A plant with no configured system says so. Measured on the seed data:
     * plant 13 has zero `plant_systems`, and the picker was simply disabled
     * under the hint "Select a plant first" — a sentence that blames the
     * reader for something the plant's record is missing.
     */
    public function test_a_plant_with_no_system_says_so_instead_of_blaming_the_reader(): void
    {
        $plant = $this->plant('Empty Plant');

        $res = $this->actingAs($this->engineer())
            ->get('/engineer/new-report?tab=general&customer='.$plant->customer_id.'&plant='.$plant->id);

        $res->assertOk();
        $res->assertSee('This plant has no active water system yet');
        $res->assertDontSee('Select a plant first');
    }

    /**
     * A manager must be NAMED on the report. The seed users carry no
     * reporting line (`manager_name` null for all four), so the field rendered
     * blank with nothing left to pick and the approver below it empty.
     */
    public function test_a_manager_is_chosen_and_the_approver_follows_it(): void
    {
        $manager = User::factory()->create([
            'role' => 'manager', 'is_active' => true, 'name' => 'Budi Manager',
        ]);

        $res = $this->actingAs($this->engineer())->get('/engineer/new-report');

        $res->assertOk();
        $res->assertSee('<option value="Budi Manager"', false);
        /* the approver repeats the manager's name, not a second list */
        $this->assertMatchesRegularExpression(
            '/id="fApprover"[^>]*value="Budi Manager"/',
            $res->getContent()
        );
    }

    /**
     * An admin is NOT a manager: `User::ROLES` keeps them apart, so the
     * Manager picker must not offer an admin account just because it can
     * approve (user, 29 Dec 2026).
     */
    public function test_an_admin_is_not_offered_as_a_manager(): void
    {
        User::factory()->create([
            'role' => 'admin', 'is_active' => true, 'name' => 'Root Admin',
        ]);

        $res = $this->actingAs($this->engineer())->get('/engineer/new-report');

        $res->assertOk();
        $res->assertDontSee('<option value="Root Admin"', false);
    }

    /**
     * The eight segments. K-07 fixed the format and the date order; a
     * "correction" to either is the bug this test exists to catch.
     */
    public function test_the_number_is_eight_segments_with_the_date_mid_number(): void
    {
        $plant = $this->plant();
        [$id, $code] = ReportNumber::assign($plant, '2026-11-05');

        $segments = explode('/', $id);
        $this->assertCount(8, $segments, 'the number must have eight segments');
        $this->assertSame('EKCSR', $segments[0]);
        $this->assertSame(ReportNumber::code($plant->customer_id), $segments[1]);
        $this->assertSame(ReportNumber::code($plant->id), $segments[2]);
        $this->assertSame('00001', $segments[3], 'first report for this site');
        /* DD/MM/YYYY, date after the sequence — the printed form's order */
        $this->assertSame(['05', '11', '2026'], array_slice($segments, 4, 3));
        $this->assertSame($code, $segments[7]);
        $this->assertSame(5, strlen($code));
    }

    /** The sequence counts per customer+plant, and never reuses a number. */
    public function test_the_sequence_counts_per_site(): void
    {
        $plant = $this->plant();
        $other = $this->plant('Cikampek Plant');

        $first = ReportNumber::assign($plant, '2026-11-05')[0];
        Report::query()->create([
            'report_identifier' => $first,
            'customer_id' => $plant->customer_id,
            'plant_id' => $plant->id,
            'visit_date' => '2026-11-05',
        ]);

        $this->assertSame('00002', explode('/', ReportNumber::assign($plant, '2026-11-06')[0])[3]);
        $this->assertSame('00001', explode('/', ReportNumber::assign($other, '2026-11-06')[0])[3],
            'a different plant starts its own count');
    }

    /** Before the first save, segments 4 and 8 read as pending, not as zero. */
    public function test_an_unsaved_report_prints_its_pending_segments(): void
    {
        $plant = $this->plant();
        $res = $this->actingAs($this->engineer())
            ->get('/engineer/new-report?customer='.$plant->customer_id.'&plant='.$plant->id);

        $res->assertOk();
        /* segment 2 and 3 are known, 4 and 8 are not */
        $res->assertSee(ReportNumber::code($plant->customer_id));
        $this->assertSame(
            2,
            substr_count($res->getContent(), 'seg pending'),
            'the sequence and the random code are the only pending segments'
        );
    }

    /** A draft opens the same editor, with the doors gone. */
    public function test_a_saved_draft_resumes_the_editor_without_the_doors(): void
    {
        $plant = $this->plant();
        $report = Report::query()->create([
            'report_identifier' => 'EKCSR/0001/0001/00001/05/11/2026/4Z53A',
            'customer_id' => $plant->customer_id,
            'plant_id' => $plant->id,
            'visit_date' => '2026-11-05',
            'status' => 'draft',
        ]);

        $res = $this->actingAs($this->engineer())->get('/engineer/new-report?draft='.$report->id);
        $res->assertOk();
        $res->assertSee('EKCSR/0001/0001/00001/05/11/2026/4Z53A');
        /* the rail carries the same words as the door, so the panel — not the
           whole document — is what must not offer the choice */
        $this->assertStringNotContainsString('class="doors"', $res->getContent());
        $res->assertSee('Unsent draft');
    }

    /** A draft id outside the engineer's sections is a 404, not a blank form. */
    public function test_a_draft_outside_the_section_is_not_found(): void
    {
        $plant = $this->plant();
        $report = Report::query()->create([
            'customer_id' => $plant->customer_id,
            'plant_id' => $plant->id,
            'visit_date' => '2026-11-05',
        ]);

        $outsider = User::factory()->create([
            'role' => 'engineer', 'is_active' => true, 'sales_sections' => ['9'],
        ]);

        $this->actingAs($outsider)
            ->get('/engineer/new-report?draft='.$report->id)
            ->assertNotFound();
    }

    /** Six tables, all created by one migration. */
    public function test_the_report_tables_exist(): void
    {
        foreach ([
            'reports', 'report_systems', 'system_operational_conditions',
            'water_quality_parameters', 'water_quality_parameter_settings',
            'treatment_facilities',
        ] as $table) {
            $this->assertTrue(
                \Illuminate\Support\Facades\Schema::hasTable($table),
                "the `$table` table is missing"
            );
        }
    }

    /**
     * A tab is a different view of the SAME visit. Leaving the customer and
     * plant out of the tab link emptied the editor on the first click —
     * measured: `?tab=systems` came back with no plant and both context cards
     * reading "—".
     */
    public function test_every_tab_link_carries_the_visit_context(): void
    {
        $plant = $this->plant();
        PlantSystem::query()->create([
            'plant_id' => $plant->id, 'system_type' => 'OCWS',
            'name' => 'Cooling tower 1', 'is_active' => true,
        ]);

        $html = $this->actingAs($this->engineer())
            ->get('/engineer/new-report?tab=general&customer='.$plant->customer_id
                .'&plant='.$plant->id.'&program=OCWS')
            ->getContent();

        preg_match('/<nav class="tabbar".*?<\/nav>/s', $html, $nav);
        $this->assertNotEmpty($nav, 'the tab row is missing');
        preg_match_all('/href="([^"]+)"/', $nav[0], $m);
        $this->assertGreaterThanOrEqual(10, count($m[1]), 'the tab row is missing links');

        foreach ($m[1] as $href) {
            $this->assertStringContainsString('plant='.$plant->id, html_entity_decode($href),
                "tab link `$href` drops the plant, so the next tab opens an empty editor");
            $this->assertStringContainsString('program=OCWS', html_entity_decode($href),
                "tab link `$href` drops the program");
        }
    }

    /**
     * The copy door with nothing to copy must not drop the reader into an empty
     * form. Measured: it read "0 reports" and opened the editor anyway.
     */
    public function test_the_copy_door_says_so_when_there_is_nothing_to_copy(): void
    {
        $res = $this->actingAs($this->engineer())->get('/engineer/new-report?house=copy');

        $res->assertOk();
        $res->assertSee('No technician report to copy');
        /* no editor, because there is no source for it */
        $this->assertStringNotContainsString('class="rcard"', $res->getContent());
        /* and a way out that works */
        $res->assertSee('Create my own');
    }

    /** The door still works the ordinary way. */
    public function test_the_own_door_opens_the_editor(): void
    {
        $res = $this->actingAs($this->engineer())->get('/engineer/new-report');
        $res->assertOk();
        $this->assertStringContainsString('class="rcard"', $res->getContent());
        $res->assertDontSee('No technician report to copy');
    }

    /**
     * The Systems grid: one capsule per system THIS REPORT covers, and the
     * reading rows for the one on screen. The row list is the report's, not the
     * master-data form's — nine rows on an open tower where the settings screen
     * has 41 (mockup `REPORT_OPS` vs `OPS`).
     *
     * A new report starts with no systems (the mockup's empty-column flow), so
     * the grid is reached by opening a draft that already covers one.
     */
    public function test_the_systems_tab_lists_the_reports_systems_and_their_readings(): void
    {
        $customer = Customer::create(['customer_name' => 'PT Uji', 'sales_sections' => ['1']]);
        $plant = Plant::create(['customer_id' => $customer->id, 'plant_name' => 'Anyer Plant']);
        $ct = PlantSystem::create(['plant_id' => $plant->id, 'name' => 'CT-A', 'system_type' => 'OCWS', 'is_active' => true]);
        PlantSystem::create(['plant_id' => $plant->id, 'name' => 'Legacy', 'system_type' => 'OCWS', 'is_active' => false]);
        $report = Report::create([
            'customer_id' => $customer->id, 'plant_id' => $plant->id,
            'system_type' => 'OCWS', 'visit_date' => '2026-12-01', 'status' => 'draft',
        ]);
        ReportSystem::create([
            'report_id' => $report->id, 'plant_system_id' => $ct->id,
            'system_name_snapshot' => $ct->name,
        ]);

        $res = $this->actingAs($this->engineer())->get(
            "/engineer/new-report?tab=systems&draft={$report->id}&plant={$plant->id}&program=OCWS"
        );

        $res->assertOk();
        $res->assertSee('CT-A');
        $res->assertDontSee('Legacy');

        /* nine report rows, six of them calculated on an open tower */
        $this->assertCount(9, \App\Support\ReportOps::rows('OCWS'));
        $this->assertCount(4, \App\Support\ReportOps::typedKeys('OCWS'));

        foreach (['Circulation rate', 'Cycle of concentration', 'Est Evaporation loss', 'Windage loss'] as $label) {
            $res->assertSee($label);
        }
        $res->assertSee('Calculated');
        /* the master-data form's fields must not leak into the report grid */
        $res->assertDontSee('HEX 1 U value');
    }

    /** A report with no system yet must still offer the door that starts one —
     *  the mockup's bug was the `+ Add` living inside the block it replaced
     *  (new-report.html:2982). */
    public function test_an_empty_report_still_offers_the_add_door(): void
    {
        $plant = $this->plant();
        PlantSystem::create([
            'plant_id' => $plant->id, 'name' => 'CT-A',
            'system_type' => 'OCWS', 'is_active' => true,
        ]);

        $res = $this->actingAs($this->engineer())->get(
            "/engineer/new-report?tab=systems&plant={$plant->id}&program=OCWS"
        );

        $res->assertOk();
        $res->assertSee('This report has no OCWS system yet.');
        $res->assertSee('Add system');
        $res->assertSee('CT-A');
    }

    /** A make-up stream has nothing to circulate, so its grid is locked and says
     *  why — and the reader is not told they owe nine readings on it. */
    public function test_a_make_up_system_locks_its_grid(): void
    {
        $customer = Customer::create(['customer_name' => 'PT Uji', 'sales_sections' => ['1']]);
        $plant = Plant::create(['customer_id' => $customer->id, 'plant_name' => 'Anyar Plant']);
        $mu = PlantSystem::create([
            'plant_id' => $plant->id, 'name' => 'Make-up water',
            'system_type' => 'OCWS', 'is_active' => true, 'is_make_up' => true,
        ]);
        $report = Report::create([
            'customer_id' => $customer->id, 'plant_id' => $plant->id,
            'system_type' => 'OCWS', 'visit_date' => '2026-12-01', 'status' => 'draft',
        ]);
        ReportSystem::create([
            'report_id' => $report->id, 'plant_system_id' => $mu->id,
            'system_name_snapshot' => $mu->name,
        ]);

        $res = $this->actingAs($this->engineer())->get(
            "/engineer/new-report?tab=systems&draft={$report->id}&plant={$plant->id}&program=OCWS"
        );

        $res->assertOk();
        $res->assertSee('Make-up system.');
        $res->assertSee('make-up stream, no operational readings');
        $res->assertSee('MAKE-UP');
        /* every typed control is locked — the name stays (it is what a later
           unlock would post), the attribute that stops typing is on it */
        preg_match_all('/<(?:input|select) class="sl-input"[^>]*>/', $res->getContent(), $m);
        $this->assertNotEmpty($m[0]);
        foreach ($m[0] as $input) {
            $this->assertStringContainsString('disabled', $input, "a make-up row left typable: $input");
        }
    }

    /** Saving a draft: the number is built once, the derived rows are stored,
     *  and the second save keeps the number it was issued. */
    public function test_saving_a_draft_stores_the_readings_and_keeps_the_number(): void
    {
        $plant = $this->plant();
        $ct = PlantSystem::create([
            'plant_id' => $plant->id, 'name' => 'CT-A',
            'system_type' => 'OCWS', 'is_active' => true,
        ]);
        $report = Report::create([
            'customer_id' => $plant->customer_id, 'plant_id' => $plant->id,
            'system_type' => 'OCWS', 'visit_date' => '2026-12-01', 'status' => 'draft',
        ]);
        $rs = ReportSystem::create([
            'report_id' => $report->id, 'plant_system_id' => $ct->id,
            'system_name_snapshot' => $ct->name,
        ]);

        $payload = [
            'draft' => $report->id,
            'customer' => $plant->customer_id,
            'plant' => $plant->id,
            'program' => 'OCWS',
            'visit_date' => '2026-12-01',
            'system' => $rs->id,
            'ops' => [$rs->id => [
                'estimated_circulation_rate' => '1200',
                'return_cw_temperature' => '34',
                'supply_cw_temperature' => '29',
                'forced_blowdown_status' => 'Continuous',
            ]],
        ];

        $this->actingAs($this->engineer())->post('/engineer/new-report', $payload)->assertRedirect();

        $report->refresh();
        $this->assertNotNull($report->report_identifier, 'the first save assigns the number');
        $first = $report->report_identifier;

        $ops = $rs->fresh()->operational;
        $this->assertEqualsWithDelta(10.3448, $ops->estimated_evaporation_loss, 0.001);
        $this->assertEqualsWithDelta(0.6, $ops->windage_loss, 0.001);
        /* no CoC yet, so blowdown has nothing to divide by — null, not 0 */
        $this->assertNull($ops->estimated_total_blowdown);
        $this->assertSame('Continuous', $ops->forced_blowdown_status);

        $this->actingAs($this->engineer())->post('/engineer/new-report', $payload)->assertRedirect();
        $this->assertSame($first, $report->fresh()->report_identifier, 'the number is issued once');
    }

    /** `+ Add` accepts only the plant's own active system of the report's
     *  program, and `×` removes the report row without touching the plant. */
    public function test_a_system_added_to_the_report_can_be_taken_out_again(): void
    {
        $plant = $this->plant();
        $mine = PlantSystem::create(['plant_id' => $plant->id, 'name' => 'CT-A', 'system_type' => 'OCWS', 'is_active' => true]);
        $other = PlantSystem::create(['plant_id' => $plant->id, 'name' => 'Chiller', 'system_type' => 'CCWS', 'is_active' => true]);
        $report = Report::create([
            'customer_id' => $plant->customer_id, 'plant_id' => $plant->id,
            'system_type' => 'OCWS', 'visit_date' => '2026-12-01', 'status' => 'draft',
        ]);

        $this->actingAs($this->engineer())
            ->post('/engineer/new-report/system', ['draft' => $report->id, 'plant_system' => $mine->id])
            ->assertRedirect();

        $rs = $report->systems()->first();
        $this->assertNotNull($rs);
        $this->assertSame('CT-A', $rs->system_name_snapshot);

        /* another program's system is not this report's to add */
        $this->actingAs($this->engineer())
            ->post('/engineer/new-report/system', ['draft' => $report->id, 'plant_system' => $other->id])
            ->assertNotFound();

        $this->actingAs($this->engineer())
            ->delete("/engineer/new-report/system/{$rs->id}")
            ->assertRedirect();

        $this->assertSame(0, $report->systems()->count());
        /* the plant keeps its system */
        $this->assertDatabaseHas('plant_systems', ['id' => $mine->id]);
    }

    /** The derived rules: a missing source gives null (printed `—`), never 0. */
    public function test_derived_rows_need_their_sources(): void
    {
        $v = [
            'estimated_circulation_rate' => 1200,
            'return_cw_temperature' => 34,
            'supply_cw_temperature' => 29,
        ];

        /* 1200 × (34 − 29) ÷ 580 = 10.3448… */
        $this->assertEqualsWithDelta(10.3448, \App\Support\ReportOps::derived('estimated_evaporation_loss', $v), 0.001);
        /* 0.05% of circulation */
        $this->assertEqualsWithDelta(0.6, \App\Support\ReportOps::derived('windage_loss', $v), 0.001);
        /* no CoC on the grid yet, so blowdown has nothing to divide by */
        $this->assertNull(\App\Support\ReportOps::derived('estimated_total_blowdown', $v));
        $this->assertNull(\App\Support\ReportOps::derived('estimated_total_blowdown', []));

        $v['cycle_of_concentration'] = 4;
        /* 10.3448 ÷ (4 − 1) */
        $this->assertEqualsWithDelta(3.4483, \App\Support\ReportOps::derived('estimated_total_blowdown', $v), 0.001);
    }
}
