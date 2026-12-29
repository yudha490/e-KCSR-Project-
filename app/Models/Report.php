<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Report extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
            'kpi_enabled' => 'boolean',
            'sdg_enabled' => 'boolean',
            'historical_data_enabled' => 'boolean',
            'site_observation_images' => 'array',
            'discussion_images' => 'array',
            'recommendation_images' => 'array',
            'monitoring_systems' => 'array',
            'kpi_data' => 'array',
            'sdg_data' => 'array',
            'historical_graphs' => 'array',
            'hidden_parameters' => 'array',
        ];
    }

    /** A report is visible when its plant's customer section is (FR-06, K-02). */
    public function scopeVisibleTo(Builder $q, ?User $user): Builder
    {
        if ($user === null || $user->seesAllSections()) return $q;

        return $q->whereIn('plant_id', Plant::query()->visibleTo($user)->select('id'));
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function plant(): BelongsTo { return $this->belongsTo(Plant::class); }
    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_report_id'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approver_id'); }
    public function systems(): HasMany { return $this->hasMany(ReportSystem::class); }

    /** Segments for the header strip; see ReportNumber::draftSegments(). */
    public function segments(): array
    {
        if ($this->report_identifier) {
            return array_map(
                fn ($v) => ['v' => $v, 'on' => true, 'pending' => false],
                explode('/', $this->report_identifier)
            );
        }

        return \App\Support\ReportNumber::draftSegments(
            $this->plant,
            $this->visit_date?->toDateString()
        );
    }
}
