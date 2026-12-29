<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChemicalInventory extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'previous_stock' => 'float',
            'current_stock' => 'float',
            'strength' => 'float',
            'usage_rate' => 'float',
            'tank_level' => 'float',
            'programs' => 'array',
        ];
    }

    /**
     * A ledger row is visible when its plant is; a catalogue row with no plant
     * (the "New" name) carries no section and stays visible to every role
     * (FR-06, K-02).
     */
    public function scopeVisibleTo(Builder $q, ?User $user): Builder
    {
        if ($user === null || $user->seesAllSections()) return $q;

        return $q->where(fn (Builder $w) => $w
            ->whereNull('plant_id')
            ->orWhereIn('plant_id', Plant::query()->visibleTo($user)->select('id')));
    }

    public function plant(): BelongsTo
    {
        return $this->belongsTo(Plant::class);
    }

    public function system(): BelongsTo
    {
        return $this->belongsTo(PlantSystem::class, 'system_id');
    }
}
