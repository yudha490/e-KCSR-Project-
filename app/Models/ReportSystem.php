<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ReportSystem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_coc_benchmark' => 'boolean'];
    }

    public function report(): BelongsTo { return $this->belongsTo(Report::class); }

    public function plantSystem(): BelongsTo
    {
        return $this->belongsTo(PlantSystem::class);
    }

    public function operational(): HasOne
    {
        return $this->hasOne(SystemOperationalCondition::class);
    }

    public function water(): HasOne
    {
        return $this->hasOne(WaterQualityParameter::class);
    }

    /** The program code, read from the plant system it points at. */
    public function program(): ?string
    {
        return $this->plantSystem?->system_type;
    }
}
