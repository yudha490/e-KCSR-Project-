<?php

namespace Tests\Feature;

use App\Models\ChemicalInventory;
use App\Models\Customer;
use App\Models\Plant;
use App\Models\PlantSystem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Master data: four tabs, one screen. The checks that matter are the ones a
 * Blade template can get wrong silently — the counts on the tabs, that a save
 * keeps a field the form does not render, and that an unticked box is saved
 * as false rather than left at its old value.
 */
class MasterDataTest extends TestCase
{    use RefreshDatabase;

    /** The section-scoped default: every existing test carries all nine. */
    private function engineer(): User
    {
        return User::factory()->create([
            'role' => 'engineer', 'is_active' => true,
            'sales_sections' => ['1', '2', '3', '4', '5', '6', '7', '8', '9'],
        ]);
    }

    public function test_the_toolbar_counts_names_not_ledger_rows(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=chemicals');

        /* the tab lists a NAME once; the ledger holds a dosed name once per
           plant, so a row count would overstate the catalogue */
        $res->assertSee('376 names');
        $this->assertSame(376, ChemicalInventory::distinct()->count('chemical_name'));
        $this->assertGreaterThan(376, ChemicalInventory::count());
    }

    /** a name registered on this screen and held by no plant yet — the "New" state */
    private function addName(string $name = 'ALCON 131'): ChemicalInventory
    {
        $this->actingAs($this->engineer())
            ->post('/engineer/master/chemicals', ['chemical_name' => $name, 'unit' => 'kg', 'programs' => ['BWS']]);

        return ChemicalInventory::where('chemical_name', $name)->firstOrFail();
    }

    public function test_every_tab_renders_with_its_counts(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $res = $this->actingAs($this->engineer())->get('/engineer/master');

        $res->assertOk();
        $res->assertSee('Customers');
        $res->assertSee((string) Customer::count());
        $res->assertSee('Water systems');
        $this->assertSame(15, Customer::count());
        $this->assertSame(16, PlantSystem::count());
    }

    public function test_the_tab_lists_the_whole_picker_counted_once_per_name(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=chemicals');

        /* the picker's 376 names are the list; a name a plant doses is one row
           per plant, so the tab counts NAMES while the ledger counts rows */
        $this->assertSame(376, count(\App\Support\ChemicalCatalogue::all()));
        $this->assertSame(376, ChemicalInventory::distinct()->count('chemical_name'));
        $res->assertSee('376 names');
        $res->assertSee('ALCON 131');
    }

    public function test_unknown_tab_falls_back_to_systems(): void
    {
        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=nonsense');

        $res->assertOk();
        $res->assertSee('Water systems');
    }

    public function test_search_narrows_the_table(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=customers&q=Bumi Pangan');

        $res->assertSee('PT Bumi Pangan Nusantara');
        $res->assertDontSee('PT Nusantara Karya Kimia');
    }

    public function test_view_panel_reads_a_record(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::where('customer_name', 'PT Nusantara Karya Kimia')->firstOrFail();

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=customers&view=' . $customer->id);

        $res->assertOk();
        $res->assertSee('Jl. Raya Bojonegara Km 8');
        $res->assertSee('View only');
    }

    public function test_saving_a_system_keeps_the_water_quality_block_and_clears_an_unticked_flag(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $system = PlantSystem::where('is_coc_benchmark', true)->firstOrFail();
        $before = count($system->settings['water']['params']);

        $this->actingAs($this->engineer())
            ->put("/engineer/master/systems/{$system->id}", [
                'plant_id' => $system->plant_id,
                'name' => 'Renamed by the test',
                'system_type' => $system->system_type,
                'is_active' => '1',
                // is_coc_benchmark deliberately absent: an unticked box posts nothing
            ])
            ->assertRedirect('/engineer/master?tab=systems');

        $system->refresh();
        $this->assertSame('Renamed by the test', $system->name);
        $this->assertFalse($system->is_coc_benchmark);
        $this->assertSame($before, count($system->settings['water']['params']), 'settings must survive an edit the form does not render');
    }

    public function test_a_customer_holds_one_sales_section(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::firstOrFail();

        $this->actingAs($this->engineer())
            ->put("/engineer/master/customers/{$customer->id}", [
                'customer_name' => $customer->customer_name,
                'sales_sections' => '3',
            ])
            ->assertRedirect('/engineer/master?tab=customers');

        /* ONE section. The mockup is explicit (master.html:1281): the form's
           picker is a single select, so a cell of tags would promise a list the
           form cannot save. The column stays a JSON list and simply carries one
           entry, so nothing in the database has to be reshaped. */
        $this->assertSame(['3'], $customer->fresh()->sales_sections);
    }

