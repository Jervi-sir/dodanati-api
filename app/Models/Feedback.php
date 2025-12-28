<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Feedback extends Model
{
    protected $table = 'feedbacks';

    protected $fillable = [
        'device_uuid',
        'email',
        'message',
        'meta'
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    // Optional relationship
    public function device()
    {
        return $this->belongsTo(Device::class, 'device_uuid', 'uuid');
    }
}