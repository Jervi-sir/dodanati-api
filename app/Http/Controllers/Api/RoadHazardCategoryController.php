<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RoadHazardCategory;
use Illuminate\Http\Request;

class RoadHazardCategoryController extends Controller
{
    /**
     * GET /api/v1/road-hazard-categories
     */
    public function index(Request $request)
    {
        $query = RoadHazardCategory::query();

        if ($request->filled('active')) {
            $active = filter_var($request->active, FILTER_VALIDATE_BOOLEAN);
            $query->where('is_active', $active);
        } else {
            $query->where('is_active', true);
        }

        $categories = $query
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $categories,
        ]);
    }

    /**
     * GET /api/v1/road-hazard-categories/{category}
     */
    public function show(RoadHazardCategory $category)
    {
        return response()->json([
            'data' => $category,
        ]);
    }
}
