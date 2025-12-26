<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeviceActivityLog;
use Illuminate\Http\Request;

class DeviceActivityController extends Controller
{
    public function store(Request $request)
    {
        /** @var \App\Models\Device $device */
        $device = $request->user();

        if (!$device) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $data = $request->validate([
            'event'        => 'nullable|string|max:50',
            'app_version'  => 'nullable|string|max:50',
            'platform'     => 'nullable|string|max:50',
            'device_model' => 'nullable|string|max:100',
            'os_version'   => 'nullable|string|max:50',
            'locale'       => 'nullable|string|max:10',
            'meta'         => 'nullable|array',
        ]);

        // update device metadata
        $device->last_seen_at = now();
        if (!empty($data['platform']))     $device->platform     = $data['platform'];
        if (!empty($data['app_version']))  $device->app_version  = $data['app_version'];
        if (!empty($data['device_model'])) $device->device_model = $data['device_model'];
        if (!empty($data['os_version']))   $device->os_version   = $data['os_version'];
        if (!empty($data['locale']))       $device->locale       = $data['locale'];
        $device->save();

        $log = DeviceActivityLog::create([
            'device_id'   => $device->id,
            'event'       => $data['event'] ?? 'app_open',
            'occurred_at' => now(),
            'app_version' => $data['app_version'] ?? $device->app_version,
            'platform'    => $data['platform'] ?? $device->platform,
            'locale'      => $data['locale'] ?? $device->locale,
            'ip'          => $request->ip(),
            'meta'        => $data['meta'] ?? null,
        ]);

        return response()->json([
            'data' => [
                'device_id'       => $device->id,
                'device_uuid'     => $device->uuid,
                'activity_log_id' => $log->id,
            ],
        ], 201);
    }
}