    public function test_every_dropdown_list_comes_from_the_database(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        /* The build rule set on 10 Dec 2026: a dropdown's options come from the
           data, never from a literal array in a component. So adding a row must
           be enough to change what a form offers, with no code change — and that
           is what this asserts. */
        \Illuminate\Support\Facades\DB::table('sales_sections')->insert([
            'value' => '10', 'label' => '10', 'sort_order' => 99, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        \App\Support\Reference::flush();

        $res = $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=customers&edit=' . Customer::firstOrFail()->id);

        $res->assertSee('<option value="10"', false);

        /* and retiring a row takes it out of the picker WITHOUT deleting it, so
           a record saved under it stays readable */
        \Illuminate\Support\Facades\DB::table('sales_sections')
            ->where('value', '10')->update(['is_active' => false]);
        \App\Support\Reference::flush();

        $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=customers&edit=' . Customer::firstOrFail()->id)
            ->assertDontSee('<option value="10"', false);
    }

    public function test_the_reference_catalogues_are_served_as_an_endpoint(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        /* the five routes, each answering { data: [{value,label}] } */
        $want = [
            'sections' => 9,
            'business-types' => 2,
            'industries' => 18,
            'units' => 4,
            'programs' => 4,
        ];

        foreach ($want as $path => $count) {
            $res = $this->actingAs($this->engineer())->getJson('/api/reference/' . $path);
            $res->assertOk();
            $this->assertCount($count, $res->json('data'), $path . ' must list ' . $count);
            $this->assertArrayHasKey('value', $res->json('data.0'), $path . ' rows carry a value');
            $this->assertArrayHasKey('label', $res->json('data.0'), $path . ' rows carry a label');
        }

        /* a program's value and label are NOT the same word — that is why one
           shape serves all five lists */
        $prog = $this->actingAs($this->engineer())->getJson('/api/reference/programs');
        $this->assertSame('OCWS', $prog->json('data.0.value'));
        $this->assertSame('Open Cooling Water System', $prog->json('data.0.label'));

        /* an unknown catalogue is a 404, not an empty list that reads as "this
           picker has no options" */
        $this->actingAs($this->engineer())->getJson('/api/reference/nope')->assertNotFound();

        /* and the endpoint is behind auth, like the screen it feeds */
        auth()->logout();
        $this->getJson('/api/reference/sections')->assertUnauthorized();
    }

    public function test_a_customer_cannot_be_saved_without_a_section(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::firstOrFail();

        /* The consequence is stated in the field's own note (master.html:2383):
           without a section the customer is invisible to every non-admin. So
           the save is refused rather than silently filing an invisible record.
           `No section` on the table is a flag on OLD data only. */
        $this->actingAs($this->engineer())
            ->from('/engineer/master?tab=customers&edit=' . $customer->id)
            ->put("/engineer/master/customers/{$customer->id}", [
                'customer_name' => $customer->customer_name,
            ])
            ->assertSessionHasErrors('sales_sections');
    }

    public function test_a_section_outside_the_catalogue_is_refused(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::firstOrFail();

        $this->actingAs($this->engineer())
            ->from('/engineer/master?tab=customers&edit=' . $customer->id)
            ->put("/engineer/master/customers/{$customer->id}", [
                'customer_name' => $customer->customer_name,
                'sales_sections' => '12',
            ])
            ->assertSessionHasErrors('sales_sections');
    }

    public function test_industry_is_one_of_the_eighteen_the_live_form_prints(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::firstOrFail();

        $this->actingAs($this->engineer())
            ->from('/engineer/master?tab=customers&edit=' . $customer->id)
            ->put("/engineer/master/customers/{$customer->id}", [
                'customer_name' => $customer->customer_name,
                'sales_sections' => '3',
                'industry' => 'Food',
            ])
            ->assertSessionHasErrors('industry');

        $this->actingAs($this->engineer())
            ->put("/engineer/master/customers/{$customer->id}", [
                'customer_name' => $customer->customer_name,
                'sales_sections' => '3',
                'industry' => 'F&B',
            ])
            ->assertRedirect('/engineer/master?tab=customers');

        $this->assertSame('F&B', $customer->fresh()->industry);
    }

    public function test_an_invalid_plant_email_is_refused(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $plant = Plant::firstOrFail();

        $this->actingAs($this->engineer())
            ->from('/engineer/master?tab=plants&edit=' . $plant->id)
            ->put("/engineer/master/plants/{$plant->id}", [
                'customer_id' => $plant->customer_id,
                'plant_name' => $plant->plant_name,
                'plant_address' => 'Jl. Raya 1',
                'province' => 'Banten',
                'city' => 'Cilegon',
                'plant_email' => 'not-an-email',
            ])
            ->assertSessionHasErrors('plant_email');
    }

    public function test_a_plant_keeps_its_province_and_city_in_settings(): void
    {
        /* `plants` has no province or city column — the tab's Location cell
           reads them out of the `settings` JSON block, and until this was
           wired the form never wrote them, so every row printed "—". */
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::firstOrFail();

        $this->actingAs($this->engineer())
            ->post('/engineer/master/plants', [
                'customer_id' => $customer->id,
                'plant_name' => 'ZZ PROBE PLANT',
                'plant_address' => 'Jl. Probe 1',
                'province' => 'Jawa Barat',
                'city' => 'Cilegon',
            ])
            ->assertRedirect('/engineer/master?tab=plants');

        $plant = Plant::where('plant_name', 'ZZ PROBE PLANT')->firstOrFail();
        $this->assertSame('Jawa Barat', $plant->settings['province']);
        $this->assertSame('Cilegon', $plant->settings['city']);

        /* the cell the reader sees */
        $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=plants')
            ->assertSee('Cilegon, Jawa Barat');
    }

    public function test_a_plant_owns_the_contacts_the_engineer_adds_to_it(): void
    {
        /* The mockup's plant drawer gives PICs the same list the customer
           drawer has ("A plant can have several contacts", master.html:2501),
           so a site's people are its own rows — not the customer's address
           book printed on every plant of that customer. */
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::firstOrFail();

        $this->actingAs($this->engineer())
            ->post('/engineer/master/plants', [
                'customer_id' => $customer->id,
                'plant_name' => 'ZZ PIC PLANT',
                'plant_address' => 'Jl. Probe 2',
                'province' => 'Banten',
                'city' => 'Cilegon',
                'pics' => [
                    ['name' => 'Site Lead', 'email' => 'lead@x.com', 'phone_number' => '021000', 'department_name' => 'Utility', 'is_primary' => '1'],
                    ['name' => 'Shift Lead', 'email' => 'shift@x.com', 'phone_number' => '021001', 'department_name' => 'Production', 'title' => 'Supervisor', 'is_primary' => '1'],
                    ['name' => '', 'email' => ''],
                ],
            ])
            ->assertRedirect('/engineer/master?tab=plants');

        $plant = Plant::where('plant_name', 'ZZ PIC PLANT')->firstOrFail();
        $this->assertSame(['Site Lead', 'Shift Lead'], $plant->pics->pluck('name')->all());
        /* one primary, the first ticked row — the same rule the customer keeps */
        $this->assertSame(1, $plant->pics->where('is_primary', true)->count());
        $this->assertSame('Site Lead', $plant->pics->firstWhere('is_primary', true)->name);
    }

    public function test_a_plant_banner_is_stored_and_its_path_kept_on_the_record(): void
    {
        /* The report draws a promotional banner at the top of every page, and
           the plant drawer is where it is chosen (master.html:2522-2523). The
           path lives in `settings.banner_path` because one optional picture per
           site does not deserve a column. */
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::firstOrFail();

        $jpg = \Illuminate\Http\UploadedFile::fake()->create('banner-probe.png', 20, 'image/png');

        $this->actingAs($this->engineer())
            ->post('/engineer/master/plants', [
                'customer_id' => $customer->id,
                'plant_name' => 'ZZ BANNER PLANT',
                'plant_address' => 'Jl. Banner 1',
                'province' => 'Banten',
                'city' => 'Cilegon',
                'banner_image' => $jpg,
            ])
            ->assertRedirect('/engineer/master?tab=plants');

        $plant = Plant::where('plant_name', 'ZZ BANNER PLANT')->firstOrFail();
        $path = $plant->settings['banner_path'] ?? null;
        $this->assertNotNull($path, 'the upload left no path on the record');
        $this->assertStringStartsWith('plant-banners/', $path);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($path);

        /* the same record, edited WITHOUT a new file, keeps the one it has —
           looking at the form again must not empty the banner */
        $this->actingAs($this->engineer())
            ->put("/engineer/master/plants/{$plant->id}", [
                'customer_id' => $customer->id,
                'plant_name' => 'ZZ BANNER PLANT',
                'plant_address' => 'Jl. Banner 1',
                'province' => 'Banten',
                'city' => 'Cilegon',
            ])
            ->assertRedirect('/engineer/master?tab=plants');

        $this->assertSame($path, $plant->fresh()->settings['banner_path']);
    }

    public function test_a_plant_banner_must_be_an_image(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::firstOrFail();

        $this->actingAs($this->engineer())
            ->post('/engineer/master/plants', [
                'customer_id' => $customer->id,
                'plant_name' => 'ZZ BAD BANNER',
                'plant_address' => 'Jl. Banner 2',
                'province' => 'Banten',
                'city' => 'Cilegon',
                'banner_image' => \Illuminate\Http\UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf'),
            ])
            ->assertSessionHasErrors('banner_image');
    }

    public function test_the_sales_roster_offers_only_the_people_who_carry_the_section(): void
    {
        /* The block is not an add-a-person list: the section decides who can
           be emailed, so the roster is that section's own people with a tick
           each (mockup/master.html:2229-2247, `stmRows`). */
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $inThree = User::factory()->create([
            'name' => 'Section Three Person', 'sales_sections' => [3], 'is_active' => true,
        ]);
        $inSeven = User::factory()->create([
            'name' => 'Section Seven Person', 'sales_sections' => [7], 'is_active' => true,
        ]);

        $res = $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=customers&add=1')
            ->assertSee('Select a sales section to choose sales team members.');

        /* the roster is painted by the section picker, so the people travel as
           data keyed by section rather than as one flat list */
        $html = $res->getContent();
        $this->assertStringContainsString('data-stm', $html);
        $this->assertStringContainsString('Section Three Person', $html);
        $this->assertStringContainsString('Section Seven Person', $html);

        /* and the names are filed per section, so ticking three's people cannot
           offer seven's. `@json` quotes with single quotes, so the attribute is
           `data-team='{…}'` — the `="` form never appears. */
        $bySection = json_decode(
            \Illuminate\Support\Str::between($html, "data-team='", "' data-ticked="),
            true
        );
        $this->assertContains('Section Three Person', array_column($bySection['3'] ?? [], 'name'));
        $this->assertNotContains('Section Seven Person', array_column($bySection['3'] ?? [], 'name'));
        $this->assertContains('Section Seven Person', array_column($bySection['7'] ?? [], 'name'));
    }

    public function test_a_plant_without_an_address_is_refused(): void
    {
        /* The report header prints the site's address, so a plant without one
           is a report that cannot be finished — the star says that. */
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::firstOrFail();

        $this->actingAs($this->engineer())
            ->from('/engineer/master?tab=plants&add=1')
            ->post('/engineer/master/plants', [
                'customer_id' => $customer->id,
                'plant_name' => 'No Address Plant',
            ])
            ->assertSessionHasErrors(['plant_address', 'province', 'city']);
    }

    public function test_editing_a_plant_keeps_the_settings_it_does_not_render(): void
    {
        /* `settings` is a shared block — the water-system seeder and the report
           both write into it. A wholesale write here would erase whatever this
           form does not render. */
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $plant = Plant::firstOrFail();
        $plant->update(['settings' => array_merge($plant->settings ?? [], ['seeded_block' => 'keep me'])]);

        $this->actingAs($this->engineer())
            ->put("/engineer/master/plants/{$plant->id}", [
                'customer_id' => $plant->customer_id,
                'plant_name' => $plant->plant_name,
                'plant_address' => 'Jl. Baru 2',
                'province' => 'Banten',
                'city' => 'Anyar',
            ])
            ->assertRedirect('/engineer/master?tab=plants');

        $fresh = $plant->fresh();
        $this->assertSame('keep me', $fresh->settings['seeded_block']);
        $this->assertSame('Anyar', $fresh->settings['city']);
    }

    public function test_only_engineer_and_admin_reach_master_data(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $this->actingAs($manager)->get('/engineer/master')->assertForbidden();

        /* admin controls the data too, and reads every section (28 Dec 2026) */
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'sales_sections' => [1]]);
        $this->actingAs($admin)->get('/engineer/master')->assertOk();
    }

