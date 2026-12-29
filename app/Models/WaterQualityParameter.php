<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per reported system, all readings as text.
 *
 * `guarded = []` rather than a list: the 22 reading columns are the ERD's and
 * arrive from the form by name, and a `$fillable` list here would be a second
 * copy of the schema that drifts the first time a column is added.
 */
class WaterQualityParameter extends Model
{
    protected $guarded = [];

    /** The parameters unticked on this visit — deliberately not tested, not
     *  merely left blank. */
    protected $casts = ['not_tested' => 'array'];

    public function reportSystem(): BelongsTo
    {
        return $this->belongsTo(ReportSystem::class);
    }
}
