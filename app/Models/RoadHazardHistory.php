<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoadHazardHistory extends Model
{
    protected $table = 'road_hazard_histories';

    protected $fillable = [
        'road_hazard_id',
        'road_hazard_category_id',
        'device_id',
        'severity',
        'note',
        'lat',
        'lng',
        'source_ip',
        'user_agent',
    ];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
    ];

    /* -------------------- Relations -------------------- */

    public function hazard(): BelongsTo
    {
        return $this->belongsTo(RoadHazard::class, 'road_hazard_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(RoadHazardCategory::class, 'road_hazard_category_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
