<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master data, four tables, column names taken from arsip dokumen/erd-ekcsr-v2.erd.json
 * so a row here can be posted to the real API later without a rename pass.
 * The system's 90-parameter block lives in `settings` (json) exactly as the ERD
 * stores it; this pass only reads the flags and the name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('customer_name');
            $table->string('hq_address')->nullable();
            $table->string('hq_phone_no', 40)->nullable();
            $table->string('city')->nullable();
            $table->string('province')->nullable();
            $table->string('tax_no', 60)->nullable();
            $table->string('industry')->nullable();
            $table->string('industry_other')->nullable();
            $table->string('business_type')->nullable();
            $table->text('brief_info')->nullable();
            $table->unsignedSmallInteger('customer_since_year')->nullable();
            // sales_sections is a LIST on the ERD (a customer can sit in several)
            $table->json('sales_sections')->nullable();
            $table->json('custom_fields')->nullable();
            $table->timestamps();
            $table->index('customer_name');
        });

        Schema::create('plants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('plant_name');
            $table->string('plant_address')->nullable();
            $table->string('plant_phone_no', 40)->nullable();
            $table->string('plant_email')->nullable();
            $table->string('customer_pic_name')->nullable();
            $table->string('pic_title')->nullable();
            $table->string('pic_department')->nullable();
            $table->string('pic_contact_no', 40)->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->index('plant_name');
        });

        Schema::create('plant_systems', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plant_id')->constrained()->cascadeOnDelete();
            $table->string('system_type', 10);       // OCWS | CCWS | BWS | RO
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_make_up')->default(false);
            $table->boolean('is_coc_benchmark')->default(false);
            $table->json('monitoring_units')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->index(['plant_id', 'system_type']);
        });

        Schema::create('chemical_inventories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('system_id')->nullable()->constrained('plant_systems')->nullOnDelete();
            $table->string('chemical_name');
            $table->string('unit', 20)->default('kg');
            /* The programs whose pickers offer this NAME — a chemical is not
               filed under one programme: NaOH-48% is dosed in cooling, boiler
               and RO systems, and a column holding one of the three would make
               the other two look unsupported. Same shape as
               `sales_sections` on customers, and derived from the catalogue on
               read, so the pair cannot disagree. */
            $table->json('programs')->nullable();
            $table->decimal('previous_stock', 12, 2)->nullable();
            $table->decimal('current_stock', 12, 2)->nullable();
            $table->decimal('strength', 12, 2)->nullable();
            $table->decimal('usage_rate', 12, 3)->nullable();
            $table->string('pump_name', 40)->nullable();
            $table->string('injection_method', 30)->nullable();
            $table->string('status', 20)->default('Normal');
            $table->timestamps();
            $table->index('chemical_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chemical_inventories');
        Schema::dropIfExists('plant_systems');
        Schema::dropIfExists('plants');
        Schema::dropIfExists('customers');
    }
};