    public function test_an_engineer_reads_only_the_customers_of_its_sections(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $scoped = User::factory()->create(['role' => 'engineer', 'is_active' => true, 'sales_sections' => ['1']]);

        $res = $this->actingAs($scoped)->get('/engineer/master?tab=customers');

        $res->assertOk();
        $res->assertSee('PT Bumi Pangan Nusantara');        /* section 1 */
        $res->assertSee('PT Anugrah Tekstil Warna');       /* section 1 */
        $res->assertDontSee('PT Nusantara Karya Kimia');   /* section 3 */
        $res->assertDontSee('PT Griya Sejuk Mandiri');     /* no section */
        $this->assertSame(2, Customer::visibleTo($scoped)->count());
    }

    public function test_plant_and_system_rows_follow_their_customers_section(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $scoped = User::factory()->create(['role' => 'engineer', 'is_active' => true, 'sales_sections' => ['1']]);

        $plants = $this->actingAs($scoped)->get('/engineer/master?tab=plants');
        $plants->assertOk();
        $plants->assertSee('Cikarang Plant');
        $plants->assertDontSee('Bojonegara Plant');
        $this->assertSame(2, Plant::visibleTo($scoped)->count());

        $systems = $this->actingAs($scoped)->get('/engineer/master?tab=systems');
        $systems->assertOk();
        $systems->assertSee('Cooling water — open recirculating');
        $systems->assertDontSee('Make-up water');
        $this->assertSame(3, PlantSystem::visibleTo($scoped)->count());
    }

    public function test_a_record_outside_the_accounts_section_is_not_found(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $scoped = User::factory()->create(['role' => 'engineer', 'is_active' => true, 'sales_sections' => ['1']]);
        $foreign = Customer::where('customer_name', 'PT Nusantara Karya Kimia')->firstOrFail();

        $this->actingAs($scoped)->get('/engineer/master?tab=customers&view=' . $foreign->id)->assertNotFound();
        $this->actingAs($scoped)->get('/engineer/master?tab=customers&edit=' . $foreign->id)->assertNotFound();
        $this->actingAs($scoped)->put("/engineer/master/customers/{$foreign->id}", [
            'customer_name' => $foreign->customer_name, 'sales_sections' => '1',
            'hq_address' => 'x', 'province' => 'x', 'city' => 'x', 'hq_phone_no' => '1',
        ])->assertNotFound();
        $this->actingAs($scoped)->delete("/engineer/master/customers/{$foreign->id}")->assertNotFound();
        $this->assertModelExists($foreign);
    }

    public function test_a_child_list_cannot_be_opened_for_a_foreign_customer(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $scoped = User::factory()->create(['role' => 'engineer', 'is_active' => true, 'sales_sections' => ['1']]);
        $foreign = Customer::where('customer_name', 'PT Nusantara Karya Kimia')->firstOrFail();

        $this->actingAs($scoped)
            ->get('/engineer/master?tab=customers&plants_of=' . $foreign->id)
            ->assertNotFound();
    }

    public function test_an_account_with_no_section_sees_nothing(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $bare = User::factory()->create(['role' => 'engineer', 'is_active' => true, 'sales_sections' => []]);

        $res = $this->actingAs($bare)->get('/engineer/master?tab=customers');
        $res->assertOk();
        $res->assertSee('No records yet');
        $this->assertSame(0, Customer::visibleTo($bare)->count());
        $this->assertSame(0, Plant::visibleTo($bare)->count());
        $this->assertSame(0, PlantSystem::visibleTo($bare)->count());
    }

    public function test_chemicals_are_a_catalogue_and_stay_visible(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $scoped = User::factory()->create(['role' => 'engineer', 'is_active' => true, 'sales_sections' => ['1']]);

        $res = $this->actingAs($scoped)->get('/engineer/master?tab=chemicals');
        $res->assertOk();
        $res->assertSee('376 names');
        /* the dosed count still comes from the plants this account can read */
        $this->assertSame(2, \App\Models\ChemicalInventory::visibleTo($scoped)
            ->where('chemical_name', 'NaOH-48%')->whereNotNull('plant_id')->count());
        $this->assertSame(0, \App\Models\ChemicalInventory::visibleTo($scoped)
            ->where('chemical_name', 'KURITA S-206')->whereNotNull('plant_id')->count());
    }

    public function test_each_program_offers_its_own_chemical_list(): void
    {
        /* CCWS shares OCWS's list (production writes `CCWS:[...A]`); the other
           two are their own, and the three are not the same set. */
        $ocws = \App\Support\ChemicalCatalogue::for('OCWS');
        $ccws = \App\Support\ChemicalCatalogue::for('CCWS');
        $bws = \App\Support\ChemicalCatalogue::for('BWS');
        $ro = \App\Support\ChemicalCatalogue::for('RO');

        $this->assertCount(211, $ocws);
        $this->assertSame($ocws, $ccws, 'CCWS is not a copy, it is the same list');
        $this->assertCount(123, $bws);
        $this->assertCount(48, $ro);
        $this->assertNotSame($ocws, $bws);
        $this->assertNotContains('KURITA H-122 K', $ocws, 'a BWS-only name must not appear in the OCWS picker');
        $this->assertContains('KURITA H-122 K', $bws);
        $this->assertSame([], \App\Support\ChemicalCatalogue::for('NOPE'));
    }

    public function test_the_seed_carries_whole_catalogue_and_only_dosed_names_have_a_plant(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        /* every name the pickers offer is a row; a name a plant doses is held
           once per plant, and every other name is one undosed row — "New" */
        $this->assertSame(376, ChemicalInventory::distinct()->count('chemical_name'));
        $this->assertGreaterThan(376, ChemicalInventory::count(), 'a dosed name is one row per plant');
        $this->assertSame(
            376 - 7,
            ChemicalInventory::whereNull('plant_id')->count(),
            'seven names are dosed by the seed fleet, the rest are registered only'
        );
    }

    public function test_a_name_with_no_plant_and_no_reading_reads_new(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=chemicals');

        $res->assertOk();
        $res->assertSee('ALCON 131');
        $res->assertSee('New');
        $this->assertSame(25, substr_count($res->getContent(), '>New</span>'));
    }

    public function test_a_plant_without_a_submitted_report_still_reads_new(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $chem = ChemicalInventory::where('chemical_name', 'KURIZET S-112')->firstOrFail();
        $plant = Plant::firstOrFail();

        /* assigned to a plant, but every figure is still zero: no report has ever
           written one. The mockup calls this New too, and the distinction is the
           point — "in service" and "integrated" are not the same state. */
        $chem->update(['plant_id' => $plant->id, 'current_stock' => 0, 'strength' => 0]);

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=chemicals&q=ALCON 131');

        $res->assertOk();
        $res->assertSee('New');
        /* one plant, and the row still says New because nothing was written */
        $this->assertSame(1, substr_count($res->getContent(), '>New</span>'));
    }

