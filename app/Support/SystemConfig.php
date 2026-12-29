<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The configuration a water system carries, program by program.
 *
 * A system is not one form with the same fields for everybody: an open cooling
 * tower has a heat exchanger, a blower rack and a basin; a boiler has none of
 * those; an RO train has a single baseline figure. The mockup keeps five tabs
 * on the system editor for that reason, and this class is the catalogue those
 * tabs read — one place, never a literal array inside a Blade file.
 *
 * Sources, in order:
 *   • the live application's own setting screens, whose field NAMES and units
 *     are preserved (`database backup eskcr/ekcsr_struktur.sql` carries the
 *     matching columns: plants_ocwssettings, plants_ccwssettings,
 *     plants_bwssettings, plants_rosettings);
 *   • `mockup/_data.js`, whose OPS / WQ_STD / MON_CAT / KPI_CAT blocks were read
 *     out of the production bundle, typos included.
 *
 * The typos are deliberate and must stay: "Piitting Corosion", "Qualiyt",
 * "Catridge", "Orbishpere". The production picker stores those strings by
 * value, so a tidied spelling stops matching a system that already carries the
 * old one.
 */
class SystemConfig
{
    /** The five tabs, in the mockup's order. */
    public const TABS = [
        'operating' => 'Operating conditions',
        'chemical' => 'Chemical information',
        'water' => 'Water quality',
        'monitoring' => 'Monitoring unit',
        'kpi' => 'KPI',
    ];

