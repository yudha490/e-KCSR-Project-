<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The three child lists a customer record owns.
 *
 * Production keeps them in their own tables, not in a JSON block on the
 * parent — read off `database backup eskcr/ekcsr_struktur.sql`:
 *
 *   customer_pics    id, customer_id, name, email, title, department_name,
 *                    phone_number, is_primary
 *   sales_teams      id, customer_id, user_id, name, position, email, phone
 *   plus the customer's own `custom_fields` column for the "+ Add field" rows.
 *
 * A plant's contacts live in `settings.plant_pics` in the mockup, but the
 * production schema hangs them off the CUSTOMER (`customer_pics.customer_id`),
 * so a plant reads its people through the customer it belongs to. Building a
 * second table for the plant would split one address book in two.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_pics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email', 254)->nullable();
            $table->string('title')->nullable();
            $table->string('department_name')->nullable();
            $table->string('phone_number', 50)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('sales_teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            /* the account this person signs in with, when they have one; a
               roster entry can name somebody who never uses the app */
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('position')->nullable();
            $table->string('email', 254)->nullable();
            $table->string('phone', 50)->nullable();
            $table->timestamps();
        });

        if (! Schema::hasColumn('customers', 'custom_fields')) {
            Schema::table('customers', function (Blueprint $table) {
                /* the "+ Add field" rows: a list of {field, value}. A JSON
                   column, not a table: these are free-form pairs nobody queries
                   by, and production keeps them the same way. */
                $table->json('custom_fields')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_teams');
        Schema::dropIfExists('customer_pics');
        if (Schema::hasColumn('customers', 'custom_fields')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('custom_fields');
            });
        }
    }
};