    public function test_a_name_with_a_real_reading_is_not_new(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $chem = ChemicalInventory::where('chemical_name', 'ALCON 131')->firstOrFail();
        $chem->update(['plant_id' => Plant::firstOrFail()->id, 'current_stock' => 336, 'strength' => 5.4]);

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=chemicals&q=ALCON 131');

        $res->assertOk();
        $res->assertDontSee('>New</span>', false);
    }

    public function test_the_row_names_every_program_that_offers_the_name(): void
    {
        /* NaOH-48% sits in three pickers; the tab must say so rather than pick
           one, which is what a stored `program` column alone would do */
        $this->assertSame(['OCWS', 'CCWS', 'BWS', 'RO'], \App\Support\ChemicalCatalogue::programsOf('NaOH-48%'));
        $this->assertSame(['OCWS', 'CCWS'], \App\Support\ChemicalCatalogue::programsOf('KURITA S-206'));

        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=chemicals&q=NaOH-48%');

        $res->assertSee('OCWS · CCWS · BWS · RO');
    }

    public function test_the_catalogue_tab_offers_no_edit(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $chem = ChemicalInventory::where('chemical_name', 'ALCON 131')->firstOrFail();
        /* a name nobody doses has no plant list to open, so the row stands a
           None tag there; give it a plant and the button appears */
        $none = $this->actingAs($this->engineer())->get('/engineer/master?tab=chemicals');
        $none->assertDontSee('view=' . $chem->id, false);

        $chem->update(['plant_id' => Plant::firstOrFail()->id]);

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=chemicals');

        /* the mockup gives a catalogue row View plants and Delete, and no Edit:
           a name, its unit and its programs are the picker's, not this screen's.
           Asserted on the ACTION CELL, not the whole page: the record-dialog
           script names `a[href*="edit="]` inside its focus-restore code, which
           is a selector, not a link a reader can press. */
        $res->assertSee('view=' . $chem->id, false);
        $res->assertDontSee('Save changes');
        preg_match_all('~<td class="text-right">(.*?)</td>~s', $res->getContent(), $m);
        $this->assertNotEmpty($m[1], 'the action cell must be findable');
        foreach ($m[1] as $cell) {
            $this->assertStringNotContainsString('edit=', $cell, 'a catalogue row must not offer Edit');
        }

        /* and a bookmarked edit URL is ignored rather than served */
        $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=chemicals&edit=' . $chem->id)
            ->assertDontSee('Save changes');
    }

    public function test_a_chemical_name_is_deleted_everywhere_it_is_held(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $chem = ChemicalInventory::where('chemical_name', 'KURITA S-206')->firstOrFail();
        /* the same name is already held at two plants by the seed; the delete
           has to take every copy, and the catalogue only loses one name */
        $this->assertSame(2, ChemicalInventory::where('chemical_name', 'KURITA S-206')->count());

        $this->actingAs($this->engineer())
            ->delete("/engineer/master/chemicals/{$chem->id}")
            ->assertRedirect('/engineer/master?tab=chemicals');

        $this->assertSame(0, ChemicalInventory::where('chemical_name', 'KURITA S-206')->count());
        $this->assertSame(375, ChemicalInventory::distinct()->count('chemical_name'));
    }

    public function test_the_status_and_coverage_answer_in_words(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $plant = Plant::firstOrFail();
        $chem = ChemicalInventory::where('chemical_name', 'ALCON 131')->firstOrFail();

        /* nothing holds it yet: Status speaks and Coverage says None, because a
           dash for "nothing abnormal" reads as no data rather than a clean bill */
        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=chemicals&q=ALCON 131');
        $res->assertSee('Normal');
        $res->assertSee('None');

        /* one plant, abnormal and below the three-day line */
        $chem->update([
            'plant_id' => $plant->id, 'current_stock' => 10, 'strength' => 1.5, 'status' => 'Abnormal',
        ]);

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=chemicals&q=ALCON 131');

        $res->assertSee('1 Abnormal');
        $res->assertSee('Low stock');
    }

    public function test_the_chemical_panel_lists_every_plant_that_doses_it(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $chem = ChemicalInventory::where('chemical_name', 'KURITA S-206')->firstOrFail();

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=chemicals&view=' . $chem->id);

        $res->assertOk();
        /* the seed doses this name at two plants, each with its own reading —
           the heading counts systems AND plants, as the mockup does */
        $res->assertSee('dose this chemical at');
        $res->assertSee('2 plants');
        $res->assertSee('Bojonegara Plant');
        $res->assertSee('Cikampek Plant');
    }

    public function test_a_name_nobody_doses_says_so_in_the_panel(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $chem = ChemicalInventory::where('chemical_name', 'ALCON 131')->firstOrFail();

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=chemicals&view=' . $chem->id);

        $res->assertOk();
        /* the panel says the name has no plant rather than an empty table */
        $res->assertSee('No plant doses');
    }

    public function test_the_filter_narrows_each_tab_by_its_own_question(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        /* chemicals are filtered by the plant that doses the name, not by the
           program column — the program is already a column of its own */
        $res = $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=chemicals&filter=' . urlencode('Bojonegara Plant'));

        $res->assertOk();
        $res->assertSee('NaOH-48%');
        $res->assertDontSee('KURITA H-122 K');

        $res->assertSee('All plants');

        /* plants are filtered by their owner */
        $res = $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=plants&filter=' . urlencode('PT Bumi Pangan Nusantara'));

        $res->assertSee('Gresik Plant');
        $res->assertDontSee('Bojonegara Plant');
    }

    public function test_a_filter_with_nothing_behind_it_says_so_and_offers_the_way_back(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $res = $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=customers&filter=' . urlencode('No Such Industry'));

        $res->assertSee('No records in industry No Such Industry');
        $res->assertSee('Clear the filter');
    }

    public function test_adding_a_chemical_name_registers_it_without_inventing_a_reading(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $this->actingAs($this->engineer())
            ->post('/engineer/master/chemicals', [
                'chemical_name' => 'KURITA TEST-X1',
                'unit' => 'liter',
                'programs' => ['RO'],
            ])
            ->assertRedirect('/engineer/master?tab=chemicals');

        $chem = ChemicalInventory::where('chemical_name', 'KURITA TEST-X1')->sole();
        $this->assertSame('liter', $chem->unit);
        $this->assertNull($chem->plant_id, 'a new name is registered, not assigned');
        $this->assertSame(0.0, (float) $chem->current_stock, 'no report has written a figure yet');

        $res = $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=chemicals&q=KURITA TEST-X1');

        $res->assertSee('New');
        $res->assertSee('Added: KURITA TEST-X1.');
    }

    public function test_a_unit_outside_the_picker_is_refused(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $this->actingAs($this->engineer())
            ->from('/engineer/master?tab=chemicals&add=1')
            ->post('/engineer/master/chemicals', ['chemical_name' => 'Whatever', 'unit' => 'kgs'])
            ->assertSessionHasErrors('unit');

        $this->assertSame(0, ChemicalInventory::where('chemical_name', 'Whatever')->count());
    }

    public function test_a_chemical_can_belong_to_several_treatment_programs(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        /* one name, three pickers — the case a single-program column could not
           hold, and the reason the field is a list */
        $this->addNameWithPrograms('KURITA MULTI-1', ['OCWS', 'BWS', 'RO']);

        $chem = ChemicalInventory::where('chemical_name', 'KURITA MULTI-1')->sole();
        $this->assertSame(['OCWS', 'BWS', 'RO'], $chem->programs);

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=chemicals&q=KURITA MULTI-1');
        $res->assertSee('OCWS · BWS · RO');
    }

    public function test_a_chemical_with_no_treatment_program_is_refused(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        /* a chemical that belongs to no catalogue is one no system's picker can
           offer — the list is what makes the name reachable */
        $this->actingAs($this->engineer())
            ->from('/engineer/master?tab=chemicals&add=1')
            ->post('/engineer/master/chemicals', ['chemical_name' => 'Orphan-1', 'unit' => 'kg', 'programs' => []])
            ->assertSessionHasErrors('programs');

        $this->assertSame(0, ChemicalInventory::where('chemical_name', 'Orphan-1')->count());
    }

