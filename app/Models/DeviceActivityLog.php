<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceActivityLog extends Model
{
    protected $table = 'device_activity_logs';

    protected $fillable = [
        'device_id',
        'event',
        'occurred_at',
        'app_version',
        'platform',
        'locale',
        'ip',
        'meta',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'meta'        => 'array',
    ];

    /* -------------------- Relations -------------------- */

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