    /**
     * Operating conditions, per program, grouped so the reader keeps the split
     * between the tower, the chiller and the blowers. A field is
     *   [key, label, unit, kind]      kind: num | txt | sel | bool
     * plus `options` for a `sel`, and `derived` for a figure the app computes.
     *
     * `derived` is not a locked field that cannot be explained: windage is
     * 0.05% of the circulation rate in all 47 OCWS rows that carry both numbers,
     * and leakage the same in both CCWS rows. Computing it here is what keeps
     * the editor and the report row from disagreeing.
     */
    public static function operating(string $program): array
    {
        return match ($program) {
            'OCWS' => [
                'Cooling tower' => [
                    ['circulation_rate', 'Circulation rate', 'm³/h', 'num'],
                    ['cw_return_temp', 'CW return temp', '°C', 'num'],
                    ['cw_supply_temp', 'CW supply temp', '°C', 'num'],
                    ['forced_blowdown_setting', 'Forced blowdown setting', '', 'sel',
                        ['Continuous', 'Intermittent']],
                    ['holding_water_volume', 'Holding water volume', 'm³', 'num'],
                    ['windage_loss', 'Windage loss', 'm³/h', 'num',
                        null, ['of' => 'circulation_rate', 'factor' => 0.0005]],
                    ['wet_bulb_temp', 'Wet bulb temp', '°C', 'num'],
                    ['cooling_tower_efficiency', 'Cooling tower efficiency', '%', 'num'],
                ],
                /* "Baseline boiler feed water rate" is a BOILER field
                   (mockup/_data.js:319, group `Boiler`), not a make-up-water
                   one: it asks how much feed water a boiler takes, and it is
                   not part of an open cooling tower's make-up window at all.
                   It sat here as a third Make-up water field, so the Operating
                   tab of every OCWS/CCWS system carried one box the mockup
                   does not have — 42 fields where the mockup has 41. */
                'Make-up water' => [
                    ['baseline_make_up_water_rate', 'Baseline make-up water rate', 'm³/h', 'num'],
                    ['est_total_blowdown', 'Baseline est. total blowdown', 'm³/h', 'num'],
                ],
                'Chiller' => [
                    ['chiller_condenser_approach_temp', 'Chiller condenser approach temp', '°C', 'num'],
                    ['chiller_electric_consumption', 'Chiller electric consumption', '', 'num'],
                    ['cw_outlet_temp_condenser_chiller', 'CW outlet temp condenser chiller', '°C', 'num'],
                    ['refrigerant_temp_outlet_condenser_chiller', 'Refrigerant temp outlet condenser chiller', '°C', 'num'],
                    ['ltd', 'LTD', '°C', 'num'],
                    ['refrigeration_ton', 'Refrigeration ton', '', 'num'],
                    ['chilled_water_pressure', 'Chilled water pressure', '', 'num'],
                    ['average_chilled_water_temp', 'Average chilled water temp', '°C', 'num'],
                    ['cw_flow_rate_to_condenser_chiller', 'CW flow rate to condenser chiller', 'm³/h', 'num'],
                    ['chiller_coefficient_of_performance', 'Chiller coefficient of performance', '', 'num'],
                    ['co2_emssion_contribution', 'CO2 emission contribution', '', 'num'],
                    ['type_of_chiller_refrigerant', 'Type of chiller refrigerant', '', 'txt'],
                    ['type_of_chiller_condenser', 'Type of chiller condenser', '', 'txt'],
                ],
                'Blower' => [
                    ['number_of_blower', 'Number of blower', '', 'num'],
                    ['manufacturer_and_brand_of_blower_motor', 'Manufacturer and brand of blower motor', '', 'txt'],
                    ['blower_motor_output', 'Blower motor output', '', 'num'],
                    ['blower_motor_voltage', 'Blower motor voltage', 'V', 'num'],
                    ['blower_motor_base_frequency', 'Blower motor base frequency', 'Hz', 'num'],
                    ['blower_motor_numbe_rof_phase', 'Blower motor number of phase', '', 'num'],
                    ['blower_motor_design_current', 'Blower motor design current', 'A', 'num'],
                ],
                /* Keys are the production column names, `hex_1_*` — the app used
                   to write `hex1_*`, and `cw_side_material_of_hex1`. Both the
                   database (plants_ocwssettings) and the production API
                   (OCWSSettingsIn) spell it with the underscore, so a figure
                   recorded here lined up with nothing on import. */

                /* `process_side_flow_rate_of_hex_1` DELIBERATELY DIVERGES from the
                   production column type. plants_ocwssettings stores it as
                   `varchar(255)` and OCWSSettingsIn owns it as `string`, while
                   the same field on the closed loop is `double precision` /
                   `number` — a flow rate is a number on one screen and text on
                   the other, which is the production schema's own inconsistency.

                   Three reasons the app types it as a number anyway (ruled
                   25 Dec 2026, K-112): a flow rate in m³/h IS a number; the
                   column is empty in all 78 production rows, so nothing can be
                   read back as text; and settingsPayload() below already runs
                   every typed figure through `is_numeric($value) ? $value + 0`,
                   so a value written from this box is SAVED as a number whether
                   the box is `txt` or `num` — `txt` only made it harder to type.
                   A future sync to that API coerces this one key to string. */
                'Heat exchanger 1' => [
                    ['hex_1_location', 'HEX 1 location', '', 'txt'],
                    ['hex_1_name', 'HEX 1 name', '', 'txt'],
                    ['hex_1_type', 'HEX 1 type', '', 'txt'],
                    ['cw_side_material_of_hex_1', 'CW side material of HEX 1', '', 'txt'],
                    ['process_side_flow_rate_of_hex_1', 'Process side flow rate of HEX 1', 'm³/h', 'num'],
                    ['cw_flow_rate_to_hex_1', 'CW flow rate to HEX 1', 'm³/h', 'num'],
                    ['cw_outlet_temp_from_hex_1', 'CW outlet temp from HEX 1', '°C', 'num'],
                    ['proces_side_inlet_temp_to_hex_1', 'Process side inlet temp to HEX 1', '°C', 'num'],
                    ['process_side_outlet_temp_from_hex_1', 'Process side outlet temp from HEX 1', '°C', 'num'],
                    ['hex_1_u_value', 'HEX 1 U value', '', 'num'],
                ],
                'Air' => [
                    ['air_speed', 'Air speed', 'm/s', 'num'],
                ],
            ],

            /* A closed loop has no tower, no basin and no blowdown, so it does
               not share the open system's list. */
            'CCWS' => [
                'Loop' => [
                    ['circulation_rate', 'Circulation rate', 'm³/h', 'num'],
                    ['ccw_return_temp', 'CCW return temp', '°C', 'num'],
                    ['ccw_supply_temp', 'CCW supply temp', '°C', 'num'],
                    ['holding_water_volume', 'Holding water volume', 'm³', 'num'],
                    ['leakage_rate', 'Leakage rate', 'm³/h', 'num',
                        null, ['of' => 'circulation_rate', 'factor' => 0.0005]],
                ],
                /* Same production keys as the open system. Every figure here is
                   `double precision` in plants_ccwssettings and `number` in
                   CCWSSettingsIn — the mockup's blank unit chip does not make a
                   flow rate or a temperature textual. */
                'Heat exchanger' => [
                    ['hex_1_location', 'HEX 1 location', '', 'txt'],
                    ['hex_1_name', 'HEX 1 name', '', 'txt'],
                    ['hex_1_type', 'HEX 1 type', '', 'txt'],
                    ['cw_side_material_of_hex_1', 'CW side material of HEX 1', '', 'txt'],
                    ['process_side_flow_rate_of_hex_1', 'Process side flow rate of HEX 1', '', 'num'],
                    ['cw_flow_rate_to_hex_1', 'CW flow rate to HEX 1', '', 'num'],
                    ['cw_outlet_temp_from_hex_1', 'CW outlet temp from HEX 1', '', 'num'],
                    ['proces_side_inlet_temp_to_hex_1', 'Process side inlet temp to HEX 1', '', 'num'],
                    ['process_side_outlet_temp_from_hex_1', 'Process side outlet temp from HEX 1', '', 'num'],
                    ['hex_1_u_value', 'HEX 1 U value', '', 'num'],
                ],
            ],

            'BWS' => [
                'Boiler' => [
                    ['boiler_type', 'Boiler type', '', 'sel',
                        ['Fire tube', 'Water tube', 'Once thru boiler']],
                    ['percent_condensate_recovery', 'Percent condensate recovery', '%', 'num'],
                    ['is_demineralized_as_bfw', 'Is demineralized as BFW', '', 'bool'],
                    ['baseline_boiler_feed_water_rate', 'Baseline boiler feed water rate', 'm³/h', 'num'],
                    ['baseline_est_blowdown_rate', 'Baseline est. blowdown rate', 'ton/h', 'num'],
                    ['steam_user', 'Steam user', '', 'txt'],
                    ['boiler_fuel_type', 'Boiler fuel type', '', 'txt'],
                    /* Both are `double precision` in plants_bwssettings and
                       `number` in BWSSettingsIn. The mockup typed them as text
                       and said so itself — `_data.js:304` warns the file is
                       for flow only, never for a field's type. */
                    ['boiler_fuel_consumption', 'Boiler fuel consumption', '', 'num'],
                    ['heat_transfer_surface_area', 'Heat transfer surface area', '', 'num'],
                    ['bloierl_flue_gas_temp', 'Boiler flue gas temp', '°C', 'num'],
                    ['boiler_efficiency', 'Boiler efficiency', '%', 'num'],
                ],
            ],

            /* The live ROSetting tab carries one field. Everything this mockup
               once showed here (feed pressure, CIP tanks, vessel counts) is not
               on that tab, so it is gone rather than left to look authoritative. */
            'RO' => [
                '' => [
                    ['baseline_recovery_rate', 'Baseline recovery rate', '%', 'num'],
                ],
            ],

            default => [],
        };
    }