    private function addNameWithPrograms(string $name, array $programs): void
    {
        $this->actingAs($this->engineer())
            ->post('/engineer/master/chemicals', ['chemical_name' => $name, 'unit' => 'kg', 'programs' => $programs])
            ->assertRedirect('/engineer/master?tab=chemicals');
    }

    public function test_every_row_of_the_customer_popup_opens_that_plant(): void
    {
        /* The whole plant row is a BUTTON in the mockup
           (`<button class="plantrow" data-act="open-plant">`, master.html:2769),
           not just the word "View" inside it. So the row's href has to carry
           `plants_of` — the parameter the controller keys the panel on — or the
           click lands on `?tab=customers&view_plant=N` and the controller
           renders no panel at all. That is exactly what it did: clicking a row
           measured `heads:[]`. */
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::whereHas('plants')->firstOrFail();
        $plant = $customer->plants()->firstOrFail();

        $html = $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=customers&plants_of=' . $customer->id)
            ->assertOk()->getContent();

        preg_match('/<a class="plantrow[^"]*" href="([^"]+)"/', $html, $m);
        $this->assertNotEmpty($m[1] ?? null, 'the plant row is not a link at all');

        $href = html_entity_decode($m[1]);
        $this->assertStringContainsString('plants_of=' . $customer->id, $href);
        $this->assertStringContainsString('view_plant=' . $plant->id, $href);

        /* and following it really renders the plant panel */
        $this->actingAs($this->engineer())
            ->get($href)
            ->assertOk()
            ->assertSee('Site')->assertSee('Location')->assertSee('PICs')
            ->assertSee($plant->plant_name);
    }

    public function test_the_popup_close_buttons_leave_the_popup_instead_of_reopening_it(): void
    {
        /* Two different addresses, and confusing them broke Close twice over:
           the row needs `plants_of` so its `view_plant` link lands on a panel,
           and Close needs it GONE so pressing it actually closes. Carrying
           `plants_of` on the Close href re-opened the panel being closed. */
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::whereHas('plants')->firstOrFail();

        $panelUrl = '/engineer/master?tab=customers&plants_of=' . $customer->id;

        /* 1. the panel's own Close and ✕ go to the plain table */
        $html = $this->actingAs($this->engineer())->get($panelUrl)->assertOk()->getContent();
        preg_match('/<div class="mfoot">.*?<a href="([^"]+)"/s', $html, $m);
        $this->assertNotEmpty($m[1] ?? null, 'the panel has no Close link');
        $close = html_entity_decode($m[1]);
        $this->assertStringNotContainsString('plants_of', $close);
        $this->actingAs($this->engineer())->get($close)->assertOk()
            ->assertDontSee('id="childDlg"', false);

        /* 2. the planted row keeps it */
        preg_match('/<a class="plantrow[^"]*" href="([^"]+)"/', $html, $r);
        $this->assertStringContainsString('plants_of=' . $customer->id, html_entity_decode($r[1]));

        /* 3. the same for the systems panel */
        $plant = Plant::whereHas('systems')->firstOrFail();
        $sysUrl = '/engineer/master?tab=plants&systems_of=' . $plant->id;
        $sysHtml = $this->actingAs($this->engineer())->get($sysUrl)->assertOk()->getContent();
        preg_match('/<div class="mfoot">.*?<a href="([^"]+)"/s', $sysHtml, $s);
        $sysClose = html_entity_decode($s[1] ?? '');
        $this->assertStringNotContainsString('systems_of', $sysClose, 'Close would reopen the systems panel');
    }

    public function test_every_row_of_the_plant_popup_opens_that_system(): void
    {
        /* Same shape one level down: the whole system row is the door into the
           system's five tabs (master.html:2653, `syslist` / `.sysrow`). */
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $plant = Plant::whereHas('systems')->firstOrFail();
        $system = $plant->systems()->firstOrFail();

        $html = $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=plants&systems_of=' . $plant->id)
            ->assertOk()->getContent();

        /* the panel lists the site's systems BY NAME, so the first row is the
           alphabetically first — the test has to read the same order the panel
           writes, not the order the database happens to return */
        $system = $plant->systems()->orderBy('name')->firstOrFail();

        preg_match('/<a class="sysrow[^"]*" href="([^"]+)"/', $html, $m);
        $this->assertNotEmpty($m[1] ?? null, 'the system row is not a link at all');

        $href = html_entity_decode($m[1]);
        $this->assertStringContainsString('tab=systems', $href);
        $this->assertStringContainsString('view=' . $system->id, $href);
    }

    public function test_a_plant_row_inside_the_customer_popup_opens_that_plants_panel(): void
    {
        /* The mockup's customer popup sends a row to `openPlantViewDlg`
           (master.html:1988) — the site's own record — not straight to its
           systems, which is one click further and would skip the record the row
           names. */
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::whereHas('plants')->firstOrFail();
        $plant = $customer->plants()->firstOrFail();

        $res = $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=customers&plants_of=' . $customer->id . '&view_plant=' . $plant->id);

        $res->assertOk();
        $res->assertSee('id="childTitle"', false);
        /* the panel reads the PLANT, in the form's own groups */
        $res->assertSee('Site');
        $res->assertSee('Street address');
        $res->assertSee('Plant phone number');
        $res->assertSee($plant->plant_address);
        $res->assertSee($plant->plant_name);
        /* and the customer popup's rows point at it */
        $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=customers&plants_of=' . $customer->id)
            ->assertOk()
            ->assertSee('view_plant=' . $plant->id, false);
    }

    public function test_each_tab_offers_exactly_the_row_actions_the_mockup_draws(): void
    {
        /* One row, one set of buttons, compared tab by tab against the mockup's
           own `btn()` calls:
             Customers  Edit · Plants · Delete        (master.html:1281)
             Plants     Edit · View · Systems · Delete (1304)
             Systems    Edit · View · Delete           (1325)
             Chemicals  [None | View plants] AND Delete, always  (master.html:1451-1455)
           An extra View on Customers answered a question the row already prints.

           The Chemicals row is TWO controls, not one that replaces the other:
           the mockup draws
             (n ? btn('View plants') : '<span class="tag none">None</span>') + btn('Delete')
           so the tag swaps with VIEW and Delete is unconditional. An earlier
           build read an "or" there and rendered Delete only for an undosed
           name, which hid the button on 375 of 376 rows. */
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $actor = fn () => $this->actingAs($this->engineer());

        $rowButtons = function (string $tab) use ($actor) {
            $html = $actor()->get('/engineer/master?tab=' . $tab)->assertOk()->getContent();
            preg_match('/<tbody>(.*?)<\/tbody>/s', $html, $m);
            preg_match('/<td[^>]*>\s*<div class="flex flex-nowrap.*?<\/td>/s', $m[1] ?? '', $r);

            /* the action cell also prints the `None` tag for an undosed name,
               so a text-only read has to count it as one of the controls */
            preg_match_all('/aria-label="(Edit|View|Plants|Systems|Delete|View plants)"|class="badge[^"]*"[^>]*>None</', $r[0] ?? '', $lbl);
            return array_map(fn ($v) => $v === '' ? 'None' : $v, $lbl[1]);
        };

        /* View is offered on every tab, customers included (user, 29 Dec 2026):
           the row prints the short fields, the panel is where the record's PICs
           and additional fields can be read without opening Edit. */
        $this->assertSame(['Edit', 'View', 'Plants', 'Delete'], $rowButtons('customers'));
        $this->assertSame(['Edit', 'View', 'Systems', 'Delete'], $rowButtons('plants'));
        $this->assertSame(['Edit', 'View', 'Delete'], $rowButtons('systems'));
        /* A seeded name is dosed by nothing, so its row is the tag AND Delete —
           the one shape this regression hid. */
        $this->assertSame(['None', 'Delete'], $rowButtons('chemicals'));
    }

