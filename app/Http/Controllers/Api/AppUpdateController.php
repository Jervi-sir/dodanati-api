<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class AppUpdateController extends Controller
{
    /**
     * Check for app updates.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkUpdate(Request $request)
    {
        $request->validate([
            'version' => 'required|string',
            'platform' => 'required|string|in:ios,android',
        ]);

        $clientVersion = $request->input('version');
        $platform = $request->input('platform');

        // You can store these in a database or config file
        $config = [
            'ios' => [
                'latest_version' => '1.0.0',
                'store_url' => 'https://apps.apple.com/app/id123456789', // REPLACE THIS
                'min_version' => '1.0.0'
            ],
            'android' => [
                'latest_version' => '1.0.0',
                'store_url' => 'https://play.google.com/store/apps/details?id=com.jervi.dodanati', // REPLACE THIS
                'min_version' => '1.0.0'
            ]
        ];

        $platformConfig = $config[$platform] ?? null;

        if (!$platformConfig) {
            return response()->json([
                'status' => 'success',
                'data' => [
                    'has_update' => false,
                    'latest_version' => $clientVersion,
                    'store_url' => '',
                    'force_update' => false
                ]
            ]);
        }

        $latestVersion = $platformConfig['latest_version'];
        
        // Compare versions: returns -1 if client < latest
        $needsUpdate = version_compare($clientVersion, $latestVersion, '<');
        
        // Check if forced update is needed (optional logic)
        // $forceUpdate = version_compare($clientVersion, $platformConfig['min_version'], '<');

        return response()->json([
            'status' => 'success',
            'data' => [
                'has_update' => $needsUpdate,
                'latest_version' => $latestVersion,
                'store_url' => $platformConfig['store_url'],
                // 'force_update' => $forceUpdate // You can add this if you implement force update logic in app
            ]
        ]);
    }
}
