<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RoadHazardCategory extends Model
{
    protected $fillable = [
        'name',
        'name_en',
        'name_fr',
        'name_ar',
        'slug',
        'icon',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /* -------------------- Relations -------------------- */

    public function hazards(): HasMany
    {
        return $this->hasMany(RoadHazard::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(RoadHazardHistory::class);
    }
}