    public function test_a_dosed_chemical_row_shows_view_plants_and_still_offers_delete(): void
    {
        /* The other half of the mockup's action cell (master.html:1451-1455):
           once a plant doses the name the tag becomes "View plants", and Delete
           stays put. The earlier build swapped the two, so the busiest row on
           the catalogue was the one row a name could not be removed from. */
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $dosed = ChemicalInventory::query()
            ->select('chemical_name')->groupBy('chemical_name')
            ->havingRaw('COUNT(*) > 1')->value('chemical_name');
        $this->assertNotNull($dosed, 'the seed has no name carried by two plants');

        $html = $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=chemicals&q=' . urlencode($dosed))
            ->assertOk()->getContent();

        preg_match('/<tbody>(.*?)<\/tbody>/s', $html, $m);
        preg_match_all('/aria-label="(Edit|View|Plants|Systems|Delete|View plants)"|>View plants</', $m[1] ?? '', $lbl);
        $buttons = array_map(fn ($v) => $v === '' ? 'View plants' : $v, $lbl[1]);
        $this->assertContains('View plants', $buttons);
        $this->assertContains('Delete', $buttons, 'a dosed name lost its Delete button');
    }

    public function test_a_customer_row_offers_its_plants_and_its_delete_names_the_cascade(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::where('customer_name', 'PT Nusantara Karya Kimia')->firstOrFail();

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=customers');

        /* Plants opens a POPUP holding this customer's sites, not the Plants tab
           filtered to it: the reader is asking about this row, and a jump to
           another tab answers a question about the next screen instead
           (mockup master.html:3300, `openCustomerPlantsDlg`). */
        $res->assertSee('plants_of=' . $customer->id, false);
        /* the cascade sentence now rides on the form's data-confirm-body, so
           the dialog can say what goes with the record before it deletes */
        $res->assertSee('Its 1 plant and 2 systems go with it');
        $this->assertSame(2, $customer->systems()->count());
    }

    public function test_the_plants_button_opens_a_popup_of_that_customers_sites(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::where('customer_name', 'PT Nusantara Karya Kimia')->firstOrFail();
        $plant = $customer->plants()->firstOrFail();

        $res = $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=customers&plants_of=' . $customer->id);

        $res->assertOk();
        $res->assertSee('id="childDlg"', false);
        /* the site belongs to this customer and is named in the panel */
        $res->assertSee($plant->plant_name);
        /* the panel says how many plants the customer holds */
        $n = $customer->plants()->count();
        $res->assertSee($n . ' ' . \Illuminate\Support\Str::plural('plant', $n) . ' under this customer.');

        /* a customer with no plants says so rather than showing an empty list */
        $bare = Customer::create(['customer_name' => 'ZZ Bare Customer', 'sales_sections' => ['3']]);
        $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=customers&plants_of=' . $bare->id)
            ->assertOk()
            ->assertSee('No plant under this customer yet.');
        $bare->delete();
    }

    public function test_the_systems_button_opens_a_popup_of_that_plants_systems(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $plant = Plant::has('systems')->firstOrFail();

        $res = $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=plants&systems_of=' . $plant->id);

        $res->assertOk();
        $res->assertSee('id="childDlg"', false);
        $res->assertSee($plant->systems()->orderBy('name')->first()->name);
        $res->assertSee('configured at this site.');

        $bare = Plant::create([
            'customer_id' => $plant->customer_id,
            'plant_name' => 'ZZ Bare Plant',
            'settings' => ['province' => 'Banten', 'city' => 'Anyar'],
        ]);
        $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=plants&systems_of=' . $bare->id)
            ->assertOk()
            ->assertSee('No system configured at this site yet.');
        $bare->delete();
    }

    public function test_a_tax_number_typed_into_the_customer_form_is_saved(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::firstOrFail();

        $this->actingAs($this->engineer())
            ->put("/engineer/master/customers/{$customer->id}", [
                'customer_name' => $customer->customer_name,
                'sales_sections' => '3',
                'hq_address' => 'Jl. Raya 1',
                'province' => 'Banten',
                'city' => 'Anyer',
                'hq_phone_no' => '021000111',
                'tax_no' => '01.234.567.8-901.000',
            ])
            ->assertRedirect('/engineer/master?tab=customers');

        $this->assertSame('01.234.567.8-901.000', $customer->fresh()->tax_no);
    }

    public function test_a_customers_pics_roster_and_extra_fields_are_saved(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::firstOrFail();
        /* a real person the section carries — the roster copies their name and
           mail from the login, so there is no free-text box left to test */
        $salesOne = User::factory()->create([
            'name' => 'Sales One',
            'email' => 's1@x.com',
            'role' => 'engineer',
            'sales_sections' => [3],
        ]);

        $this->actingAs($this->engineer())
            ->put("/engineer/master/customers/{$customer->id}", [
                'customer_name' => $customer->customer_name,
                'sales_sections' => '3',
                'hq_address' => 'Jl. Raya 1',
                'province' => 'Banten',
                'city' => 'Anyer',
                'hq_phone_no' => '021000111',
                'pics' => [
                    ['name' => 'Mr Anom', 'email' => 'anom@x.com', 'phone_number' => '021000', 'department_name' => 'Utility', 'is_primary' => '1'],
                    ['name' => 'Ms Rina', 'email' => 'rina@x.com', 'phone_number' => '021001', 'department_name' => 'Production', 'title' => 'Supervisor'],
                    /* a row the reader opened and abandoned is not a contact */
                    ['name' => '', 'email' => ''],
                ],
                /* A roster entry is a TICKED person, not typed text: the form
                   posts the id of somebody the chosen sales section carries
                   (mockup/master.html:2229-2247). `Sales One` is a real login
                   here, and a row that names nobody is not a roster entry. */
                'roster' => [
                    ['user_id' => $salesOne->id],
                    ['user_id' => ''],
                ],
                'custom' => [
                    ['field' => 'Payment terms', 'value' => 'Net 30'],
                    ['field' => '', 'value' => ''],
                ],
            ])
            ->assertRedirect('/engineer/master?tab=customers');

        $fresh = $customer->fresh()->load('pics', 'salesTeams');
        $this->assertSame(['Mr Anom', 'Ms Rina'], $fresh->pics->pluck('name')->all());
        $this->assertTrue((bool) $fresh->pics->firstWhere('name', 'Mr Anom')->is_primary);
        /* the roster keeps a COPY of the person's name, taken from the login
           rather than from a box, so the two can never disagree */
        $this->assertSame([$salesOne->name], $fresh->salesTeams->pluck('name')->all());
        $this->assertSame($salesOne->id, $fresh->salesTeams->first()->user_id);
        $this->assertSame([['field' => 'Payment terms', 'value' => 'Net 30']], $fresh->custom_fields);

        /* a second save REPLACES the lists rather than appending: a contact has
           no meaning outside the record it hangs off */
        $this->actingAs($this->engineer())
            ->put("/engineer/master/customers/{$customer->id}", [
                'customer_name' => $customer->customer_name,
                'sales_sections' => '3',
                'hq_address' => 'Jl. Raya 1',
                'province' => 'Banten',
                'city' => 'Anyer',
                'hq_phone_no' => '021000111',
                'pics' => [['name' => 'Only One', 'email' => 'one@x.com', 'phone_number' => '021', 'department_name' => 'Utility', 'is_primary' => '1']],
                'roster' => [],
                'custom' => [],
            ])
            ->assertRedirect('/engineer/master?tab=customers');

        $again = $customer->fresh()->load('pics', 'salesTeams');
        $this->assertSame(['Only One'], $again->pics->pluck('name')->all());
        $this->assertCount(1, \DB::table('customer_pics')->where('customer_id', $customer->id)->get());
        $this->assertSame(0, $again->salesTeams->count());
        $this->assertSame([], $again->custom_fields);
    }

    public function test_a_customer_with_two_primary_pics_keeps_one(): void
    {
        /* Two ticks is not "both": it is a record with two answers to "who do I
           call this company through". The first ticked row wins. */
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::firstOrFail();

        $this->actingAs($this->engineer())
            ->put("/engineer/master/customers/{$customer->id}", [
                'customer_name' => $customer->customer_name,
                'sales_sections' => '3',
                'hq_address' => 'Jl. Raya 1',
                'province' => 'Banten',
                'city' => 'Anyer',
                'hq_phone_no' => '021000111',
                'pics' => [
                    ['name' => 'A', 'email' => 'a@x.com', 'phone_number' => '021', 'department_name' => 'Utility', 'is_primary' => '1'],
                    ['name' => 'B', 'email' => 'b@x.com', 'phone_number' => '022', 'department_name' => 'Production', 'is_primary' => '1'],
                ],
            ])
            ->assertRedirect('/engineer/master?tab=customers');

        $pics = $customer->fresh()->pics;
        $this->assertCount(1, $pics->where('is_primary', true));
        $this->assertSame('A', $pics->firstWhere('is_primary', true)->name);
    }

