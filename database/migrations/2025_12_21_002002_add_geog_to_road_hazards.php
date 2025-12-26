<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ensure PostGIS exists (safe)
        DB::statement('CREATE EXTENSION IF NOT EXISTS postgis');

        // Ensure column exists
        DB::statement('ALTER TABLE road_hazards ADD COLUMN IF NOT EXISTS geog geography(Point, 4326)');

        // Function that sets geog from lat/lng
        DB::statement("
            CREATE OR REPLACE FUNCTION road_hazards_set_geog()
            RETURNS trigger AS $$
            BEGIN
                -- only compute when lat/lng are present
                IF NEW.lat IS NOT NULL AND NEW.lng IS NOT NULL THEN
                    NEW.geog := ST_SetSRID(ST_MakePoint(NEW.lng, NEW.lat), 4326)::geography;
                ELSE
                    NEW.geog := NULL;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        ");

        // Drop trigger if it already exists, then recreate (idempotent)
        DB::statement('DROP TRIGGER IF EXISTS trg_road_hazards_set_geog ON road_hazards');

        DB::statement("
            CREATE TRIGGER trg_road_hazards_set_geog
            BEFORE INSERT OR UPDATE OF lat, lng
            ON road_hazards
            FOR EACH ROW
            EXECUTE FUNCTION road_hazards_set_geog();
        ");

        // Backfill old rows once (keeps it consistent)
        DB::statement("
            UPDATE road_hazards
            SET geog = ST_SetSRID(ST_MakePoint(lng, lat), 4326)::geography
            WHERE geog IS NULL
              AND lat IS NOT NULL
              AND lng IS NOT NULL
        ");

        // Index (safe if already exists)
        DB::statement('CREATE INDEX IF NOT EXISTS road_hazards_geog_gix ON road_hazards USING GIST (geog)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS road_hazards_geog_gix');
        DB::statement('DROP TRIGGER IF EXISTS trg_road_hazards_set_geog ON road_hazards');
        DB::statement('DROP FUNCTION IF EXISTS road_hazards_set_geog()');
        DB::statement('ALTER TABLE road_hazards DROP COLUMN IF EXISTS geog');
    }
};
