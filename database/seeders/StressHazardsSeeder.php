<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StressHazardsSeeder extends Seeder
{
    private int $devicesCount = 200;
    private int $hazardsCount = 200_000;

    // For 1M, 200 is too small. Use 2k–10k depending on RAM.
    private int $chunk = 5000;

    // If you want to also create histories, enable this (but beware scale).
    private bool $seedHistories = false;
    private int $maxHistoriesPerHazard = 3;

    // If you have PostGIS geog column, backfill at the end (fast single SQL)
    private bool $backfillGeog = true;

    public function run(): void
    {
        DB::disableQueryLog();

        $now = now();

        /* -------------------- 1) Categories (ONLY 2) -------------------- */
        $categories = [
            ['name_en' => 'Speed bump', 'name_fr' => 'Dos d’âne', 'name_ar' => 'مطبة', 'slug' => 'speed_bump', 'icon' => 'speed-bump', 'is_active' => 1],
            ['name_en' => 'Pothole',    'name_fr' => 'Nid-de-poule', 'name_ar' => 'حفرة', 'slug' => 'pothole',    'icon' => 'pothole',    'is_active' => 1],
        ];

        DB::table('road_hazard_categories')->upsert(
            array_map(fn ($c) => $c + ['created_at' => $now, 'updated_at' => $now], $categories),
            ['slug'],
            ['name_en','name_fr','name_ar','icon','is_active','updated_at']
        );

        $categoryIds = DB::table('road_hazard_categories')
            ->whereIn('slug', ['speed_bump', 'pothole'])
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if (count($categoryIds) !== 2) {
            throw new \RuntimeException("Expected exactly 2 categories (speed_bump, pothole). Found: " . count($categoryIds));
        }

        /* -------------------- 2) Devices -------------------- */
        $remaining = $this->devicesCount;

        while ($remaining > 0) {
            $take = min($remaining, $this->chunk);
            $rows = [];

            for ($i = 0; $i < $take; $i++) {
                $platform = $this->pickWeighted([
                    'android' => 0.75,
                    'ios'     => 0.23,
                    'web'     => 0.02,
                ]);

                $rows[] = [
                    'uuid' => (string) Str::uuid(),
                    'platform' => $platform,
                    'app_version' => $this->randomAppVersion(),
                    'push_token' => null,
                    'push_token_synced_at' => null,
                    'device_model' => $platform === 'ios' ? 'iPhone' : 'Android',
                    'os_version' => $platform === 'ios' ? 'iOS 17' : 'Android 14',
                    'locale' => $this->pickWeighted([
                        'fr-DZ' => 0.60,
                        'ar-DZ' => 0.35,
                        'en-US' => 0.05,
                    ]),
                    'submissions_count' => 0,
                    'last_seen_at' => $now->copy()->subDays(rand(0, 30))->subMinutes(rand(0, 1440)),
                    'extra_data' => json_encode(['seed' => true]),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('devices')->insert($rows);
            $remaining -= $take;
        }

        // keep device ids in memory (200 only, trivial)
        $deviceIds = DB::table('devices')->inRandomOrder()->limit($this->devicesCount)->pluck('id')->all();
        if (empty($deviceIds)) {
            throw new \RuntimeException("No devices found/created.");
        }

        /* -------------------- 3) Hazards (1,000,000) -------------------- */
        $remaining = $this->hazardsCount;

        // If histories enabled and you want to rely on contiguous IDs, capture base
        $baseHazardId = null;
        if ($this->seedHistories) {
            $baseHazardId = (int) (DB::table('road_hazards')->max('id') ?? 0);
        }

        while ($remaining > 0) {
            $take = min($remaining, $this->chunk);

            $hazardsRows = [];
            for ($i = 0; $i < $take; $i++) {
                [$lat, $lng] = $this->randomAlgeriaLatLngMostlyNorth();
                $deviceId = $deviceIds[array_rand($deviceIds)];
                $catId = $categoryIds[array_rand($categoryIds)];

                $createdAt = $now->copy()->subDays(rand(0, 60))->subMinutes(rand(0, 1440));

                $hazardsRows[] = [
                    'road_hazard_category_id' => $catId,
                    'device_id' => $deviceId,
                    'severity' => rand(1, 5),
                    'note' => (rand(1, 100) <= 10) ? $this->randomNote() : null, // 10% notes
                    'lat' => $lat,
                    'lng' => $lng,
                    'upvotes' => rand(0, 200),   // still safe for unsignedSmallInteger
                    'downvotes' => rand(0, 50),
                    'reports_count' => 1,
                    'last_reported_at' => $createdAt,
                    'is_active' => (rand(1, 100) <= 97) ? 1 : 0,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ];
            }

            DB::table('road_hazards')->insert($hazardsRows);

            // Optional histories (NOT recommended at 1M unless you really need it)
            if ($this->seedHistories) {
                // ⚠️ This assumes seeding runs alone and IDs are contiguous.
                // If not, do NOT enable histories like this.
                $startId = $baseHazardId + 1;
                $endId   = $baseHazardId + $take;

                $histRows = [];
                for ($hazardId = $startId; $hazardId <= $endId; $hazardId++) {
                    $k = rand(1, $this->maxHistoriesPerHazard);

                    for ($j = 0; $j < $k; $j++) {
                        // create a near-by point but still DZ bounded
                        // (we don’t know the exact hazard point here without storing it,
                        // so we generate a fresh north-biased point for history too)
                        [$lat, $lng] = $this->randomAlgeriaLatLngMostlyNorth();

                        $t = $now->copy()->subDays(rand(0, 60))->subMinutes(rand(0, 1440));

                        $histRows[] = [
                            'road_hazard_id' => $hazardId,
                            'road_hazard_category_id' => $categoryIds[array_rand($categoryIds)],
                            'device_id' => $deviceIds[array_rand($deviceIds)],
                            'severity' => rand(1, 5),
                            'note' => (rand(1, 100) <= 10) ? $this->randomNote() : null,
                            'lat' => $lat,
                            'lng' => $lng,
                            'source_ip' => null,
                            'user_agent' => null,
                            'created_at' => $t,
                            'updated_at' => $t,
                        ];
                    }
                }

                foreach (array_chunk($histRows, $this->chunk) as $chunkRows) {
                    DB::table('road_hazard_histories')->insert($chunkRows);
                }

                $baseHazardId += $take;
            }

            $remaining -= $take;
        }

        /* -------------------- 4) PostGIS geog backfill (recommended) -------------------- */
        if ($this->backfillGeog && $this->columnExists('road_hazards', 'geog')) {
            // One SQL update: sets geog for all rows missing it
            DB::statement("
                UPDATE road_hazards
                SET geog = ST_SetSRID(ST_MakePoint(lng, lat), 4326)::geography
                WHERE geog IS NULL
            ");
        }
    }

    /* -------------------- Helpers -------------------- */

    private function columnExists(string $table, string $column): bool
    {
        // Works in Postgres
        $res = DB::selectOne("
            SELECT 1
            FROM information_schema.columns
            WHERE table_name = ?
              AND column_name = ?
            LIMIT 1
        ", [$table, $column]);

        return (bool) $res;
    }

    private function pickWeighted(array $items): string
    {
        $r = mt_rand() / mt_getrandmax();
        $sum = 0.0;
        foreach ($items as $k => $w) {
            $sum += $w;
            if ($r <= $sum) return (string) $k;
        }
        return (string) array_key_last($items);
    }

    private function randomAppVersion(): string
    {
        return rand(1, 3) . '.' . rand(0, 9) . '.' . rand(0, 9);
    }

    /**
     * DZ-only, mostly North. Inside North: West/East heavy, then Center.
     * Also allows a small % in the South to keep realism.
     */
    private function randomAlgeriaLatLngMostlyNorth(): array
    {
        // region pick
        $region = $this->pickWeighted([
            'north' => 0.90,
            'south' => 0.10,
        ]);

        if ($region === 'south') {
            // Low density south clusters
            $clusters = [
                [27.6740, 8.1120, 0.40, 0.35, 0.35], // Ghardaia-ish
                [23.3500, 5.6100, 0.35, 0.45, 0.45], // Tamanrasset-ish
                [29.2500, 0.2300, 0.25, 0.40, 0.40], // Bechar-ish
            ];
            return $this->pickGaussianCluster($clusters, 18.9, 37.1, -8.7, 11.9);
        }

        // NORTH (coastal + tell): prefer west/east a lot
        $northClusters = [
            // West
            [35.6969, -0.6331, 0.20, 0.12, 0.18], // Oran
            [35.2060, -0.6380, 0.08, 0.12, 0.18], // Sidi Bel Abbès-ish
            [35.4000, 1.3200,  0.06, 0.12, 0.18], // Tiaret-ish

            // Center
            [36.7538, 3.0588,  0.20, 0.12, 0.18], // Algiers
            [36.4700, 2.8300,  0.05, 0.12, 0.18], // Blida-ish
            [36.7525, 5.0550,  0.05, 0.12, 0.18], // Bejaia

            // East
            [36.3650, 6.6147,  0.16, 0.12, 0.18], // Constantine
            [36.9000, 7.7700,  0.10, 0.12, 0.18], // Annaba
            [36.1900, 5.4100,  0.05, 0.12, 0.18], // Setif-ish
            [34.8400, 5.7300,  0.05, 0.15, 0.20], // Biskra (still north-ish edge)
        ];

        // North bbox (safer): lat 33.5..37.2
        return $this->pickGaussianCluster($northClusters, 33.5, 37.2, -8.7, 11.9);
    }

    /**
     * clusters: [lat0, lng0, weight, stdLat, stdLng]
     */
    private function pickGaussianCluster(array $clusters, float $minLat, float $maxLat, float $minLng, float $maxLng): array
    {
        $r = mt_rand() / mt_getrandmax();
        $sum = 0.0;

        $chosen = $clusters[array_key_first($clusters)];
        foreach ($clusters as $c) {
            $sum += $c[2];
            if ($r <= $sum) { $chosen = $c; break; }
        }

        [$lat0, $lng0, $_w, $stdLat, $stdLng] = $chosen;

        $lat = $lat0 + $this->randNormal() * $stdLat;
        $lng = $lng0 + $this->randNormal() * $stdLng;

        // clamp to provided bbox (and overall DZ bbox safety)
        $lat = max(18.9, min(37.1, $lat));
        $lng = max(-8.7, min(11.9, $lng));

        $lat = max($minLat, min($maxLat, $lat));
        $lng = max($minLng, min($maxLng, $lng));

        return [$this->round7($lat), $this->round7($lng)];
    }

    private function randNormal(): float
    {
        $u = max(1e-9, mt_rand() / mt_getrandmax());
        $v = max(1e-9, mt_rand() / mt_getrandmax());
        return sqrt(-2.0 * log($u)) * cos(2.0 * M_PI * $v);
    }

    private function round7(float $v): string
    {
        return number_format($v, 7, '.', '');
    }

    private function randomNote(): string
    {
        $notes = [
            "Attention, خطر في الطريق",
            "Dos d’âne غير مهيأ",
            "حفرة كبيرة",
            "Signalisation faible",
            "Ralentir هنا",
        ];
        return $notes[array_rand($notes)];
    }
}