    public function test_a_pic_without_a_way_to_reach_them_is_refused(): void
    {
        /* The mockup marks four boxes required and Title alone optional
           (master.html:2117-2136), and its own Save PIC refuses with
           "Required: email, department, contact number." (master.html:2311-2316).
           A name with no way to reach the person is not a contact. */
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::firstOrFail();

        $this->actingAs($this->engineer())
            ->put("/engineer/master/customers/{$customer->id}", [
                'customer_name' => $customer->customer_name,
                'sales_sections' => '3',
                'hq_address' => 'Jl. Raya 1',
                'province' => 'Banten',
                'city' => 'Anyer',
                'hq_phone_no' => '021000111',
                'pics' => [['name' => 'No Reach', 'title' => 'Supervisor']],
            ])
            ->assertSessionHasErrors(['pics.0.email', 'pics.0.phone_number', 'pics.0.department_name']);

        /* an ABANDONED row is still not a contact, and must not block a save
           the reader never asked for */
        $this->actingAs($this->engineer())
            ->put("/engineer/master/customers/{$customer->id}", [
                'customer_name' => $customer->customer_name,
                'sales_sections' => '3',
                'hq_address' => 'Jl. Raya 1',
                'province' => 'Banten',
                'city' => 'Anyer',
                'hq_phone_no' => '021000111',
                'pics' => [['name' => '']],
            ])
            ->assertRedirect('/engineer/master?tab=customers');
    }

    public function test_the_customer_edit_form_shows_the_province_and_city_it_holds(): void
    {
        /* Both are real columns on `customers`, but the reader that served the
           PLANT's province/city out of `settings` was answering for both tabs —
           measured, every Edit Customer opened with both boxes blank and the
           browser refused the save with "Please fill out this field" on two
           fields the record already held. */
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $customer = Customer::where('province', '!=', '')->whereNotNull('province')->firstOrFail();
        $this->assertNotEmpty($customer->province);
        $this->assertNotEmpty($customer->city);

        $res = $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=customers&edit=' . $customer->id);

        $res->assertOk();
        $res->assertSee('id="f-province"', false);
        /* the box is painted with the record's own value */
        $res->assertSee('value="' . e($customer->province) . '"', false);
        $res->assertSee('value="' . e($customer->city) . '"', false);
    }

    public function test_the_system_editor_is_a_five_tab_drawer(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=systems&add=1');

        $res->assertOk();
        $res->assertSee('Add water system');
        $res->assertSee('data-se="operating"', false);
        $res->assertSee('data-se="kpi"', false);
        /* the centred dialog belongs to the other three tabs — a system that
           opened one would have lost the tab row entirely */
        $res->assertDontSee('id="recordDlg"', false);
    }

    public function test_a_make_up_system_saves_no_dosed_loop_blocks(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $plant = Plant::firstOrFail();

        $this->actingAs($this->engineer())
            ->post('/engineer/master/systems', [
                'plant_id' => $plant->id,
                'system_type' => 'OCWS',
                'name' => 'Permeate line',
                'is_make_up' => '1',
                'is_active' => '1',
                /* posted on purpose: a crafted form could send them, and a
                   make-up system has no dosed loop to describe */
                'operating' => ['circulation_rate' => '999'],
                'chem_sets' => [['name' => 'KURITA S-206', 'method' => 'Continue']],
                'water' => ['params' => ['turbidity_ftu' => ['on' => '1', 'hi' => '5']]],
                'monitoring_units' => ['BlackBox - Online Fouling Monitoring System'],
            ])
            ->assertRedirect('/engineer/master?tab=systems');

        $system = PlantSystem::where('name', 'Permeate line')->firstOrFail();
        $this->assertTrue($system->is_make_up);
        $this->assertArrayNotHasKey('operating', $system->settings);
        $this->assertArrayNotHasKey('chemical_information', $system->settings);
        /* the three tabs it does keep are saved */
        $this->assertSame('5', (string) $system->settings['water']['params']['turbidity_ftu']['hi']);
        /* a unit from another program's catalogue is not stored */
        $this->assertSame([], $system->monitoring_units);
    }

    /**
     * ── three bugs found by audit, 25 Dec 2026 ──────────────────────────────
     * Each one had the same shape: the drawer looked right, and the save path
     * quietly disagreed with it.
     */

    public function test_unticking_a_water_parameter_removes_it_on_edit(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $system = PlantSystem::where('is_coc_benchmark', true)->firstOrFail();
        $before = array_keys($system->settings['water']['params']);
        $this->assertContains('turbidity_ftu', $before);

        /* every parameter except turbidity stays ticked — an unticked one is
           simply not posted, which is how the drawer says "not tested" */
        $params = [];
        foreach (array_diff($before, ['turbidity_ftu']) as $k) {
            $params[$k] = ['on' => '1', 'lo' => '', 'hi' => ''];
        }

        $this->actingAs($this->engineer())
            ->put("/engineer/master/systems/{$system->id}", [
                'plant_id' => $system->plant_id,
                'name' => $system->name,
                'system_type' => $system->system_type,
                'is_active' => '1',
                'water' => ['params' => $params],
            ])
            ->assertRedirect('/engineer/master?tab=systems');

        $after = array_keys($system->fresh()->settings['water']['params']);
        $this->assertNotContains('turbidity_ftu', $after, 'an unticked parameter must be gone, not merged back');
        $this->assertCount(count($before) - 1, $after);
    }

    public function test_a_required_operating_field_is_refused_when_the_tab_is_sent_blank(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $system = PlantSystem::where('system_type', 'OCWS')->where('is_make_up', false)->firstOrFail();

        /* the drawer always posts the tab; a blank circulation rate is what the
           mockup refuses (master.html:4084) */
        $this->actingAs($this->engineer())
            ->from('/engineer/master?tab=systems&edit=' . $system->id)
            ->put("/engineer/master/systems/{$system->id}", [
                'plant_id' => $system->plant_id,
                'name' => $system->name,
                'system_type' => 'OCWS',
                'is_active' => '1',
                'operating' => ['forced_blowdown_setting' => 'Continuous'],
            ])
            ->assertSessionHasErrors('operating.circulation_rate');

        /* and a submission that does not carry the tab at all is not judged on it */
        $this->actingAs($this->engineer())
            ->put("/engineer/master/systems/{$system->id}", [
                'plant_id' => $system->plant_id,
                'name' => 'Renamed without touching Operating',
                'system_type' => 'OCWS',
                'is_active' => '1',
            ])
            ->assertRedirect('/engineer/master?tab=systems');
    }

    public function test_the_parameter_count_follows_the_saved_water_block(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $system = PlantSystem::where('is_coc_benchmark', true)->firstOrFail();

        $this->assertSame(
            count($system->settings['water']['params']),
            $system->parameterCount(),
            'the count must read the block the editor writes'
        );
    }

    public function test_the_monitoring_cards_survive_a_save(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $plant = Plant::firstOrFail();
        $unit = \App\Support\SystemConfig::monitoringUnits('OCWS')[0];

        $this->actingAs($this->engineer())
            ->post('/engineer/master/systems', [
                'plant_id' => $plant->id,
                'system_type' => 'OCWS',
                'name' => 'Monitored tower',
                'is_active' => '1',
                'monitoring_units' => [$unit],
            ])
            ->assertRedirect('/engineer/master?tab=systems');

        $system = PlantSystem::where('name', 'Monitored tower')->firstOrFail();
        $this->assertSame([$unit], $system->monitoring_units);

        /* and the tick comes back when the drawer is opened again — the card
           reads `.on` from the same column the save wrote */
        $res = $this->actingAs($this->engineer())
            ->get('/engineer/master?edit=' . $system->id . '&tab=systems');
        $res->assertOk();
        $this->assertStringContainsString('mon-card on', $res->getContent());
    }

