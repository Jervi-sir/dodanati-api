<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RoadHazard extends Model
{
    protected $fillable = [
        'road_hazard_category_id',
        'device_id',
        'severity',
        'note',
        'lat',
        'lng',
        'upvotes',
        'downvotes',
        'reports_count',
        'last_reported_at',
        'is_active',
        'geog',
    ];

    protected $hidden = [
        'device_id',
    ];

    protected $casts = [
        'lat'              => 'float',
        'lng'              => 'float',
        'is_active'        => 'boolean',
        'last_reported_at' => 'datetime',
    ];

    /* -------------------- Relations -------------------- */

    public function category(): BelongsTo
    {
        return $this->belongsTo(RoadHazardCategory::class, 'road_hazard_category_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(RoadHazardHistory::class);
    }

    /* -------------------- Scopes (optional helpers) -------------------- */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