    /**
     * Water-quality parameters a system of this program starts with, as the
     * production data carries them. The standard card renders these with a tick;
     * the additional card is everything else the engineer adds.
     * Keys match the live catalogue's own slugs.
     */
    /**
     * Which operating fields the form refuses to save without — the mockup's
     * `REQ_OPS` (master.html:3551), keyed the same way it is.
     *
     * This lived only in the mockup, so the app's Operating tab painted every
     * field without a star: the reader could not tell "Circulation rate" (the
     * figure windage is derived from) from "Wet bulb temp", and Save accepted
     * an empty tower. The stars are per GROUP, not per program key, because
     * OCWS and CCWS share one list of groups.
     *
     * @return list<string>
     */
    public static function requiredOperating(string $program): array
    {
        return match ($program) {
            'OCWS' => [
                'circulation_rate', 'baseline_make_up_water_rate', 'est_total_blowdown',
                'forced_blowdown_setting', 'holding_water_volume', 'windage_loss',
            ],
            /* CCWS is its own group in the mockup's `REQ_OPS` and it stars
               NOTHING (master.html:3554, `closed: []`). Sharing OCWS's list put
               two stars on a closed loop — Circulation rate and Holding water
               volume — so Save refused a loop the live form accepts, and two
               fields the production panel leaves optional read as mandatory. */
            'CCWS' => [],
            /* a closed loop has no tower, no basin and no blowdown, so the live
               form stars nothing on it */
            'BWS' => [
                'boiler_type', 'percent_condensate_recovery',
                'baseline_boiler_feed_water_rate', 'baseline_est_blowdown_rate',
            ],
            'RO' => ['baseline_recovery_rate'],
            default => [],
        };
    }

