<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use Illuminate\Http\Request;

class DeviceAuthController extends Controller
{
    /**
     * POST /api/v1/device/auth
     *
     * Body example:
     * {
     *   "device_uuid": "abc-123",
     *   "platform": "android",
     *   "app_version": "1.0.0",
     *   "device_model": "SM-A525F",
     *   "os_version": "Android 14",
     *   "locale": "fr-DZ",
     *   "push_token": "ExponentPushToken[...]"
     * }
     *
     * Returns:
     *  - access_token (Sanctum)
     *  - token_type: "Bearer"
     *  - device: {...}
     */
    public function authenticate(Request $request)
    {
        $data = $request->validate([
            'device_uuid'  => 'required|string|max:191',
            'platform'     => 'nullable|string|max:50',
            'app_version'  => 'nullable|string|max:50',
            'device_model' => 'nullable|string|max:100',
            'os_version'   => 'nullable|string|max:50',
            'locale'       => 'nullable|string|max:10',
            'push_token'   => 'nullable|string|max:255',
            'extra_data'   => 'nullable|array',
        ]);

        // 1) Resolve or create device
        $device = Device::firstOrCreate(
            ['uuid' => $data['device_uuid']],
            [
                'platform'     => $data['platform'] ?? null,
                'app_version'  => $data['app_version'] ?? null,
                'device_model' => $data['device_model'] ?? null,
                'os_version'   => $data['os_version'] ?? null,
                'locale'       => $data['locale'] ?? null,
                'last_seen_at' => now(),
                'extra_data'   => $data['extra_data'] ?? null,
            ]
        );

        // 2) Update metadata on every call
        $device->last_seen_at = now();
        if (!empty($data['platform']))     $device->platform     = $data['platform'];
        if (!empty($data['app_version']))  $device->app_version  = $data['app_version'];
        if (!empty($data['device_model'])) $device->device_model = $data['device_model'];
        if (!empty($data['os_version']))   $device->os_version   = $data['os_version'];
        if (!empty($data['locale']))       $device->locale       = $data['locale'];
        if (!empty($data['extra_data']))   $device->extra_data   = $data['extra_data'];

        if (!empty($data['push_token'])) {
            $device->push_token = $data['push_token'];
            $device->push_token_synced_at = now();
        }

        $device->save();

        // 3) Issue Sanctum token
        // You can customize the token name, e.g. "mobile-app"
        $token = $device->createToken('device')->plainTextToken;

        return response()->json([
            'data' => [
                'access_token' => $token,
                'token_type'   => 'Bearer',
                'device'       => $device,
            ],
        ], 201);
    }

    /**
     * POST /api/v1/device/logout
     * Optional: revoke current token
     */
    public function logout(Request $request)
    {
        /** @var Device|null $device */
        $device = $request->user();

        if ($device && $request->user()->currentAccessToken()) {
            $request->user()->currentAccessToken()->delete();
        }

        return response()->json([
            'message' => 'Logged out',
        ]);
    }
}
