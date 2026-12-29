<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plant extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** A plant is visible when its customer's section is (FR-06, K-02). */
    public function scopeVisibleTo(Builder $q, ?User $user): Builder
    {
        if ($user === null || $user->seesAllSections()) return $q;

        return $q->whereIn('customer_id', Customer::query()->visibleTo($user)->select('id'));
    }

    public function systems(): HasMany
    {
        return $this->hasMany(PlantSystem::class);
    }

    /**
     * The site's contacts, primary first — the mockup's plant drawer gives PICs
     * the same list the customer drawer has ("A plant can have several
     * contacts", master.html:2501). A plant saved before this list existed has
     * its single contact in the flat `customer_pic_name` columns; `syncedPics()`
     * reads those as a one-row list so the old record still shows who to call
     * instead of an empty section.
     */
    public function pics(): HasMany
    {
        return $this->hasMany(PlantPic::class)->orderByDesc('is_primary')->orderBy('name');
    }

    /**
     * The PICs as the form and the read-only panel draw them: the list when it
     * has anything, otherwise the legacy flat columns as one contact.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function contactRows(): \Illuminate\Support\Collection
    {
        $rows = $this->pics;
        if ($rows->isNotEmpty()) {
            return $rows;
        }

        if (! filled($this->customer_pic_name)) {
            return collect();
        }

        return collect([(object) [
            'name' => $this->customer_pic_name,
            'email' => $this->plant_email,
            'title' => $this->pic_title,
            'department_name' => $this->pic_department,
            'phone_number' => $this->pic_contact_no,
            'is_primary' => true,
        ]]);
    }
}
