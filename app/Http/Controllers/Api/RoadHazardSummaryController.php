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
        // Note: 'waypoints' is array of {latitude, longitude}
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

        // 2. Define Search Area (Bounding Box)
        if (count($waypoints) > 0) {
            // If we have a real route, make a box around all points
            $lats = array_column($waypoints, 'latitude');
            $lngs = array_column($waypoints, 'longitude');
            
            // Add ~1km buffer (0.01 deg) to boundaries
            $buffer = 0.01; 
            $minLat = min($lats) - $buffer;
            $maxLat = max($lats) + $buffer;
            $minLng = min($lngs) - $buffer;
            $maxLng = max($lngs) + $buffer;
        } else {
            // Fallback: Straight line box if no waypoints provided
            $deltaLat = $corridorWidthM / 111320.0;
            $midLatRad = deg2rad(($fromLat + $toLat) / 2.0);
            $metersPerDegLng = 111320.0 * cos($midLatRad);
            $deltaLng = $corridorWidthM / max($metersPerDegLng, 1.0);

            $minLat = min($fromLat, $toLat) - $deltaLat;
            $maxLat = max($fromLat, $toLat) + $deltaLat;
            $minLng = min($fromLng, $toLng) - $deltaLng;
            $maxLng = max($fromLng, $toLng) + $deltaLng;
        }

        // 3. Rough Database Query (Fetch candidates)
        $hazards = RoadHazard::query()
            ->with('category')
            ->where('is_active', true)
            ->whereBetween('lat', [$minLat, $maxLat])
            ->whereBetween('lng', [$minLng, $maxLng])
            ->get();

        // 4. Fine-Grained Filtering
        $filtered = $hazards->filter(function (RoadHazard $h) use ($fromLat, $fromLng, $toLat, $toLng, $waypoints, $corridorWidthM) {
            
            // A. If we have waypoints (Polyline check)
            if (count($waypoints) > 1) {
                // Check distance to ANY segment of the route
                // Logic: minimal distance from Point H to Polyline P
                
                $hLat = (float) $h->lat;
                $hLng = (float) $h->lng;
                
                // Optimization: We could use a spatial index, but for simple arrays loop is fine
                $minDist = INF;

                for ($i = 0; $i < count($waypoints) - 1; $i++) {
                    $p1 = $waypoints[$i];
                    $p2 = $waypoints[$i+1];

                    // Check if hazard is roughly near this segment (bounding box check for segment)
                    // This creates a "mini box" around the segment to skip expensive math for far segments
                    $segMinLat = min($p1['latitude'], $p2['latitude']) - 0.002; // ~200m buffer
                    $segMaxLat = max($p1['latitude'], $p2['latitude']) + 0.002;
                    $segMinLng = min($p1['longitude'], $p2['longitude']) - 0.002;
                    $segMaxLng = max($p1['longitude'], $p2['longitude']) + 0.002;

                    if ($hLat < $segMinLat || $hLat > $segMaxLat || $hLng < $segMinLng || $hLng > $segMaxLng) {
                        continue;
                    }

                    $dist = $this->distanceToSegmentMeters(
                        $hLat, $hLng,
                        $p1['latitude'], $p1['longitude'],
                        $p2['latitude'], $p2['longitude']
                    );

                    if ($dist < $minDist) {
                        $minDist = $dist;
                    }

                    // If we found a segment close enough, we can stop and accept this hazard
                    if ($minDist <= $corridorWidthM) {
                        return true;
                    }
                }
                return false;
            }

            // B. Fallback: Straight line check
            return $this->distanceToSegmentMeters(
                (float) $h->lat, (float) $h->lng,
                $fromLat, $fromLng,
                $toLat, $toLng
            ) <= $corridorWidthM;
        });

        // 5. Group and Format Response
        $byCategory = $filtered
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
        if (count($waypoints) > 1) {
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
                'hazards_count' => $filtered->count(),
                'by_category'   => $byCategory,
            ],
        ]);
    }

    /**
     * Calculates the shortest distance from point P(lat,lng) to line segment AB.
     */
    private function distanceToSegmentMeters($pLat, $pLng, $aLat, $aLng, $bLat, $bLng)
    {
        // Use a flat-earth projection for small distances (valid for corridor checks)
        // 1 deg lat ≈ 111,320 meters
        // 1 deg lng ≈ 111,320 * cos(lat) meters
        
        $midLat = ($pLat + $aLat + $bLat) / 3.0;
        $mPerDegLat = 111320.0;
        $mPerDegLng = 111320.0 * cos(deg2rad($midLat));

        // Convert coordinates to meters relative to A (acting as 0,0)
        $xA = 0; 
        $yA = 0;
        
        $xB = ($bLng - $aLng) * $mPerDegLng;
        $yB = ($bLat - $aLat) * $mPerDegLat;
        
        $xP = ($pLng - $aLng) * $mPerDegLng;
        $yP = ($pLat - $aLat) * $mPerDegLat;

        // Vector AB
        $dx = $xB - $xA;
        $dy = $yB - $yA;

        // If A and B are essentially the same point
        $lenSq = $dx * $dx + $dy * $dy;
        if ($lenSq < 0.0001) {
             return sqrt($xP * $xP + $yP * $yP);
        }

        // Project P onto AB to find t
        // t = Dot(AP, AB) / |AB|^2
        $t = ($xP * $dx + $yP * $dy) / $lenSq;

        // Clamp t to segment [0, 1]
        if ($t < 0.0) $t = 0.0;
        if ($t > 1.0) $t = 1.0;

        // Nearest point on segment
        $nearX = $xA + $t * $dx;
        $nearY = $yA + $t * $dy;

        // Distance from P to Nearest
        $distX = $xP - $nearX;
        $distY = $yP - $nearY;

        return sqrt($distX * $distX + $distY * $distY);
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