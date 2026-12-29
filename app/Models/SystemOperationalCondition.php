<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemOperationalCondition extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'gadjet_stamp_date' => 'date',
            'last_cip_date' => 'date',
        ];
    }

    public function reportSystem(): BelongsTo
    {
        return $this->belongsTo(ReportSystem::class);
    }
}
