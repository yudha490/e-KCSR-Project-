<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Customer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'sales_sections' => 'array',
            'custom_fields' => 'array',
        ];
    }

    public function plants(): HasMany
    {
        return $this->hasMany(Plant::class);
    }

    /**
     * The customer's contacts, in the order the screen shows them: the primary
     * one first, then the rest by name. A plant's "PIC at site" reads the
     * primary row from here.
     */
    public function pics(): HasMany
    {
        return $this->hasMany(CustomerPic::class)->orderByDesc('is_primary')->orderBy('name');
    }

    /** The roster the approved report is emailed to. */
    public function salesTeams(): HasMany
    {
        return $this->hasMany(SalesTeam::class)->orderBy('name');
    }

    /** systems run at this customer's sites — the count a delete has to name. */
    public function systems(): HasManyThrough
    {
        return $this->hasManyThrough(PlantSystem::class, Plant::class);
    }

    /**
     * Every non-admin role reads only the customers whose section it carries
     * (FR-06, K-02). Admin reads all; an account with no section sees nothing.
     */
    public function scopeVisibleTo(Builder $q, ?User $user): Builder
    {
        if ($user === null || $user->seesAllSections()) return $q;

        $ids = $user->visibleSectionIds();

        return $q->where(function (Builder $w) use ($ids) {
            foreach ($ids as $id) $w->orWhereJsonContains('sales_sections', $id);
            if ($ids === []) $w->whereRaw('1 = 0');
        });
    }

    /** "3, 7" — the table prints it as tags, the form edits it as a list. */
    public function sectionLabel(): string
    {
        return collect($this->sales_sections ?? [])->implode(', ');
    }
}
