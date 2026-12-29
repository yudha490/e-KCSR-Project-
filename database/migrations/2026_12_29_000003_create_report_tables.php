<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The report, six tables, column names verbatim from
 * `arsip dokumen/erd-ekcsr-v2.erd.json`. Same convention as
 * `2026_12_22_000002_create_master_data_tables.php`: names follow the ERD so a
 * row can be posted to the real API without a rename pass, but the keys are
 * this app's `bigint` — the ERD declares CHAR(36) UUIDs and every local table
 * already departs from that, so a `foreignId` here keeps the joins honest.
 *
 * Shape: one `reports` header, one `report_systems` row per plant system the
 * visit covered, and one child row per report system for its operational
 * readings and its water readings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            /* The eight segments, built on the first save and never rebuilt.
               `report_unique_code` is segment 8 alone because the ERD keeps it
               apart — see App\Support\ReportNumber. */
            $table->string('report_identifier', 128)->nullable()->unique();
            $table->string('report_unique_code', 5)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plant_id')->nullable()->constrained()->nullOnDelete();
            /* A copy links back to the technician report it was filled from.
               `nullOnDelete` because losing the parent must not lose the copy. */
            $table->foreignId('parent_report_id')->nullable()->constrained('reports')->nullOnDelete();
            $table->date('visit_date')->nullable();
            /* draft | submitted | approved | rejected. Only `draft` is written
               in this pass; the rest are the approval flow's. */
            $table->string('status', 20)->default('draft');
            $table->text('rejection_reason')->nullable();
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('field_tech')->nullable();
            $table->string('sales_engineer')->nullable();
            $table->string('manager')->nullable();
            $table->string('reported_by')->nullable();
            $table->string('approved_by')->nullable();
            /* The treatment program the visit reports — OCWS/CCWS/BWS/RO. The
               ERD calls it `system_type`; the screen calls it Treatment program
               (K-27). It is stored here and not repeated on report_systems,
               because a report covers one program's systems. */
            $table->string('system_type', 10)->nullable();

            /* Notes tab. `next` is the mockup's fourth note (handover). */
            $table->text('site_observation')->nullable();
            $table->text('discussion')->nullable();
            $table->text('recommendation')->nullable();
            $table->text('next_action')->nullable();
            $table->json('site_observation_images')->nullable();
            $table->json('discussion_images')->nullable();
            $table->json('recommendation_images')->nullable();

            /* Monitoring / KPI / SDG / Historical. The three `_enabled` flags
               are the "Display on report" switches; a section off still keeps
               its readings on the draft. */
            $table->json('monitoring_systems')->nullable();
            $table->boolean('kpi_enabled')->default(false);
            $table->json('kpi_data')->nullable();
            $table->boolean('sdg_enabled')->default(false);
            $table->json('sdg_data')->nullable();
            $table->boolean('historical_data_enabled')->default(false);
            $table->json('historical_graphs')->nullable();

            /* Parameters this visit did not test. The plant still configures
               them; the report simply excludes them, which is what keeps an
               untested parameter from blocking submission (K-20). */
            $table->json('hidden_parameters')->nullable();

            $table->string('reported_by_signature')->nullable();
            $table->string('customer_acknowledgement')->nullable();
            $table->string('customer_signature')->nullable();
            $table->string('approved_by_signature')->nullable();
            $table->timestamps();

            $table->index(['status', 'visit_date']);
            $table->index(['customer_id', 'plant_id']);
        });

        Schema::create('report_systems', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plant_system_id')->nullable()->constrained()->nullOnDelete();
            /* The name as it read on the visit. A system renamed in master
               data later must not rewrite an approved report. */
            $table->string('system_name_snapshot')->nullable();
            $table->boolean('is_coc_benchmark')->default(false);
            $table->timestamps();

            $table->unique(['report_id', 'plant_system_id']);
        });

        Schema::create('system_operational_conditions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_system_id')->constrained()->cascadeOnDelete();

            /* Cooling — open and closed loop. */
            $table->unsignedInteger('pump_in_operation')->nullable();
            $table->double('estimated_circulation_rate')->nullable();
            $table->double('return_cw_temperature')->nullable();
            $table->double('supply_cw_temperature')->nullable();
            $table->double('estimated_skin_temperature')->nullable();
            $table->string('basin_level', 50)->nullable();
            $table->string('forced_blowdown_status', 50)->nullable();
            $table->string('blowdown_setting', 50)->nullable();
            $table->double('estimated_evaporation_loss')->nullable();
            $table->double('estimated_total_blowdown')->nullable();
            $table->double('holding_water_volume')->nullable();

            /* Reverse osmosis. */
            $table->double('ro_feed_pressure')->nullable();
            $table->double('ro_feed_rate')->nullable();
            $table->double('second_stage_ro_feed_pressure')->nullable();
            $table->double('permeate_flow_rate')->nullable();
            $table->double('reject_rate')->nullable();
            $table->double('recovery_rate')->nullable();
            $table->date('gadjet_stamp_date')->nullable();
            /* NOT in the ERD, added here on purpose. The account's report grid
               asks for "Last CIP date" and derives `operation_journey` from it
               and `gadjet_stamp_date`; without the column the journey cannot be
               computed at all. One column, named the way the grid says it. */
            $table->date('last_cip_date')->nullable();
            $table->unsignedInteger('operation_journey')->nullable();
            $table->unsignedInteger('number_of_vessel_per_stage')->nullable();
            $table->unsignedInteger('number_of_element_per_vessel_per_stage')->nullable();
            $table->double('cip_tank_capacity')->nullable();
            $table->double('cip_pump_capacity')->nullable();
            $table->double('electric_consumption')->nullable();

            /* Boiler. */
            $table->double('boiler_operating_pressure')->nullable();
            $table->double('steam_rate')->nullable();
            $table->double('condensate_recovery')->nullable();
            $table->double('boiler_feed_water_rate')->nullable();
            $table->timestamps();
        });

        Schema::create('water_quality_parameters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_system_id')->constrained()->cascadeOnDelete();
            /* The live form takes one sampling time per system and the
               production data carries it (66% filled). */
            $table->string('sampling_time', 50)->nullable();
            $table->string('sample_name', 50)->nullable();
            /* Every reading is VARCHAR(50), not a number: the field accepts lab
               notation — `<0.1`, `ND`, `1.2 x 10^3` — and a DECIMAL column
               would either reject it or silently drop what it could not parse.
               Whatever the lab wrote is what the printed report must show. */
            foreach ([
                'turbidity', 'ph', 'electrical_conductivity', 'total_dissolved_solid',
                'm_alkalinity', 'p_alkalinity', 'total_hardness', 'calcium_hardness',
                'chloride_ion', 'reactive_silica', 'sulphate_ion', 'total_iron',
                'total_phosphate', 'phosphate_ion', 'residual_chlorine', 'nt_factor',
                'cycle_of_concentration', 'langelier_saturation_index',
                'ryznar_corrosion_index', 'ksp_talc', 'estenite_scaling_index',
                'ratio_p_alkalinity_silica',
            ] as $col) {
                $table->string($col, 50)->nullable();
            }
            $table->timestamps();

            $table->unique('report_system_id');
        });

        /* Per-system control limits — NOT the 47-name catalogue in
           `water_quality_parameter_catalogue`. The catalogue answers "which
           parameters exist"; this answers "what does THIS system hold them to".
           `parameter_name` is the catalogue's `raw` slug. */
        Schema::create('water_quality_parameter_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('system_id')->constrained('plant_systems')->cascadeOnDelete();
            $table->string('parameter_name');
            $table->double('lower_control_limit')->nullable();
            $table->double('upper_control_limit')->nullable();
            $table->boolean('upper_control_limit_trace')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['system_id', 'parameter_name']);
            $table->index(['system_id', 'is_active']);
        });

        /* Monitoring facilities on this visit. The list is the plant's; this
           records what the visit found on each. */
        Schema::create('treatment_facilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('report_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('item_name');
            $table->string('pump_status', 20)->nullable();
            $table->unsignedInteger('stroke')->nullable();
            $table->double('estimated_lt_per_hr')->nullable();
            $table->string('tank_level', 50)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('treatment_facilities');
        Schema::dropIfExists('water_quality_parameter_settings');
        Schema::dropIfExists('water_quality_parameters');
        Schema::dropIfExists('system_operational_conditions');
        Schema::dropIfExists('report_systems');
        Schema::dropIfExists('reports');
    }
};
