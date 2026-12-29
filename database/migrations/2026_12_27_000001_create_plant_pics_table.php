<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A plant's own contacts.
 *
 * The mockup's plant drawer gives PICs the same list treatment as the customer
 * drawer ("A plant can have several contacts and the table already reads one",
 * master.html:2501-2505), and the record it writes into is
 * `settings.plant_pics`. A JSON block cannot be queried, ordered or counted, so
 * the list lives in a table of its own — same shape as `customer_pics`, which
 * is the customer's equivalent (2026_12_26_000001).
 *
 * The flat `plants.customer_pic_name` / `pic_title` / `pic_department` /
 * `pic_contact_no` columns are NOT dropped: they predate this table and the
 * Plants table still reads them for a record saved before the list existed.
 * The list is the source once it has a row; see Plant::pics().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plant_pics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email', 254)->nullable();
            $table->string('title')->nullable();
            $table->string('department_name')->nullable();
            $table->string('phone_number', 50)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->index(['plant_id', 'is_primary']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plant_pics');
    }
};
