<?php

namespace App\Http\Controllers\Api;

use App\Models\RoadHazard;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class RoadHazardSummaryController extends Controller
{
    public function __invoke(Request $request)
    {
        // 1. Validate Input
        $data = $request->validate([
            'from_lat' => 'required|numeric',
            'from_lng' => 'required|numeric',
            'to_lat'   => 'required|numeric',
            'to_lng'   => 'required|numeric',
            'corridor_width_m' => 'nullable|numeric|min:10|max:1000',

            // The route geometry sent from Frontend
            'waypoints' => 'nullable|array',
            'waypoints.*.latitude' => 'required|numeric',
            'waypoints.*.longitude' => 'required|numeric',
        ]);

        $fromLat = (float) $data['from_lat'];
        $fromLng = (float) $data['from_lng'];
        $toLat   = (float) $data['to_lat'];
        $toLng   = (float) $data['to_lng'];

        $corridorWidthM = isset($data['corridor_width_m'])
            ? (float) $data['corridor_width_m']
            : 80.0;

        $waypoints = $data['waypoints'] ?? [];

        // 2. Build Query
        $hazardsQuery = RoadHazard::query()
            ->with(['category:id,name_en,name_fr,name_ar,slug,icon']) // Eager load specifically needed fields
            ->where('is_active', true)
            ->whereNotNull('geog');

        $hasWaypoints = count($waypoints) > 1;

        if ($hasWaypoints) {
            // Use ST_DWithin against a Linestring constructed from waypoints
            // Construct LINESTRING(lng1 lat1, lng2 lat2, ...)
            $pointsStr = collect($waypoints)
                ->map(fn($wp) => "{$wp['longitude']} {$wp['latitude']}")
                ->join(',');

            $linestringWkt = "LINESTRING($pointsStr)";

            // ST_DWithin(geog, ST_GeogFromText('LINESTRING(...)'), distance_meters)
            $hazardsQuery->whereRaw(
                "ST_DWithin(geog, ST_GeogFromText(?), ?)",
                [$linestringWkt, $corridorWidthM]
            );

        } else {
            // Fallback: Straight line distance
            // ST_DWithin(geog, ST_MakeLine(ST_MakePoint(fromLng, fromLat), ST_MakePoint(toLng, toLat))::geography, distance)
            $hazardsQuery->whereRaw(
                "ST_DWithin(
                    geog,
                    ST_MakeLine(ST_MakePoint(?, ?), ST_MakePoint(?, ?))::geography,
                    ?
                )",
                [$fromLng, $fromLat, $toLng, $toLat, $corridorWidthM]
            );
        }

        // 3. Execute Query
        $hazards = $hazardsQuery->get();

        // 4. Group and Format Response
        $byCategory = $hazards
            ->groupBy('road_hazard_category_id')
            ->map(function ($items, $categoryId) {
                $cat = optional($items->first()->category);
                return [
                    'category_id' => (int) $categoryId,
                    'slug'        => $cat?->slug,
                    'name_en'     => $cat?->name_en,
                    'name_fr'     => $cat?->name_fr,
                    'name_ar'     => $cat?->name_ar,
                    'count'       => $items->count(),
                ];
            })
            ->values()
            ->all();

        // Calculate total distance (Straight line or polyline sum)
        $distanceKm = 0;
        if ($hasWaypoints) {
            for ($i = 0; $i < count($waypoints) - 1; $i++) {
                $distanceKm += $this->haversineDistanceKm(
                    $waypoints[$i]['latitude'], $waypoints[$i]['longitude'],
                    $waypoints[$i+1]['latitude'], $waypoints[$i+1]['longitude']
                );
            }
        } else {
            $distanceKm = $this->haversineDistanceKm($fromLat, $fromLng, $toLat, $toLng);
        }

        return response()->json([
            'data' => [
                'from' => ['lat' => $fromLat, 'lng' => $fromLng],
                'to'   => ['lat' => $toLat,   'lng' => $toLng],
                'distance_km'   => $distanceKm,
                'hazards_count' => $hazards->count(),
                'by_category'   => $byCategory,
            ],
        ]);
    }

    private function haversineDistanceKm($lat1, $lng1, $lat2, $lng2)
    {
        $earthRadius = 6371; // km

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}