    public function test_a_ticked_parameter_with_no_limits_still_arrives_as_an_object(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $plant = Plant::firstOrFail();

        $this->actingAs($this->engineer())
            ->post('/engineer/master/systems', [
                'plant_id' => $plant->id,
                'system_type' => 'OCWS',
                'name' => 'Bare tick tower',
                'is_active' => '1',
                'water' => ['params' => [
                    'turbidity_ftu' => ['on' => '1', 'lo' => '', 'hi' => ''],
                    'ph_at_25_c' => ['on' => '1', 'lo' => '7.25', 'hi' => '8.5'],
                ]],
            ])
            ->assertRedirect('/engineer/master?tab=systems');

        $rows = PlantSystem::where('name', 'Bare tick tower')->firstOrFail()
            ->settings['water']['params'];

        /* both are ticked, and both survive the round trip. The bare one keeps
           `trace: false` so it reaches the column as an object — `[]` would read
           back as "this parameter has no row at all". */
        $this->assertSame(['trace' => false], $rows['turbidity_ftu']);
        $this->assertSame(['lo' => 7.25, 'hi' => 8.5], $rows['ph_at_25_c']);
    }

    public function test_an_untouched_chemical_set_never_blocks_the_save(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $plant = Plant::firstOrFail();

        /* The form opens with an empty "Set 1". Its name picker used to be
           painted `required` while the panel was `hidden`, so the browser
           refused to submit and printed its tooltip on a control nobody could
           see — Save was a no-op, with no message and no request reaching the
           server. A system with no chemical to dose must still save. */
        $res = $this->actingAs($this->engineer())
            ->get('/engineer/master?add=1&tab=systems&system_type=OCWS');
        $res->assertOk();
        $html = $res->getContent();

        $this->assertStringContainsString('data-set-empty="1"', $html);
        $this->assertStringNotContainsString(
            'data-chem-name class="field" required',
            $html,
            'the empty set must not carry a required name picker'
        );

        $this->actingAs($this->engineer())
            ->post('/engineer/master/systems', [
                'plant_id' => $plant->id,
                'system_type' => 'OCWS',
                'name' => 'No chemical tower',
                'is_active' => '1',
            ])
            ->assertRedirect('/engineer/master?tab=systems');

        $this->assertDatabaseHas('plant_systems', ['name' => 'No chemical tower']);
    }

    public function test_a_second_chemical_set_is_saved_with_its_method_and_figures(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $plant = Plant::firstOrFail();

        $this->actingAs($this->engineer())
            ->post('/engineer/master/systems', [
                'plant_id' => $plant->id,
                'system_type' => 'OCWS',
                'name' => 'Two set tower',
                'is_active' => '1',
                'chem_sets' => [
                    ['name' => 'KURIZET S-112', 'method' => 'Slugdose', 'freq' => '1x/week', 'dosage' => '12.5'],
                    ['name' => 'KURIZET S-117 S (CAN)', 'method' => 'Continue', 'pump' => '8', 'tank' => '200'],
                ],
            ])
            ->assertRedirect('/engineer/master?tab=systems');

        $sets = PlantSystem::where('name', 'Two set tower')->firstOrFail()
            ->settings['chemical_information'];

        $this->assertCount(2, $sets);
        /* BOTH sets keep their own method and their own figures. Measured
           before the per-panel listener: a set added in the drawer saved a
           name and nothing else, because its method picker never unlocked. */
        $this->assertSame('Slugdose', $sets[0]['method']);
        $this->assertSame(12.5, $sets[0]['dosage']);
        $this->assertSame('Continue', $sets[1]['method']);
        $this->assertSame(8, $sets[1]['pump']);
        $this->assertSame(200, $sets[1]['tank']);
    }

    public function test_the_chemical_tab_pages_at_twenty_five(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=chemicals');

        $res->assertOk();
        /* one `<tr data-row …>` per record on the page; the header row is a
           `<tr>` without the attribute. Matched by its prefix because the row
           also carries `data-id`, which the focus-return script needs. */
        $this->assertSame(25, substr_count($res->getContent(), '<tr data-row'));
        $res->assertSee('of 376');
    }

    /**
     * A refusal has to be READABLE. The banner used to be rendered by the
     * layout, in `.page`, under a `position:fixed` dialog — measured in Orca:
     * "Please complete required field: Circulation rate." sat at y=178 with the
     * dialog's opaque body painted over it, so a refused save looked like a
     * button that did nothing. Each panel owns its own copy now, and the layout
     * must not print a second one on these routes.
     */
    public function test_a_refused_save_prints_its_message_inside_the_panel(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $customer = $this->actingAs($this->engineer())
            ->post('/engineer/master/customers', [])
            ->assertSessionHasErrors('customer_name');

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=customers&add=1');
        $res->assertOk();
        $html = $res->getContent();

        $this->assertSame(1, substr_count($html, 'class="alert-error'), 'one banner, not a second one from the layout');
        /* the one banner is inside the dialog, not in the page behind it */
        $dlgAt = strpos($html, 'id="recordDlg"');
        $errAt = strpos($html, 'class="alert-error');
        $this->assertNotFalse($dlgAt);
        $this->assertGreaterThan($dlgAt, $errAt);
    }

    /**
     * The system drawer is a second panel with its own copy — the table page
     * behind it must not print one either.
     */
    public function test_the_drawer_prints_its_own_refusal_and_the_page_does_not(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $this->actingAs($this->engineer())
            ->post('/engineer/master/systems', [])
            ->assertSessionHasErrors();

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=systems&add=1');
        $res->assertOk();
        $html = $res->getContent();

        $this->assertSame(1, substr_count($html, 'class="alert-error'));
        $this->assertGreaterThan(strpos($html, 'id="systemDrawer"'), strpos($html, 'class="alert-error'));
    }

    /**
     * `--sb` is measured in `<head>`, before the first paint. It used to be
     * written by the deferred module after the page had already laid out with
     * the 10px guess, and that one-pixel correction is the "buttons jump right
     * for an instant" on every load. The measuring script has to be in the
     * head; app.js keeps owning the resize case.
     */
    public function test_the_scrollbar_width_is_measured_before_the_first_paint(): void
    {
        $html = $this->actingAs($this->engineer())
            ->get('/engineer/master?tab=systems')->getContent();

        $head = substr($html, 0, strpos($html, '</head>'));
        $this->assertStringContainsString("setProperty('--sb'", $head);
        $this->assertStringContainsString('overflow:scroll', $head);
    }

    /**
     * Pagination links carry the list state only. `withQueryString()` copied
     * `add`/`view`/`edit` into every page URL, so page 2 re-opened a popup.
     */
    public function test_page_links_do_not_reopen_the_popup(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $c = $this->engineer();
        $res = $this->actingAs($c)->get('/engineer/master?tab=chemicals&add=1');
        $res->assertOk();
        $html = $res->getContent();

        preg_match_all('/href="([^"]*page=\d+[^"]*)"/', $html, $m);
        $this->assertNotEmpty($m[1], 'no page links rendered');
        foreach ($m[1] as $href) {
            $this->assertStringNotContainsString('add=', $href);
            $this->assertStringContainsString('tab=chemicals', $href);
        }
    }

    /**
     * The search form must not raise the full-page splash. panel.js swaps the
     * table in place and returns, so the submit never navigates — and nothing
     * ever calls `splash.hide()`. Measured in Orca: after searching, `#splash`
     * sat at `class="splash is-loading"`, `opacity: 1`, z-index 90, covering
     * the results that had already arrived; only a manual refresh cleared it.
     * `data-no-splash` is app.js's own opt-out (app.js:141).
     */
    public function test_the_search_form_opts_out_of_the_loading_splash(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        $res = $this->actingAs($this->engineer())->get('/engineer/master?tab=chemicals');
        $res->assertOk();

        $html = $res->getContent();
        $this->assertMatchesRegularExpression(
            '/<form[^>]*method="GET"[^>]*data-no-splash/',
            $html,
            'the panel search form carries no data-no-splash, so its submit raises the splash and never lowers it'
        );
    }
}