    /**
     * The full water-quality catalogue: 46 parameters, in the production
     * screen's own order (mockup/_data.js `WQ_MASTER`).
     *
     * The app previously carried only the 11 OCWS "standard" keys, so its Water
     * tab offered 11 rows where the mockup offers 46 — the other 35 were simply
     * not there to tick. Both lists are always shown: which CARD a parameter
     * falls in changes per program, but a plant that measures something outside
     * its program's standard set must still be able to record it.
     *
     * @return list<string> raw "Name (unit)" strings, the mockup's own spelling
     */
    public static function waterMaster(): array
    {
        if (self::$waterMasterMemo !== null) {
            return self::$waterMasterMemo;
        }

        /* The 47 definitions live in `water_quality_parameter_catalogue`
           (migration 2026_12_29_000002), not in a literal any more: the build
           rule of 10 Dec 2026 says a list the UI renders comes from the
           database. A missing table answers empty, the same way
           `Reference::rows()` does, rather than inventing rows. */
        if (! Schema::hasTable('water_quality_parameter_catalogue')) {
            return self::$waterMasterMemo = [];
        }

        return self::$waterMasterMemo = DB::table('water_quality_parameter_catalogue')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('raw')
            ->pluck('raw')
            ->map(fn ($r) => (string) $r)
            ->all();
    }

    /** Forget the memo — the seeder calls this after writing. */
    public static function flushWater(): void
    {
        self::$waterMasterMemo = null;
    }

    private static ?array $waterMasterMemo = null;

