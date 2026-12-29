<?php

namespace Database\Seeders;

use App\Models\ChemicalInventory;
use App\Models\Customer;
use App\Models\Plant;
use App\Models\PlantSystem;
use App\Support\CatalogueSeed;
use App\Support\ChemicalCatalogue;
use App\Support\ReferenceSeed;
use App\Support\SystemConfig;
use Illuminate\Database\Seeder;

/**
 * Dummy master data that SIMULATES the states the Master data screen can be in
 * (28 Dec 2026, user: "data dummy baru yang mensimulasikan semua kondisi agar
 * semua terlihat gambarannya seperti status yang jelek atau bagus atau biasa
 * saja").
 *
 * The fleet is FICTIONAL — no real customer, plant or mill is named here. The
 * chemical catalogue is NOT part of this fixture: the 376 names are the
 * production picker list (`ChemicalCatalogue`) and stay exactly as they were;
 * only the seven dosed names keep their stock readings, re-pointed at the new
 * plants/systems so the ledger still points at a row that exists.
 *
 * States this fixture deliberately carries:
 *   Customers  · every industry/business-type mix, 1 section or none ("No
 *                section"), with/without PICs, with/without extra fields,
 *                with/without tax number or since-year, a customer with no
 *                plant at all
 *   Plants     · a customer with several plants, a plant with no address/phone
 *                /PIC, PIC lists of 1–2 people with one primary, legacy flat
 *                PIC columns on some rows, a plant with no system at all
 *   Systems    · all four programs, active and inactive, make-up + COC
 *                benchmark, fully configured (operating + water + monitoring +
 *                KPI + dosing sets), partially configured, and a system with
 *                no settings block at all (0 parameters)
 *
 * `php artisan migrate:fresh --seed` rebuilds the whole set.
 */
class MasterDataSeeder extends Seeder
{
    /** Realistic control limits per water-quality key (lo, hi). */
    private const LIMITS = [
        'turbidity_ftu' => [0, 5],
        'ph_at_25_c' => [7.0, 8.8],
        'electrical_conductivity_s_cm' => [500, 2500],
        'm_alkalinity_mg_caco3_i' => [50, 300],
        't_hardness_mg_caco3_i' => [50, 500],
        'ca_hardness_mg_caco3_i' => [30, 300],
        'chloride_ion_mg_ci_i' => [20, 250],
        'total_iron_mg_fe_l' => [0, 1],
        'silica_mg_sio2_l' => [0, 120],
        'free_residual_chlorine_mg_cl2_l' => [0.2, 1],
        'cycle_of_concentration' => [3, 6],
        'nitrite_ion_mg_no2_l' => [300, 1200],
    ];

