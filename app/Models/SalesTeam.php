<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person on a customer's sales roster — production's `sales_teams`
 * (database backup eskcr/ekcsr_struktur.sql:1136).
 *
 * The roster is what the approved report is emailed to, and it is drawn from
 * the customer's sales section. `user_id` is nullable: a roster entry can name
 * somebody who never signs in.
 */
class SalesTeam extends Model
{
    protected $table = 'sales_teams';

    protected $guarded = ['id'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
