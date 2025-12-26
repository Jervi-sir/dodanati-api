<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Notifications\Notifiable;

class Device extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $fillable = [
        'uuid',
        'platform',
        'app_version',
        'push_token',
        'push_token_synced_at',
        'device_model',
        'os_version',
        'locale',
        'submissions_count',
        'last_seen_at',
        'extra_data',
    ];

    protected $casts = [
        'last_seen_at'         => 'datetime',
        'push_token_synced_at' => 'datetime',
        'extra_data'           => 'array',
    ];

    // hide nothing critical, but you could hide tokens if you add columns later
    protected $hidden = [
        // 'remember_token', // if you ever add it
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

    public function hazardHistories()
    {
        return $this->hasMany(RoadHazardHistory::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(DeviceActivityLog::class);
    }
}