    public function run(): void
    {
        ReferenceSeed::run();
        /* The two catalogues the panels are built from. Both are idempotent
           (`updateOrInsert`), so a re-seed of customers does not duplicate
           rows or reshuffle the picker order. */
        CatalogueSeed::run();

        /* Children first — a customer owns its plants, and a plant owns systems
           and ledger rows. Seeding twice rebuilds rather than appends. */
        ChemicalInventory::query()->delete();
        PlantSystem::query()->delete();
        Plant::query()->delete();
        Customer::query()->delete();

        /* [name, hq, city, province, phone, industry, business, sections, since,
            custom_fields, plants: [name, address, city, province, phone, email,
            pics: [name, email, title, department, phone, primary]],
            tax_no?, brief_info?] */
        $customers = [
            ['PT Nusantara Karya Kimia', 'Jl. Raya Bojonegara Km 8', 'Cilegon', 'Banten', '+62 254 601101', 'Chemical', 'Outright', ['3'], 2011,
                [['Delivery window', 'Mon–Fri, 08:00–16:00 WIB'], ['Payment terms', 'Net 30']],
                [['Bojonegara Plant', 'Kawasan Industri Bojonegara Blok A-1', 'Cilegon', 'Banten', '+62 254 601101', 'bojonegara.plant@example.com',
                    [['Mr. Raka', 'raka@example.com', 'Utility Manager', 'Utility', '+62 812 1000 2201', true],
                     ['Ms. Yuli', 'yuli@example.com', 'Lab Analyst', 'Laboratory', '+62 812 1000 2202', false]]]],
                '01.234.567.8-901.000', 'Producer of resin and specialty chemicals for the textile and pulp industry.'],

            ['PT Bumi Pangan Nusantara', 'Jl. Raya Gresik Km 14', 'Gresik', 'Jawa Timur', '+62 31 3912345', 'F&B', 'Contract', ['1'], 2009,
                [], [['Gresik Plant', 'Jl. Raya Gresik Km 14', 'Gresik', 'Jawa Timur', '+62 31 3912345', null,
                    [['Mr. Bagus', 'bagus@example.com', 'Utility Manager', 'Utility', '+62 812 1000 3301', true]]]]],

            ['PT Sinar Resin Indonesia', 'Kawasan Industri Cikampek', 'Cikampek', 'Jawa Barat', '+62 264 311234', 'Chemical', 'Outright', ['3'], 2014,
                [], [['Cikampek Plant', 'Kawasan Industri Cikampek Blok C-4', 'Cikampek', 'Jawa Barat', '+62 264 311234', 'cikampek@example.com',
                    [['Ms. Kartika', 'kartika@example.com', 'Plant Engineer', 'Engineering', '+62 812 1000 4401', true]]]]],

            ['PT Mitra Fermentasi Jaya', 'Kawasan Industri Cibitung', 'Cibitung', 'Jawa Barat', '+62 21 8812340', 'FMCG', 'Contract', ['5'], 2017,
                [['Lab vendor', 'PT Sucofindo']],
                [['Cibitung Plant', 'Kawasan Industri Cibitung Blok F-2', 'Cibitung', 'Jawa Barat', '+62 21 8812340', null,
                    [['Ms. Rina', 'rina@example.com', 'Utility Supervisor', 'Utility', '+62 812 1000 5501', true]]]]],

            ['PT Anugrah Tekstil Warna', 'Jl. Industri Selatan', 'Cikarang', 'Jawa Barat', '+62 21 8912341', 'Textile', 'Outright', ['1'], 2020,
                [], [['Cikarang Plant', 'Jl. Industri Selatan Blok GG-6', 'Cikarang', 'Jawa Barat', '+62 21 8912341', 'cikarang@example.com',
                    [['Mr. Yusuf', 'yusuf@example.com', 'Plant Engineer', 'Engineering', '+62 812 1000 6601', true],
                     ['Ms. Dewi', 'dewi@example.com', 'Production Supervisor', 'Production', '+62 812 1000 6602', false]]]]],

            ['PT Sumber Pangan Gemilang', 'Kawasan Industri Cibitung II', 'Cibitung', 'Jawa Barat', '+62 21 8812342', 'F&B', 'Contract', ['6'], 2012,
                [], [['Cibitung Plant II', 'Kawasan Industri Cibitung II Kav. 9', 'Cibitung', 'Jawa Barat', '+62 21 8812342', 'cibitung2@example.com',
                    [['Mr. Dedi', 'dedi@example.com', 'Utility Manager', 'Utility', '+62 812 1000 7701', true]]]]],

            ['PT Lintas Energi Gas', 'Jl. Raya Manyar', 'Gresik', 'Jawa Timur', '+62 31 3987654', 'Gas', 'Outright', ['2'], 2015,
                [], [['Gresik Gas Plant', 'Jl. Raya Manyar Km 3', 'Gresik', 'Jawa Timur', '+62 31 3987654', 'gresikgas@example.com',
                    [['Mr. Fajar', 'fajar@example.com', 'Plant Manager', 'Plant', '+62 812 1000 8801', true]]]]],

            ['PT Baja Perkasa Nusantara', 'Kawasan Industri Cilegon', 'Cilegon', 'Banten', '+62 254 602222', 'Steel', 'Contract', ['4'], 2013,
                [['Customer portal', 'https://portal.example.com'], ['Delivery window', 'Mon–Sat, 07:00–17:00 WIB']],
                [['Cilegon Steel Plant', 'Kawasan Industri Cilegon Blok D-2', 'Cilegon', 'Banten', '+62 254 602222', 'steel@example.com',
                    [['Mr. Hadi', 'hadi@example.com', 'Utility Manager', 'Utility', '+62 812 1000 9901', true],
                     ['Ms. Sari', 'sari@example.com', 'Lab Supervisor', 'Laboratory', '+62 812 1000 9902', false]]],
                 /* deliberately incomplete: no address, no phone, no PIC */
                 ['Merak Plant', null, 'Cilegon', 'Banten', null, null, []]]],

            ['PT Kertas Lestari Abadi', 'Jl. Raya Purwakarta', 'Purwakarta', 'Jawa Barat', '+62 264 201111', 'Pulp & Paper', 'Outright', ['6'], 2010,
                [], [['Purwakarta Paper Mill', 'Jl. Raya Purwakarta Km 4', 'Purwakarta', 'Jawa Barat', '+62 264 201111', 'paper@example.com',
                    [['Mr. Iwan', 'iwan@example.com', 'Utility Engineer', 'Utility', '+62 812 1000 1101', true]]]]],

            ['PT Pupuk Harapan Tani', 'Kawasan Industri Gresik', 'Gresik', 'Jawa Timur', '+62 31 3951234', 'Fertilizer', 'Contract', ['7'], 2018,
                [], [['Gresik Fertilizer Plant', 'Kawasan Industri Gresik Blok B-9', 'Gresik', 'Jawa Timur', '+62 31 3951234', null,
                    [['Mr. Teguh', 'teguh@example.com', 'Utility Manager', 'Utility', '+62 812 1000 1201', true]]]]],

            ['PT Roda Mas Otomotif', 'Kawasan Industri Karawang', 'Karawang', 'Jawa Barat', '+62 267 401234', 'Automotive', 'Outright', ['2'], 2016,
                [], [['Karawang Assembly Plant', 'Kawasan Industri Karawang Blok E-3', 'Karawang', 'Jawa Barat', '+62 267 401234', 'karawang@example.com',
                    [['Mr. Arief', 'arief@example.com', 'Utility Supervisor', 'Utility', '+62 812 1000 1301', true],
                     ['Ms. Dewi', 'dewi.a@example.com', 'Production Engineer', 'Production', '+62 812 1000 1302', false]]]]],

            /* a customer with no plant yet — the popup's empty state */
            ['PT Elektronik Cerdas', 'Jl. Raya Bekasi Km 22', 'Bekasi', 'Jawa Barat', '+62 21 8899001', 'Electronic', 'Contract', ['8'], 2019,
                [['Billing contact', 'finance@example.com']], []],

            /* no sales section (the "No section" data-quality flag), no phone, no plants */
            ['PT Griya Sejuk Mandiri', 'Jl. Pemuda No. 12', 'Semarang', 'Jawa Tengah', null, 'Buildings', 'Outright', [], 2021,
                [], []],

            /* missing address, phone, since-year, no plants */
            ['PT Tambang Makmur Sejahtera', null, 'Samarinda', 'Kalimantan Timur', null, 'Mining', 'Contract', ['9'], null,
                [], []],

            /* industry "Other" carries its own label */
            ['PT Aneka Produk Keramik', 'Jl. Raya Semarang Km 6', 'Semarang', 'Jawa Tengah', '+62 24 7654321', 'Other', 'Contract', ['4'], 2024,
                [], [['Semarang Keramik Plant', 'Jl. Raya Semarang Km 6', 'Semarang', 'Jawa Tengah', '+62 24 7654321', 'keramik@example.com',
                    [['Ms. Putri', 'putri@example.com', 'Plant Engineer', 'Engineering', '+62 812 1000 1401', true]]]]],
        ];

        $plantModels = [];
        foreach ($customers as $c) {
            [$name, $hq, $city, $prov, $phone, $industry, $business, $sections, $since, $custom, $plantRows] = $c;
            $taxNo = $c[11] ?? null;
            $briefInfo = $c[12] ?? null;
            $customer = Customer::create([
                'customer_name' => $name,
                'hq_address' => $hq,
                'hq_phone_no' => $phone,
                'city' => $city,
                'province' => $prov,
                'tax_no' => $taxNo,
                'industry' => $industry,
                'industry_other' => $industry === 'Other' ? 'Keramik' : null,
                'business_type' => $business,
                'customer_since_year' => $since,
                'brief_info' => $briefInfo,
                'sales_sections' => $sections,
                'custom_fields' => array_map(fn ($f) => ['field' => $f[0], 'value' => $f[1]], $custom),
            ]);

            foreach ($plantRows as [$plantName, $addr, $plantCity, $plantProv, $plantPhone, $plantEmail, $pics]) {                $primary = collect($pics)->firstWhere(5, true);
                $plant = $customer->plants()->create([
                    'plant_name' => $plantName,
                    'plant_address' => $addr,
                    'plant_phone_no' => $plantPhone,
                    'plant_email' => $plantEmail,
                    /* the flat columns stay for the Plants table, which reads
                       them before the plant_pics list existed */
                    'customer_pic_name' => $primary[0] ?? null,
                    'pic_title' => $primary[2] ?? null,
                    'pic_department' => $primary[3] ?? null,
                    'pic_contact_no' => $primary[4] ?? null,
                    'settings' => ['city' => $plantCity, 'province' => $plantProv],
                ]);

                foreach ($pics as [$picName, $picEmail, $picTitle, $picDept, $picPhone, $isPrimary]) {
                    $plant->pics()->create([
                        'name' => $picName,
                        'email' => $picEmail,
                        'title' => $picTitle,
                        'department_name' => $picDept,
                        'phone_number' => $picPhone,
                        'is_primary' => $isPrimary,
                    ]);
                }

                $plantModels[] = $plant;
            }
        }

        /* [plant index, program, name, active, makeUp, coc,
            settings, monitoring_units] */
        $systems = [
            /* fully configured open tower */
            [0, 'OCWS', 'Cooling water — open recirculating', true, false, false,
                [
                    'operating' => $this->operating('OCWS'),
                    'water' => ['params' => $this->water('OCWS')],
                    'kpi_data' => ['corrosion_rate_cs' => 0.8, 'slime_adhesion_degree' => 25, 'ltd' => 4.5],
                    'chemical_information' => [
                        ['name' => 'KURIZET S-112', 'method' => 'Continue', 'pump' => 6, 'tank' => 200, 'grav' => 1.12, 'conc' => 10, 'level' => 65, 'stock' => 180, 'chemstock' => 180, 'strength' => 18],
                        ['name' => 'NaOH-48%', 'method' => 'Slugdose', 'freq' => '1x/week', 'dosage' => 12.5],
                    ],
                ],
                array_slice(SystemConfig::monitoringUnits('OCWS'), 0, 3)],

            /* make-up with COC benchmark, no operating/chemical blocks — the
               make-up exclusions (COC keys) are dropped from its water set */
            [0, 'OCWS', 'Make-up water', true, true, true,
                [
                    'water' => ['params' => $this->water('OCWS', 0, true, SystemConfig::makeUpExcludedWater())],
                    'kpi_data' => ['cycle_of_concentration' => 4.2],
                ],
                array_slice(SystemConfig::monitoringUnits('OCWS'), 0, 2)],

            /* fully configured boiler */
            [1, 'BWS', 'Boiler water', true, false, false,
                [
                    'operating' => $this->operating('BWS'),
                    'water' => ['params' => $this->water('BWS')],
                    'kpi_data' => ['cycle_of_concentration' => 10],
                    'chemical_information' => [
                        ['name' => 'KURITA H-122 K', 'method' => 'Continue', 'pump' => 4, 'tank' => 150, 'grav' => 1.1, 'conc' => 5],
                    ],
                ],
                array_slice(SystemConfig::monitoringUnits('BWS'), 0, 1)],

            /* partially configured closed loop: 3 of 5 parameters, one unit */
            [2, 'CCWS', 'Cooling water — closed loop', true, false, false,
                [
                    'operating' => $this->operating('CCWS'),
                    'water' => ['params' => $this->water('CCWS', 3)],
                    'kpi_data' => ['corrosion_rate' => 0.5, 'approach_temperature' => 3.2],
                    'chemical_information' => [
                        ['name' => 'KURITA S-206', 'method' => 'Intermittent', 'on' => 30, 'pump' => 3, 'tank' => 100, 'grav' => 1.06, 'conc' => 8],
                    ],
                ],
                array_slice(SystemConfig::monitoringUnits('CCWS'), 0, 1)],

            /* fully configured RO train */
            [3, 'RO', 'Reverse osmosis train 1', true, false, false,
                [
                    'operating' => $this->operating('RO'),
                    'water' => ['params' => $this->water('RO')],
                    'kpi_data' => ['delta_pressure' => 1.8, 'cip_frequency' => '1x/3 months', 'cartridge_filter_replacement_frequency' => '1x/month', 'recovery_rate' => 78],
                    'chemical_information' => [
                        ['name' => 'KURIVERTER BP-201', 'method' => 'Continue', 'pump' => 5, 'tank' => 200, 'grav' => 1.05, 'conc' => 5],
                    ],
                ],
                array_slice(SystemConfig::monitoringUnits('RO'), 0, 2)],

            /* medium: ticked parameters with no limits, one dosing set */
            [4, 'OCWS', 'Cooling water — open recirculating', true, false, false,
                [
                    'operating' => $this->operating('OCWS'),
                    'water' => ['params' => $this->water('OCWS', 0, false)],
                    'kpi_data' => ['corrosion_rate_cs' => 1.2],
                    'chemical_information' => [
                        ['name' => 'KURITA S-206', 'method' => 'Continue', 'pump' => 6, 'tank' => 200, 'grav' => 1.1, 'conc' => 10],
                    ],
                ],
                array_slice(SystemConfig::monitoringUnits('OCWS'), 0, 2)],

            /* boiler, no monitoring / KPI */
            [4, 'BWS', 'Boiler water', true, false, false,
                [
                    'operating' => $this->operating('BWS'),
                    'water' => ['params' => $this->water('BWS')],
                ],
                []],

            /* closed loop, no KPI, no dosing set */
            [5, 'CCWS', 'Cooling water — closed loop', true, false, false,
                [
                    'operating' => $this->operating('CCWS'),
                    'water' => ['params' => $this->water('CCWS')],
                ],
                []],

            [6, 'BWS', 'Boiler water', true, false, false,
                [
                    'operating' => $this->operating('BWS'),
                    'water' => ['params' => $this->water('BWS')],
                    'kpi_data' => ['cycle_of_concentration' => 9],
                ],
                array_slice(SystemConfig::monitoringUnits('BWS'), 0, 3)],

            /* all four monitoring cards on the open tower, three dosing sets */
            [7, 'OCWS', 'Cooling water — open recirculating', true, false, false,
                [
                    'operating' => $this->operating('OCWS'),
                    'water' => ['params' => $this->water('OCWS')],
                    'kpi_data' => ['corrosion_rate_cs' => 0.6, 'slime_adhesion_degree' => 18, 'ltd' => 4.1],
                    'chemical_information' => [
                        ['name' => 'KURIZET S-112', 'method' => 'Continue', 'pump' => 8, 'tank' => 250, 'grav' => 1.1, 'conc' => 10],
                        ['name' => 'NaOH-48%', 'method' => 'Slugdose', 'freq' => '1x/2week', 'dosage' => 10],
                        ['name' => 'NaOCl-10%Cl2', 'method' => 'Intermittent', 'on' => 45, 'pump' => 2, 'tank' => 60, 'grav' => 1.02, 'conc' => 10],
                    ],
                ],
                SystemConfig::monitoringUnits('OCWS')],

            [7, 'CCWS', 'Cooling water — closed loop', true, false, false,
                [
                    'operating' => $this->operating('CCWS'),
                    'water' => ['params' => $this->water('CCWS')],
                ],
                array_slice(SystemConfig::monitoringUnits('CCWS'), 0, 2)],

            /* the system with NO settings block at all — "0 parameters" */
            [8, 'OCWS', 'Cooling water — open recirculating', true, false, false, [], []],

            /* inactive, no flags — the row prints "Inactive" instead of None */
            [8, 'OCWS', 'Legacy cooling tower', false, false, false, [], []],

            [9, 'OCWS', 'Cooling water — open recirculating', true, false, false,
                [
                    'operating' => $this->operating('OCWS'),
                    'water' => ['params' => $this->water('OCWS', 8)],
                    'kpi_data' => ['corrosion_rate_cs' => 0.9],
                ],
                array_slice(SystemConfig::monitoringUnits('OCWS'), 0, 1)],

            [10, 'BWS', 'Boiler water', true, false, false,
                [
                    'operating' => $this->operating('BWS'),
                    'water' => ['params' => $this->water('BWS')],
                    'kpi_data' => ['cycle_of_concentration' => 8],
                    'chemical_information' => [
                        ['name' => 'KURITA H-122 K', 'method' => 'Continue', 'pump' => 5, 'tank' => 180, 'grav' => 1.1, 'conc' => 6],
                    ],
                ],
                array_slice(SystemConfig::monitoringUnits('BWS'), 0, 1)],

            [11, 'RO', 'Reverse osmosis train 1', true, false, false,
                [
                    'operating' => $this->operating('RO'),
                    'water' => ['params' => $this->water('RO', 3)],
                    'kpi_data' => ['recovery_rate' => 72],
                ],
                array_slice(SystemConfig::monitoringUnits('RO'), 0, 1)],
        ];

        $systemModels = [];
        foreach ($systems as [$p, $type, $name, $active, $makeUp, $coc, $settings, $monitoring]) {
            $systemModels[] = $plantModels[$p]->systems()->create([
                'system_type' => $type,
                'name' => $name,
                'is_active' => $active,
                'is_make_up' => $makeUp,
                'is_coc_benchmark' => $coc,
                'monitoring_units' => $monitoring,
                'settings' => $settings,
            ]);
        }

        /* Which plants dose which name, and what that plant last measured.
           [plant index, system index, current stock, usage per day, status]
           Coverage is DERIVED (stock / usage), same reading the plant panel
           shows. One name is deliberately Normal AND below the three-day line,
           because Status is the water reading and Coverage is the stock. */
        $dosed = [
            'NaOH-48%' => [[0, 0, 60, 6, 'Normal'], [1, 2, 12, 8, 'Abnormal'], [4, 5, 55, 5, 'Normal'], [5, 7, 20, 4, 'Normal']],
            'KURITA S-206' => [[0, 0, 18, 5, 'Normal'], [2, 3, 30, 4, 'Normal']],
            'NaOCl-10%Cl2' => [[0, 0, 8, 2, 'Normal'], [3, 4, 40, 3, 'Normal']],
            'POLYCRIN T-212L' => [[2, 3, 10, 5, 'Normal']],
            'KURIZET S-112' => [[4, 5, 9, 4, 'Normal']],
            'KURIVERTER BP-201' => [[3, 4, 6, 3, 'Abnormal']],
            'KURITA H-122 K' => [[1, 2, 24, 2, 'Normal'], [10, 14, 15, 6, 'Abnormal']],
        ];

        $rows = [];
        foreach (ChemicalCatalogue::all() as $name) {
            /* a dosed name's rows ARE the plants holding it — one per plant;
               every other name is registered and undosed: one row with no
               plant and no figure, which the tab reads as "New". */
            $holds = $dosed[$name] ?? [[null, null, 0, 0, 'Normal']];

            foreach ($holds as [$plantIdx, $sysIdx, $stock, $usage, $status]) {
                $rows[] = [
                    'chemical_name' => $name,
                    'unit' => 'kg',
                    'programs' => json_encode(ChemicalCatalogue::programsOf($name)),
                    'plant_id' => $plantIdx === null ? null : $plantModels[$plantIdx]->id,
                    'system_id' => $sysIdx === null ? null : $systemModels[$sysIdx]->id,
                    'previous_stock' => $stock + ($usage * 7),
                    'current_stock' => $stock,
                    'usage_rate' => $usage,
                    'strength' => $usage > 0 ? round($stock / $usage, 1) : 0,
                    'tank_level' => $plantIdx === null ? null : 80,
                    'pump_name' => $plantIdx === null ? null : 'P-10' . ($plantIdx + 1),
                    'injection_method' => $plantIdx === null ? null : 'Continue',
                    'status' => $status,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            ChemicalInventory::insert($chunk);
        }
    }

    /**
     * Water-quality parameters for a program: the program's standard set,
     * optionally cut to the first $take keys, with or without control limits.
     */
    private function water(string $program, int $take = 0, bool $withLimits = true, array $exclude = []): array
    {
        $keys = array_values(array_diff(SystemConfig::standardWater($program), $exclude));
        if ($take > 0) {
            $keys = array_slice($keys, 0, $take);
        }

        $params = [];
        foreach ($keys as $key) {
            if (! $withLimits) {
                $params[$key] = ['trace' => false];
                continue;
            }
            [$lo, $hi] = self::LIMITS[$key] ?? [0, 100];
            $params[$key] = ['lo' => $lo, 'hi' => $hi];
        }

        return $params;
    }

    /** Realistic operating figures per program, blanks left out. */
    private function operating(string $program): array
    {
        return match ($program) {
            'OCWS' => [
                'circulation_rate' => 1200,
                'cw_return_temp' => 38,
                'cw_supply_temp' => 30,
                'forced_blowdown_setting' => 'Continuous',
                'holding_water_volume' => 850,
                'windage_loss' => 0.6,
                'wet_bulb_temp' => 26,
                'cooling_tower_efficiency' => 78,
                'baseline_make_up_water_rate' => 28,
                'est_total_blowdown' => 15,
                'chiller_condenser_approach_temp' => 1.5,
                'chiller_electric_consumption' => 320,
                'chiller_coefficient_of_performance' => 5.8,
                'number_of_blower' => 2,
                'blower_motor_output' => 45,
                'blower_motor_voltage' => 380,
                'blower_motor_base_frequency' => 50,
                'blower_motor_numbe_rof_phase' => 3,
                'blower_motor_design_current' => 85,
                'hex_1_location' => 'Utility area',
                'hex_1_name' => 'HEX-01',
                'hex_1_type' => 'Plate',
                'cw_side_material_of_hex_1' => 'CS',
                'process_side_flow_rate_of_hex_1' => 95,
                'cw_flow_rate_to_hex_1' => 110,
                'cw_outlet_temp_from_hex_1' => 35,
                'proces_side_inlet_temp_to_hex_1' => 45,
                'process_side_outlet_temp_from_hex_1' => 38,
                'hex_1_u_value' => 3200,
                'air_speed' => 2.8,
            ],
            'CCWS' => [
                'circulation_rate' => 250,
                'ccw_return_temp' => 36,
                'ccw_supply_temp' => 32,
                'holding_water_volume' => 120,
                'leakage_rate' => 0.12,
                'hex_1_location' => 'Utility area',
                'hex_1_name' => 'HEX-02',
                'hex_1_type' => 'Plate',
                'cw_side_material_of_hex_1' => 'SS304',
                'process_side_flow_rate_of_hex_1' => 65,
                'cw_flow_rate_to_hex_1' => 80,
                'cw_outlet_temp_from_hex_1' => 35,
                'proces_side_inlet_temp_to_hex_1' => 42,
                'process_side_outlet_temp_from_hex_1' => 37,
                'hex_1_u_value' => 2800,
            ],
            'BWS' => [
                'boiler_type' => 'Water tube',
                'percent_condensate_recovery' => 60,
                'is_demineralized_as_bfw' => true,
                'baseline_boiler_feed_water_rate' => 40,
                'baseline_est_blowdown_rate' => 2.5,
                'steam_user' => 'Process',
                'boiler_fuel_type' => 'Natural gas',
                'boiler_fuel_consumption' => 1200,
                'heat_transfer_surface_area' => 350,
                'bloierl_flue_gas_temp' => 180,
                'boiler_efficiency' => 86,
            ],
            'RO' => [
                'baseline_recovery_rate' => 75,
            ],
            default => [],
        };
    }
}