    /**
     * The 47 definitions verbatim, kept ONLY so `CatalogueSeed` can rebuild
     * the table from nothing. Nothing reads this at request time.
     *
     * @return list<string>
     */
    public static function waterMasterSeeded(): array
    {
        return [
        'ATP (rlu)',
        'Bacteria Count (cfu/ml)',
        'Ca- Hardness (mg CaCO3/I)',
        'Carbohydrazide (mg/l)',
        'Chloride ion (mg CI/I)',
        'Copper (mg Cu/l)',
        'Cycles of concentration (Conductivity)',
        'Cycles of concentration (Ca-Hardness)',
        'Cycles of concentration (Silica)',
        'Cycles of concentration (Chloride ion)',
        'Cycle of Concentration',
        'DEHA (mg/l)',
        'Electrical Conductivity (µS/cm)',
        'Enstenite Silica Index',
        'Film Formable Zinc (mg Zn/l)',
        'Free Residual Chlorine (mg Cl2/l)',
        'Hydrazine (mg N2H4/l)',
        'Iron Reducing Bacteria (cfi/ml)',
        'Ksp Talc',
        'Kurita H-6060 (mg/l)',
        'Kurita Index',
        'Langelier Inder',
        'M-Alkalinity (mg CaCO3/I)',
        'Nitrite ion (mg NO2-/l)',
        'Nitrate ion (mg NO3-/l)',
        'Nitrobacter (cfu/ml)',
        'NT-factor',
        'P-Alkalinity (mg CaCO3/I)',
        'pH (at 25° C)',
        'Phosphate ion (mg PO4/I)',
        'Potassium (mg K/l)',
        'Ratio P-Alkalinity/SiO2)',
        'R-NT',
        'Ryznar Index',
        /* TWO "Silica (mg SiO2…)" names, and the difference is not a typo to
           tidy away: the production `water_quality_parameter_settings` carries
           7,567 rows across 47 distinct names, and both variants are among
           them — `Silica (mg SiO2/l)` with a lower-case L (161 rows) and
           `Silica (mg SiO2/I)` with a capital I. They slug to two different
           keys, so a system configured against one would silently lose its
           limits if only the other were offered. Same class of oddity as the
           `proces_` / `bloierl_` columns (K-111): keep the source spelling.
           The app used to carry 46 of the 47 because this second variant was
           merged by eye into the first. */
        'Silica (mg SiO2/l)',
        'Silica (mg SiO2/I)',
        'Silica carryover (mg SiO2/l)',
        'Slime Adhesion Degree',
        'Sodium (mg Na/l)',
        'Sulfite (mg SO32-/I)',
        'Sulfur Reducing Bacteria (cfu/ml)',
        'T- Hardness (mg CaCO3/I)',
        'Total Aluminium (mg Al/l)',
        'Total Chlorine (mg Cl2/l)',
        'Total Phosphate (mg PO4/l)',
        'Total iron (mg Fe/l)',
        'Turbidity (FTU)',
        ];
    }

