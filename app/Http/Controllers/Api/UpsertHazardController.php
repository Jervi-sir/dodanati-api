<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\RoadHazard;
use App\Models\RoadHazardHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UpsertHazardController extends Controller
{
    /**
     * POST /api/v1/hazards
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'device_uuid'             => 'required|string|max:191',
            'road_hazard_category_id' => 'required|exists:road_hazard_categories,id',
            'severity'                => 'nullable|integer|min:1|max:5',
            'note'                    => 'nullable|string|max:500',
            'lat'                     => 'required|numeric|between:-90,90',
            'lng'                     => 'required|numeric|between:-180,180',

            // optional device extras
            'platform'     => 'nullable|string|max:50',
            'app_version'  => 'nullable|string|max:50',
            'device_model' => 'nullable|string|max:100',
            'os_version'   => 'nullable|string|max:50',
            'locale'       => 'nullable|string|max:10',
            'push_token'   => 'nullable|string|max:255',
        ]);

        return DB::transaction(function () use ($data, $request) {
            /* ---------- 1) Resolve / update Device (ONCE) ---------- */
            $device = $this->resolveDevice($data);

            // increment submissions ONCE per request
            $device->submissions_count = (int) ($device->submissions_count ?? 0) + 1;
            $device->last_seen_at = now();
            $device->save();

            /* ---------- 2) Hazard merge / create ---------- */
            $lat        = (float) $data['lat'];
            $lng        = (float) $data['lng'];
            $severity   = (int) ($data['severity'] ?? 1);
            $categoryId = (int) $data['road_hazard_category_id'];

            $thresholdMeters = 5.0;

            // tiny bounding box for candidate search
            $latDelta = $thresholdMeters / 111000.0;
            $lngDelta = $thresholdMeters / (111000.0 * max(cos(deg2rad($lat)), 0.0001));

            $candidates = RoadHazard::query()
                ->where('road_hazard_category_id', $categoryId)
                ->whereBetween('lat', [$lat - $latDelta, $lat + $latDelta])
                ->whereBetween('lng', [$lng - $lngDelta, $lng + $lngDelta])
                ->where('is_active', true)
                ->get();

            $closest = null;
            $closestDistance = null;

            foreach ($candidates as $candidate) {
                $d = $this->distanceInMeters($lat, $lng, (float) $candidate->lat, (float) $candidate->lng);
                if ($closest === null || $d < $closestDistance) {
                    $closest = $candidate;
                    $closestDistance = $d;
                }
            }

            if ($closest && $closestDistance !== null && $closestDistance <= $thresholdMeters) {
                // merge into existing hazard
                $oldCount = (int) ($closest->reports_count ?: 1);
                $newCount = $oldCount + 1;

                $oldSeverity = (int) $closest->severity;
                $newSeverity = (int) round((($oldSeverity * $oldCount) + $severity) / $newCount);

                $closest->severity         = $newSeverity;
                $closest->reports_count    = $newCount;
                $closest->last_reported_at = now();

                if (!empty($data['note'])) {
                    $closest->note = trim(($closest->note ? $closest->note . "\n" : '') . $data['note']);
                }

                // last device that reported it
                $closest->device_id = $device->id;
                $closest->save();

                // ensure geog is set (in case older rows missed it)
                $this->ensureHazardGeog($closest->id);

                $hazard         = $closest->fresh();
                $merged         = true;
                $distanceMeters = $closestDistance;
            } else {
                // create new canonical hazard
                $hazard = RoadHazard::create([
                    'road_hazard_category_id' => $categoryId,
                    'device_id'               => $device->id,
                    'severity'                => $severity,
                    'note'                    => $data['note'] ?? null,
                    'lat'                     => $lat,
                    'lng'                     => $lng,
                    'reports_count'           => 1,
                    'last_reported_at'        => now(),
                    'is_active'               => true,
                ]);

                // set geog from stored columns (safe)
                $this->ensureHazardGeog($hazard->id);

                $hazard = $hazard->fresh();
                $merged = false;
                $distanceMeters = null;
            }

            /* ---------- 3) History row ---------- */
            $history = RoadHazardHistory::create([
                'road_hazard_id'          => $hazard->id,
                'road_hazard_category_id' => $categoryId,
                'device_id'               => $device->id,
                'severity'                => $severity,
                'note'                    => $data['note'] ?? null,
                'lat'                     => $lat,
                'lng'                     => $lng,
                'source_ip'               => $request->ip(),
                'user_agent'              => $request->userAgent(),
            ]);

            return response()->json([
                'data' => $hazard->load('category', 'device'),
                'meta' => [
                    'merged'                   => $merged,
                    'distance_m'               => $distanceMeters,
                    'history_id'               => $history->id,
                    'reports_count'            => $hazard->reports_count,
                    'device_uuid'              => $device->uuid,
                    'device_submissions_count' => $device->submissions_count,
                ],
            ], $merged ? 200 : 201);
        });
    }

    /**
     * PUT /api/v1/hazards/{hazard}/rate
     */
    public function update(Request $request, RoadHazard $hazard)
    {
        $data = $request->validate([
            'device_uuid'             => 'required|string|max:191',
            'severity'                => 'nullable|integer|min:1|max:5',
            'note'                    => 'nullable|string|max:500',
            'lat'                     => 'nullable|numeric|between:-90,90',
            'lng'                     => 'nullable|numeric|between:-180,180',

            // optional device extras
            'platform'     => 'nullable|string|max:50',
            'app_version'  => 'nullable|string|max:50',
            'device_model' => 'nullable|string|max:100',
            'os_version'   => 'nullable|string|max:50',
            'locale'       => 'nullable|string|max:10',
            'push_token'   => 'nullable|string|max:255',
        ]);

        return DB::transaction(function () use ($data, $request, $hazard) {
            /* ---------- 1) Resolve / update device (ONCE) ---------- */
            $device = $this->resolveDevice($data);

            $device->submissions_count = (int) ($device->submissions_count ?? 0) + 1;
            $device->last_seen_at = now();
            $device->save();

            /* ---------- 2) Update hazard aggregate ---------- */
            $severity = (int) ($data['severity'] ?? $hazard->severity ?? 1);

            // for history row only
            $lat = isset($data['lat']) ? (float) $data['lat'] : (float) $hazard->lat;
            $lng = isset($data['lng']) ? (float) $data['lng'] : (float) $hazard->lng;

            $oldCount    = (int) ($hazard->reports_count ?: 1);
            $newCount    = $oldCount + 1;
            $oldSeverity = (int) $hazard->severity;

            $newSeverity = (int) round((($oldSeverity * $oldCount) + $severity) / $newCount);

            $hazard->severity         = $newSeverity;
            $hazard->reports_count    = $newCount;
            $hazard->last_reported_at = now();

            if (!empty($data['note'])) {
                $hazard->note = trim(($hazard->note ? $hazard->note . "\n" : '') . $data['note']);
            }

            $hazard->device_id = $device->id;
            $hazard->save();

            // ensure geog exists for this hazard (defensive)
            $this->ensureHazardGeog($hazard->id);

            /* ---------- 3) History row ---------- */
            $history = RoadHazardHistory::create([
                'road_hazard_id'          => $hazard->id,
                'road_hazard_category_id' => $hazard->road_hazard_category_id,
                'device_id'               => $device->id,
                'severity'                => $severity,
                'note'                    => $data['note'] ?? null,
                'lat'                     => $lat,
                'lng'                     => $lng,
                'source_ip'               => $request->ip(),
                'user_agent'              => $request->userAgent(),
            ]);

            return response()->json([
                'data' => $hazard->fresh()->load('category', 'device'),
                'meta' => [
                    'action'                  => 'rated',
                    'history_id'              => $history->id,
                    'reports_count'           => $hazard->reports_count,
                    'device_uuid'             => $device->uuid,
                    'device_submissions_count' => $device->submissions_count,
                ],
            ], 200);
        });
    }

    /**
     * DELETE /api/v1/hazards/{hazard}
     * Soft deactivate
     */
    public function delete(RoadHazard $hazard)
    {
        $hazard->is_active = false;
        $hazard->save();

        return response()->json([
            'message' => 'Hazard deactivated',
            'data'    => $hazard,
        ]);
    }


    /**
     * POST /api/v1/hazards/bulk
     * Body:
     * {
     *   device_uuid: "...",
     *   platform?: "...",
     *   ...
     *   items: [
     *     { road_hazard_category_id, severity?, note?, lat, lng, client_ref? }
     *   ]
     * }
     */
    public function storeBulk(Request $request)
    {
        $data = $request->validate([
            'device_uuid' => 'required|string|max:191',

            // optional device extras
            'platform'     => 'nullable|string|max:50',
            'app_version'  => 'nullable|string|max:50',
            'device_model' => 'nullable|string|max:100',
            'os_version'   => 'nullable|string|max:50',
            'locale'       => 'nullable|string|max:10',
            'push_token'   => 'nullable|string|max:255',

            // bulk items
            'items'   => 'required|array|min:1|max:500', // adjust max
            'items.*.road_hazard_category_id' => 'required|exists:road_hazard_categories,id',
            'items.*.severity' => 'nullable|integer|min:1|max:5',
            'items.*.note'     => 'nullable|string|max:500',
            'items.*.lat'      => 'required|numeric|between:-90,90',
            'items.*.lng'      => 'required|numeric|between:-180,180',

            // Optional: client-side id to map responses back
            'items.*.client_ref' => 'nullable|string|max:64',
        ]);

        return DB::transaction(function () use ($data, $request) {
            /* ---------- 1) Resolve / update Device (ONCE) ---------- */
            $device = $this->resolveDevice($data);

            $countItems = count($data['items']);
            $device->submissions_count = (int) ($device->submissions_count ?? 0) + $countItems;
            $device->last_seen_at = now();
            $device->save();

            /* ---------- 2) Bulk processing settings ---------- */
            $thresholdMeters = 5.0;

            // We'll process in chunks to keep memory sane
            $chunkSize = 80;

            $results = [];
            $now = now();

            foreach (array_chunk($data['items'], $chunkSize) as $chunkIndex => $chunk) {
                // Build a coarse bounding box for the whole chunk to prefetch candidates ONCE
                [$minLat, $maxLat, $minLng, $maxLng, $categoryIds] = $this->chunkBoundsAndCats($chunk, $thresholdMeters);

                $candidateQuery = RoadHazard::query()
                    ->whereIn('road_hazard_category_id', $categoryIds)
                    ->where('is_active', true)
                    ->whereBetween('lat', [$minLat, $maxLat])
                    ->whereBetween('lng', [$minLng, $maxLng]);

                // Small number usually; if large, consider limiting by recent/active
                $candidates = $candidateQuery->get();

                // We'll mutate candidates in memory as we merge so we don't "double-merge" badly
                // (still not perfect under concurrency; DB transaction helps)
                foreach ($chunk as $i => $item) {
                    $lat        = (float) $item['lat'];
                    $lng        = (float) $item['lng'];
                    $severity   = (int) ($item['severity'] ?? 1);
                    $categoryId = (int) $item['road_hazard_category_id'];
                    $note       = $item['note'] ?? null;
                    $clientRef  = $item['client_ref'] ?? null;

                    // Find closest candidate in same category within threshold
                    $closest = null;
                    $closestDistance = null;

                    foreach ($candidates as $cand) {
                        if ((int) $cand->road_hazard_category_id !== $categoryId) continue;

                        $d = $this->distanceInMeters($lat, $lng, (float) $cand->lat, (float) $cand->lng);

                        if ($closest === null || $d < $closestDistance) {
                            $closest = $cand;
                            $closestDistance = $d;
                        }
                    }

                    if ($closest && $closestDistance !== null && $closestDistance <= $thresholdMeters) {
                        // merge
                        $oldCount = (int) ($closest->reports_count ?: 1);
                        $newCount = $oldCount + 1;

                        $oldSeverity = (int) $closest->severity;
                        $newSeverity = (int) round((($oldSeverity * $oldCount) + $severity) / $newCount);

                        $closest->severity         = $newSeverity;
                        $closest->reports_count    = $newCount;
                        $closest->last_reported_at = $now;

                        if (!empty($note)) {
                            $closest->note = trim(($closest->note ? $closest->note . "\n" : '') . $note);
                        }

                        $closest->device_id = $device->id;
                        $closest->save();

                        $this->ensureHazardGeog($closest->id);

                        $hazard = $closest->fresh();
                        $merged = true;
                        $distanceMeters = $closestDistance;
                    } else {
                        // create
                        $hazard = RoadHazard::create([
                            'road_hazard_category_id' => $categoryId,
                            'device_id'               => $device->id,
                            'severity'                => $severity,
                            'note'                    => $note,
                            'lat'                     => $lat,
                            'lng'                     => $lng,
                            'reports_count'           => 1,
                            'last_reported_at'        => $now,
                            'is_active'               => true,
                        ]);

                        $this->ensureHazardGeog($hazard->id);

                        // Add newly created hazard to candidates array so next items can merge into it
                        $candidates->push($hazard);

                        $hazard = $hazard->fresh();
                        $merged = false;
                        $distanceMeters = null;
                    }

                    // history
                    $history = RoadHazardHistory::create([
                        'road_hazard_id'          => $hazard->id,
                        'road_hazard_category_id' => $categoryId,
                        'device_id'               => $device->id,
                        'severity'                => $severity,
                        'note'                    => $note,
                        'lat'                     => $lat,
                        'lng'                     => $lng,
                        'source_ip'               => $request->ip(),
                        'user_agent'              => $request->userAgent(),
                    ]);

                    $results[] = [
                        'client_ref' => $clientRef,
                        'hazard_id'  => $hazard->id,
                        'history_id' => $history->id,
                        'merged'     => $merged,
                        'distance_m' => $distanceMeters,
                        'reports_count' => (int) $hazard->reports_count,
                    ];
                }
            }

            // Optional: return enriched hazards (heavier response)
            // $hazardIds = array_values(array_unique(array_map(fn($r) => $r['hazard_id'], $results)));
            // $hazards = RoadHazard::with(['category', 'device'])->whereIn('id', $hazardIds)->get()->keyBy('id');

            return response()->json([
                'meta' => [
                    'device_uuid' => $device->uuid,
                    'processed'   => count($results),
                ],
                'data' => $results,
            ], 207); // Multi-Status (or 200)
        });
    }



    /* -------------------- Helpers -------------------- */

    private function ensureHazardGeog(int $hazardId): void
    {
        // only fill if null
        DB::table('road_hazards')
            ->where('id', $hazardId)
            ->whereNull('geog')
            ->update([
                'geog' => DB::raw('ST_SetSRID(ST_MakePoint(lng, lat), 4326)::geography'),
            ]);
    }

    private function distanceInMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371000.0;

        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
    /**
     * Compute bounds expanded by threshold and category IDs for prefetch candidates.
     */
    private function chunkBoundsAndCats(array $items, float $thresholdMeters): array
    {
        $minLat =  999;
        $maxLat = -999;
        $minLng =  999;
        $maxLng = -999;

        $catIds = [];

        foreach ($items as $it) {
            $lat = (float) $it['lat'];
            $lng = (float) $it['lng'];
            $catIds[] = (int) $it['road_hazard_category_id'];

            $minLat = min($minLat, $lat);
            $maxLat = max($maxLat, $lat);
            $minLng = min($minLng, $lng);
            $maxLng = max($maxLng, $lng);
        }

        $catIds = array_values(array_unique($catIds));

        // expand bounds by threshold
        // conservative: use maxLat for lngDelta divisor
        $padLat = $thresholdMeters / 111000.0;

        // Using mid-lat for lngDelta
        $midLat = ($minLat + $maxLat) / 2.0;
        $padLng = $thresholdMeters / (111000.0 * max(cos(deg2rad($midLat)), 0.0001));

        return [
            $minLat - $padLat,
            $maxLat + $padLat,
            $minLng - $padLng,
            $maxLng + $padLng,
            $catIds,
        ];
    }

    /**
     * Resolve or create a Device and refresh its metadata.
     * NOTE: does NOT increment submissions_count (handled by caller).
     */
    private function resolveDevice(array $data): Device
    {
        $device = Device::firstOrCreate(
            ['uuid' => $data['device_uuid']],
            [
                'platform'     => $data['platform'] ?? null,
                'app_version'  => $data['app_version'] ?? null,
                'device_model' => $data['device_model'] ?? null,
                'os_version'   => $data['os_version'] ?? null,
                'locale'       => $data['locale'] ?? null,
                'last_seen_at' => now(),
            ]
        );

        // refresh metadata (no counter)
        $device->last_seen_at = now();

        if (!empty($data['platform']))     $device->platform     = $data['platform'];
        if (!empty($data['app_version']))  $device->app_version  = $data['app_version'];
        if (!empty($data['device_model'])) $device->device_model = $data['device_model'];
        if (!empty($data['os_version']))   $device->os_version   = $data['os_version'];
        if (!empty($data['locale']))       $device->locale       = $data['locale'];

        if (!empty($data['push_token'])) {
            $device->push_token = $data['push_token'];
            $device->push_token_synced_at = now();
        }

        $device->save();

        return $device;
    }
}
