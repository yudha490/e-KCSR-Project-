<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One contact of a customer — production's `customer_pics`
 * (database backup eskcr/ekcsr_struktur.sql:248).
 *
 * The column names are the production ones, not this app's: `name`, `email`,
 * `title`, `department_name`, `phone_number`, `is_primary`. A plant's "PIC at
 * site" cell reads the primary row here, which is why nothing on the plant
 * itself stores a contact.
 */
class CustomerPic extends Model
{
    protected $table = 'customer_pics';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
