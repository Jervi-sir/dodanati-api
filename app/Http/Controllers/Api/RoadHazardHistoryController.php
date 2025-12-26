<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RoadHazard;
use App\Models\RoadHazardHistory;
use Illuminate\Http\Request;

class RoadHazardHistoryController extends Controller
{
    /**
     * GET /api/v1/road-hazard-histories
     */
    public function index(Request $request)
    {
        $query = RoadHazardHistory::query()
            ->with(['hazard', 'category', 'device']);

        if ($request->filled('road_hazard_id')) {
            $query->where('road_hazard_id', $request->road_hazard_id);
        }

        if ($request->filled('road_hazard_category_id')) {
            $query->where('road_hazard_category_id', $request->road_hazard_category_id);
        }

        if ($request->filled('device_id')) {
            $query->where('device_id', $request->device_id);
        }

        $histories = $query
            ->orderByDesc('id')
            ->paginate(50);

        return response()->json([
            'data' => $histories->items(),
            'meta' => [
                'current_page' => $histories->currentPage(),
                'last_page'    => $histories->lastPage(),
                'total'        => $histories->total(),
            ],
        ]);
    }

    /**
     * GET /api/v1/road-hazards/{hazard}/histories
     */
    public function byHazard(RoadHazard $hazard)
    {
        $histories = $hazard->histories()
            ->with(['category', 'device'])
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json([
            'data' => $histories,
        ]);
    }
}
