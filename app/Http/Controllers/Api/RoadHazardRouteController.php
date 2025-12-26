<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RoadHazard;
use App\Models\RoadHazardCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class RoadHazardRouteController extends Controller
{
      /**
     * Find the best itinerary with the least hazards.
     */
    public function itinerary(Request $request)
    {
        // 1. Validate Input
        $data = $request->validate([
            'from_lat' => 'required|numeric|between:-90,90',
            'from_lng' => 'required|numeric|between:-180,180',
            'to_lat'   => 'required|numeric|between:-90,90',
            'to_lng'   => 'required|numeric|between:-180,180',
            'corridor_width_m' => 'nullable|numeric|min:10|max:1000',
        ]);

        $fromLat = (float) $data['from_lat'];
        $fromLng = (float) $data['from_lng'];
        $toLat   = (float) $data['to_lat'];
        $toLng   = (float) $data['to_lng'];
        $corridorWidthM = isset($data['corridor_width_m']) ? (float) $data['corridor_width_m'] : 50.0;

        // 2. Fetch Routes from Google Maps (or OSRM)
        // We request 'alternatives' to get multiple path options
        $apiKey = env('GOOGLE_MAPS_API_KEY');
        
        if (!$apiKey) {
            return response()->json(['error' => 'Server misconfiguration: No Maps API Key'], 500);
        }

        $response = Http::get('https://maps.googleapis.com/maps/api/directions/json', [
            'origin'      => "{$fromLat},{$fromLng}",
            'destination' => "{$toLat},{$toLng}",
            'alternatives' => 'true',
            'key'         => $apiKey,
        ]);

        if (!$response->successful()) {
            return response()->json(['error' => 'Failed to fetch routes', 'details' => $response->body()], 502);
        }

        $routes = $response->json()['routes'] ?? [];

        if (empty($routes)) {
            return response()->json(['message' => 'No routes found'], 404);
        }

        // 3. Pre-fetch relevant hazards (Optimization)
        // Instead of querying DB for every route, get all active hazards in the massive bounding box of start/end
        // We expand the box slightly to cover curved routes
        $bufferDeg = 0.1; // ~11km buffer
        $minLat = min($fromLat, $toLat) - $bufferDeg;
        $maxLat = max($fromLat, $toLat) + $bufferDeg;
        $minLng = min($fromLng, $toLng) - $bufferDeg;
        $maxLng = max($fromLng, $toLng) + $bufferDeg;

        $candidateHazards = RoadHazard::query()
            ->with('category')
            ->where('is_active', true)
            ->whereBetween('lat', [$minLat, $maxLat])
            ->whereBetween('lng', [$minLng, $maxLng])
            ->get();

        // 4. Analyze each route
        $analyzedRoutes = [];

        foreach ($routes as $route) {
            $overviewPolyline = $route['overview_polyline']['points'];
            $pathPoints = $this->decodePolyline($overviewPolyline);

            // Filter hazards that are actually ON this specific path
            $hazardsOnPath = $candidateHazards->filter(function ($hazard) use ($pathPoints, $corridorWidthM) {
                return $this->isPointNearPolyline(
                    (float)$hazard->lat, 
                    (float)$hazard->lng, 
                    $pathPoints, 
                    $corridorWidthM
                );
            });

            // Calculate stats for this route
            $summary = $route['legs'][0] ?? [];
            $distanceText = $summary['distance']['text'] ?? '';
            $durationText = $summary['duration']['text'] ?? '';
            $durationValue = $summary['duration']['value'] ?? 0;

            $analyzedRoutes[] = [
                'summary' => $route['summary'] ?? 'Route',
                'distance_text' => $distanceText,
                'duration_text' => $durationText,
                'duration_seconds' => $durationValue,
                'overview_polyline' => $overviewPolyline, // Send back to app to draw
                'hazards_count' => $hazardsOnPath->count(),
                'hazards' => $hazardsOnPath->values()->toArray(), // The actual hazards list
                'score' => $hazardsOnPath->count() * 1000 + $durationValue, // Simple scoring: Avoid hazards first, then be fast
            ];
        }

        // 5. Sort: Best route (lowest score) first
        // Defines "Best" as: Fewest hazards. If tie, fastest route.
        usort($analyzedRoutes, fn($a, $b) => $a['score'] <=> $b['score']);

        return response()->json([
            'status' => 'success',
            'recommended_route_index' => 0, // The first one is now the best
            'routes' => $analyzedRoutes
        ]);
    }


        /* -------------------------------------------------------------------------- */
    /*                                   HELPERS                                  */
    /* -------------------------------------------------------------------------- */

    /**
     * Google Polyline Algorithm Decoder
     * Decodes an encoded polyline string into an array of ['lat', 'lng']
     */
    private function decodePolyline($encoded)
    {
        $length = strlen($encoded);
        $index = 0;
        $points = [];
        $lat = 0;
        $lng = 0;

        while ($index < $length) {
            $b = 0;
            $shift = 0;
            $result = 0;
            do {
                $b = ord($encoded[$index++]) - 63;
                $result |= ($b & 0x1f) << $shift;
                $shift += 5;
            } while ($b >= 0x20);
            $dlat = (($result & 1) ? ~($result >> 1) : ($result >> 1));
            $lat += $dlat;

            $shift = 0;
            $result = 0;
            do {
                $b = ord($encoded[$index++]) - 63;
                $result |= ($b & 0x1f) << $shift;
                $shift += 5;
            } while ($b >= 0x20);
            $dlng = (($result & 1) ? ~($result >> 1) : ($result >> 1));
            $lng += $dlng;

            $points[] = ['lat' => $lat * 1e-5, 'lng' => $lng * 1e-5];
        }

        return $points;
    }

    /**
     * Check if a point is within $corridorWidthM of a polyline.
     * Iterates through segments. Can be optimized for massive polylines but sufficient for route overviews.
     */
    private function isPointNearPolyline($pLat, $pLng, $polyPoints, $widthMeters)
    {
        // Optimization: Quick bounding box check on the hazard vs the whole line? 
        // skipped for now as we did a DB bounding box query already.

        $count = count($polyPoints);
        for ($i = 0; $i < $count - 1; $i++) {
            $start = $polyPoints[$i];
            $end = $polyPoints[$i+1];
            
            $dist = $this->distanceToSegmentMeters(
                $start['lat'], $start['lng'],
                $end['lat'], $end['lng'],
                $pLat, $pLng
            );

            if ($dist <= $widthMeters) {
                return true;
            }
        }
        return false;
    }

    // Reuse your existing distanceToSegmentMeters calculation
    private function distanceToSegmentMeters(
        float $latA, float $lngA,
        float $latB, float $lngB,
        float $latP, float $lngP
    ): float {
        $midLat = deg2rad(($latA + $latB + $latP) / 3.0);
        $mPerDegLat = 111320.0;
        $mPerDegLng = 111320.0 * cos($midLat);

        $ax = 0.0;
        $ay = 0.0;
        $bx = ($lngB - $lngA) * $mPerDegLng;
        $by = ($latB - $latA) * $mPerDegLat;
        $px = ($lngP - $lngA) * $mPerDegLng;
        $py = ($latP - $latA) * $mPerDegLat;

        $ab2 = $bx * $bx + $by * $by;
        if ($ab2 === 0.0) {
            return sqrt($px * $px + $py * $py);
        }

        $t = (($px - $ax) * ($bx - $ax) + ($py - $ay) * ($by - $ay)) / $ab2;
        $t = max(0.0, min(1.0, $t));

        $cx = $ax + $t * ($bx - $ax);
        $cy = $ay + $t * ($by - $ay);

        $dx = $px - $cx;
        $dy = $py - $cy;

        return sqrt($dx * $dx + $dy * $dy);
    }

    
    private function haversineDistanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;

        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadiusKm * $c;
    }

}
