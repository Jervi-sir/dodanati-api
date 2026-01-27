<?php

use App\Http\Controllers\Api\AppUpdateController;
use App\Http\Controllers\Api\DeviceAuthController;
use App\Http\Controllers\Api\DeviceHazardHistoryController;
use App\Http\Controllers\Api\FeedbackController;
use App\Http\Controllers\Api\UpsertHazardController;
use App\Http\Controllers\Api\NearbyController;
use App\Http\Controllers\Api\RoadHazardSummaryController;
use App\Http\Controllers\Api\TaxonomyController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('app/check-update', [AppUpdateController::class, 'checkUpdate']);
    // Device auth (no auth required)
    Route::post('/device/auth', [DeviceAuthController::class, 'authenticate']);  // [is in RN]
    Route::middleware('auth:sanctum')->group(function () {
        // Route::post('/device/logout', [DeviceAuthController::class, 'logout']);
        // Route::post('/device-activity', [DeviceActivityController::class, 'store']);
    });
    Route::post('/feedback', [FeedbackController::class, 'store']);
    Route::post('/hazards-route-summary', RoadHazardSummaryController::class);     // [is in RN]

    Route::prefix('hazards')->middleware('auth:sanctum')->group(function () {
        Route::post('/', [UpsertHazardController::class, 'store']);               // [is in RN]
        Route::post('/bulk', [UpsertHazardController::class, 'storeBulk']);       // [is in RN]

        Route::get('nearby', NearbyController::class);                   // [is in RN]
        Route::get('history', DeviceHazardHistoryController::class);     // [is in RN]

        Route::get('{hazard}', [UpsertHazardController::class, 'show']);          // [is in RN]
        Route::put('{hazard}/rate', [UpsertHazardController::class, 'update']);   // [is in RN]
        Route::delete('{hazard}', [UpsertHazardController::class, 'delete']);     // [is in RN]
    });


    // Histories (admin/debug)
    // Route::middleware('auth:sanctum')->group(function () {
        // Route::get('road-hazard-histories', [RoadHazardHistoryController::class, 'index']);
        // Route::get('road-hazards/{hazard}/histories', [RoadHazardHistoryController::class, 'byHazard']);
    // });

    // Categories / Taxonomy
    // Route::get('road-hazard-categories', [RoadHazardCategoryController::class, 'index']);
    // Route::get('road-hazard-categories/{category}', [RoadHazardCategoryController::class, 'show']);
    Route::get('taxonomy/road-hazard-categories', [TaxonomyController::class, 'roadHazardCategories']); // [is in RN]
});