    /** `"Chloride ion (mg CI/I)"` → `chloride_ion_mg_ci_i`, the production key. */
    public static function waterKey(string $raw): string
    {
        return trim(preg_replace('/^_|_$/', '', preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($raw)))), '_');
    }

    /**
     * Catalogue slug → the `water_quality_parameters` column that stores it.
     *
     * Two names for the same thing, and neither can be derived from the other:
     * the slug is the production app's `_data.js` key (a system is configured
     * with it), the column is the ERD's (a reading is stored in it). Only the
     * twenty-two the report actually records have a column; the other
     * twenty-four are configurable but not reported, and `waterColumn()`
     * answers null for them so a save can skip rather than invent one.
     */
    public static function waterColumn(string $key): ?string
    {
        return self::WATER_COLUMN[$key] ?? null;
    }

    private const WATER_COLUMN = [
        'turbidity_ftu' => 'turbidity',
        'ph_at_25_c' => 'ph',
        'electrical_conductivity_s_cm' => 'electrical_conductivity',
        'm_alkalinity_mg_caco3_i' => 'm_alkalinity',
        'p_alkalinity_mg_caco3_i' => 'p_alkalinity',
        't_hardness_mg_caco3_i' => 'total_hardness',
        'ca_hardness_mg_caco3_i' => 'calcium_hardness',
        'chloride_ion_mg_ci_i' => 'chloride_ion',
        'silica_mg_sio2_l' => 'reactive_silica',
        'total_iron_mg_fe_l' => 'total_iron',
        'total_phosphate_mg_po4_l' => 'total_phosphate',
        'phosphate_ion_mg_po4_i' => 'phosphate_ion',
        'free_residual_chlorine_mg_cl2_l' => 'residual_chlorine',
        'nt_factor' => 'nt_factor',
        'cycle_of_concentration' => 'cycle_of_concentration',
        'langelier_inder' => 'langelier_saturation_index',
        'ryznar_index' => 'ryznar_corrosion_index',
        'ksp_talc' => 'ksp_talc',
        'enstenite_silica_index' => 'estenite_scaling_index',
        'ratio_p_alkalinity_sio2' => 'ratio_p_alkalinity_silica',
    ];

    /** Every catalogue key, in catalogue order — the ordering tail for a row
     *  set that starts with the program's own list. */
    public static function waterMasterKeys(): array
    {
        return array_map(fn ($raw) => self::waterKey($raw), self::waterMaster());
    }

    /** `"Chloride ion (mg CI/I)"` → `"Chloride ion"`. */
    public static function waterName(string $raw): string
    {
        return trim(preg_replace('/\s*\([^)]*\)\s*$/', '', $raw));
    }

    /** `"Chloride ion (mg CI/I)"` → `"mg CI/I"`, or '' when it carries none. */
    public static function waterUnit(string $raw): string
    {
        return preg_match('/\(([^)]*)\)\s*$/', $raw, $m) ? $m[1] : '';
    }

    public static function standardWater(string $program): array
    {
        return match ($program) {
            'OCWS' => ['turbidity_ftu', 'ph_at_25_c', 'electrical_conductivity_s_cm', 'm_alkalinity_mg_caco3_i',
                't_hardness_mg_caco3_i', 'ca_hardness_mg_caco3_i', 'chloride_ion_mg_ci_i', 'total_iron_mg_fe_l',
                'silica_mg_sio2_l', 'free_residual_chlorine_mg_cl2_l', 'cycle_of_concentration'],
            'CCWS' => ['ph_at_25_c', 'electrical_conductivity_s_cm', 'total_iron_mg_fe_l', 'turbidity_ftu',
                'nitrite_ion_mg_no2_l'],
            'BWS' => ['ph_at_25_c', 'electrical_conductivity_s_cm', 'm_alkalinity_mg_caco3_i',
                't_hardness_mg_caco3_i', 'ca_hardness_mg_caco3_i', 'chloride_ion_mg_ci_i',
                'silica_mg_sio2_l', 'total_iron_mg_fe_l'],
            'RO' => ['ph_at_25_c', 'electrical_conductivity_s_cm', 't_hardness_mg_caco3_i', 'silica_mg_sio2_l',
                'total_iron_mg_fe_l', 'turbidity_ftu'],
            default => [],
        };
    }

    /**
     * Monitoring units, per program. Read verbatim from the production picker.
     * A picker offering one shared list would silently mis-configure three of
     * the four programs: a boiler has no cooling tower rack to inspect.
     */
    public static function monitoringUnits(string $program): array
    {
        return match ($program) {
            'OCWS' => [
                'S.sensing® PM - Online Piitting Corosion Monitor',
                'S.sensing® CWD - Online Chemical Dosage Monitoring and Control',
                'Hydro Bio® - Online Slime Monitoring and Control',
                'Coupon Corrosion Rack - Surface General Corrosion Monitor',
                'Optical Biofouling Tube - Visual Slime Monitoring',
                'PTKI-CW01 - Online Water Qualiyt and Chemical Injection Monitoring and Control',
                'S.sensing® C-505 - Automatic Water Quality Control System',
                'Cl-17 - Automatic Chlorination Monitoring and Control Unit',
            ],
            'CCWS' => [
                'Kuriauto BO-01 - Automatic Corrosion Inhibitor Injection System for CCW',
                'Coupon Corrosion Rack - Surface General Corrosion Monitor',
                'Optical Biofouling Tube - Visual Slime Monitoring',
                'PTKI-CW01 - Online Water Qualiyt and Chemical Injection Monitoring and Control',
            ],
            'BWS' => [
                'GILUMAT® - Online Filming Amine Monitoring System',
                'Orbishpere - Online Dissoleved Oxygen Monitoring Unit',
                'S.sensing® BNH - Boiler Compound Ijnjection Control System',
            ],
            'RO' => [
                'PTKI-CW01 - Online Water Quality Monitoring and Control',
                'S.sensing® B - Chlorine Scavenger Injection Control System',
                'BlackBox - Online Fouling Monitoring System',
            ],
            default => [],
        };
    }

    /**
     * KPI fields, per program. One shared set of three would be wrong three
     * times over: a closed loop has no mpy corrosion coupon table, a boiler has
     * a single figure, and an RO train's two are pick-lists.
     *   ['key', 'label', 'unit', 'options'?]
     */
    public static function kpis(string $program): array
    {
        return match ($program) {
            'OCWS' => [
                ['corrosion_rate_cs', 'Corrosion rate-CS', 'mpy'],
                ['slime_adhesion_degree', 'Slime adhesion degree', '°'],
                ['ltd', 'LTD', '°C'],
            ],
            'CCWS' => [
                ['corrosion_rate', 'Corrosion rate', 'mpy'],
                ['u_value', 'U-Value', 'W/m²K'],
                ['approach_temperature', 'Approach Temperature', '°C'],
            ],
            'BWS' => [
                ['cycle_of_concentration', 'Cycle of Concentration', ''],
            ],
            'RO' => [
                ['delta_pressure', 'Delta pressure', 'bar'],
                ['cip_frequency', 'CIP Frequency', '', ['1x/month', '1x/3 months']],
                ['cartridge_filter_replacement_frequency', 'Catridge filter replacement Frequency', '',
                    ['1x/month', '1x/3 months']],
                ['recovery_rate', 'Recovery Rate', '%'],
            ],
            default => [],
        };
    }

    /**
     * The chemical tab's fields, in the live form's order.
     *   ['id', 'label', 'unit']
     */
    public static function chemicalFields(): array
    {
        return [
            ['name', 'Chemical name', ''],
            ['method', 'Injection method', ''],
            ['freq', 'Injection frequency', ''],
            ['on', 'Injection ON', 'minutes'],
            ['dosage', 'Dosage', 'mg/L'],
            ['pump', 'Dosing pump-1 capacity', 'L/hr'],
            ['tank', 'Chemical tank-1 capacity', ''],
            ['grav', 'Specific Gravity', 'kg/lt'],
            ['conc', 'Solution Concentration', '%'],
            ['level', 'Chemical tank level', '%'],
            ['stock', 'Current warehouse stock', 'kg'],
            ['chemstock', 'Chemical Stock', 'kg'],
            ['strength', 'Chemical Stock Strength', 'Days'],
        ];
    }

    /** Which fields an injection method REMOVES — the production `L` map, read
     *  the right way round. The sets are not suffixes of each other.
     *
     *  `on` and `dosage` are NOT in any method's set — they are hidden by the
     *  method not being the one that asks for them, which is two extra clauses
     *  in the mockup's `chemHidden` (master.html:3445). Reading only the set
     *  left both on screen under every method: "Injection ON" appeared under
     *  Continue, which has no frequency, and "Dosage" appeared under Continue,
     *  which has no batch. */
    public static function chemicalHidden(string $method): array
    {
        $set = match ($method) {
            'Continue' => ['freq', 'level', 'stock', 'chemstock', 'strength'],
            'Slugdose' => ['pump', 'tank', 'grav', 'conc', 'level', 'stock', 'chemstock', 'strength'],
            'Intermittent' => ['freq', 'level', 'stock', 'chemstock', 'strength'],
            default => [],
        };

        if ($method !== '') {
            if ($method !== 'Intermittent') $set[] = 'on';
            if ($method !== 'Slugdose') $set[] = 'dosage';
        }

        return $set;
    }

    /**
     * Which chemical fields a set SHOWS — the mockup's `chemShown`
     * (master.html:3462). Before a method is chosen only the two questions
     * that decide the rest are on screen: the chemical name, and the method.
     *
     * The production form prints its whole eleven-field preamble here, empty
     * and disabled, then collapses to the method's own set — and that preamble
     * has no function, because nothing in it can be filled and nothing it holds
     * is ever stored. Asking the method first is what "the columns appear
     * after you pick the injection method" means.
     */
    public static function chemicalShown(string $key, string $method): bool
    {
        if ($method === '') return $key === 'name' || $key === 'method';

        return ! in_array($key, self::chemicalHidden($method), true);
    }

    /**
     * The required rule — the mockup's `chemRequired` (master.html:3468):
     * `on` only under Intermittent, `dosage` only under Slugdose, the exempt
     * pair never, and a Slugdose never demands tank / gravity / concentration
     * because it hides them.
     */
    public static function chemicalRequired(string $key, string $method): bool
    {
        if (! self::chemicalShown($key, $method)) return false;
        if ($key === 'on') return $method === 'Intermittent';
        if ($key === 'dosage') return $method === 'Slugdose';
        if (in_array($key, self::CHEMICAL_OPTIONAL, true)) return false;
        if ($method === 'Slugdose' && in_array($key, self::CHEMICAL_EE, true)) return false;

        return true;
    }

    /** Asked for, and never refused. */
    public const CHEMICAL_OPTIONAL = ['grav', 'conc'];

    /** the three a Slugdose does not ask for — the mockup's `CHEM_EE`. */
    public const CHEMICAL_EE = ['tank', 'grav', 'conc'];

    public const INJECTION_METHODS = ['Continue', 'Intermittent', 'Slugdose'];

    /**
     * The injection-frequency picker's own list, and yours to pick from only
     * under Slugdose (master.html:3481 `CHEM_FREQS`, rendered at 3737).
     *
     * Read off the production `Q` map, spelling included. Before this the app
     * drew frequency as a free-text box, so a set could be saved with "monthly",
     * "3x/day" or anything else the live form can never produce — a report
     * matching the old system then had nothing to line up. Same reason the
     * units and monitoring names are catalogues rather than text.
     */
    public const INJECTION_FREQUENCIES = [
        '1x/week', '1x/2week', '1x/month', 'alternate/2week', 'alternate/1week',
    ];

    /**
     * The water parameters a MAKE-UP system cannot have, as the production
     * helper's own exclusion set (`_data.js` WQ_COC_MAKEUP, master.html:4303).
     *
     * A make-up / boiler-feed / permeate system is INCOMING water: it is not a
     * recirculating loop, so "how many times round" has no meaning on it. Only
     * these three names are dropped — the rest of the ticked set is the
     * reader's, and re-deciding it wholesale would silently discard a
     * hand-picked parameter. "Cycles of concentration (Ca-Hardness)" and
     * "(Conductivity)" and the plain one are the three; the Silica and Chloride
     * variants stay, because those ARE measured on incoming water.
     *
     * @return list<string> the slugs `waterKey()` produces for those names
     */
    public static function makeUpExcludedWater(): array
    {
        return [
            'cycles_of_concentration_ca_hardness',
            'cycles_of_concentration_conductivity',
            'cycle_of_concentration',
        ];
    }

    /**
     * Which tabs a make-up / boiler-feed / permeate system still has. Such a
     * system is a water source, not a dosed loop: it has no operating figures to
     * step and no chemicals to dose, so those two tabs step out and the reader
     * opens on Water quality instead. The COC benchmark is meaningless without
     * make-up, so it is only offered here.
     */
    public const MAKE_UP_TABS = ['water', 'monitoring', 'kpi'];
}
