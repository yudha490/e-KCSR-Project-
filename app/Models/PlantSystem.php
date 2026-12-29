<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlantSystem extends Model
{
    /* The full name only. The short code is printed beside it wherever a
       program is shown (the select writes "$key — $text", the row prints the
       key itself), and keeping it here too turned the option into
       "OCWS — OCWS — Open Cooling Water System". Wording is the mockup's
       (master.html:1051), capitals and all. */
    public const TYPES = [
        'OCWS' => 'Open Cooling Water System',
        'CCWS' => 'Closed Cooling Water System',
        'BWS' => 'Boiler Water System',
        'RO' => 'Reverse Osmosis',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_make_up' => 'boolean',
            'is_coc_benchmark' => 'boolean',
            'monitoring_units' => 'array',
            'settings' => 'array',
        ];
    }

    /** A system is visible when its plant's customer section is (FR-06, K-02). */
    public function scopeVisibleTo(Builder $q, ?User $user): Builder
    {
        if ($user === null || $user->seesAllSections()) return $q;

        return $q->whereIn('plant_id', Plant::query()->visibleTo($user)->select('id'));
    }

    public function plant(): BelongsTo
    {
        return $this->belongsTo(Plant::class);
    }

    /** "13 parameters" — counted off the saved water-quality block, not stored
     *  twice.
     *
     *  ONE KEY, and it is `settings['water']['params']`. The editor has always
     *  written that; this method used to read `settings['water_quality']`, which
     *  only the seeder ever wrote — so the count on the Systems table was frozen
     *  at whatever was seeded and never followed an edit. Measured: tick four
     *  more parameters, save, and the row still printed the seeded number. */
    public function parameterCount(): int
    {
        return count($this->settings['water']['params'] ?? []);
    }
}
