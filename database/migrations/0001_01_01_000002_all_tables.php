<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        /* -------------------- DEVICES -------------------- */
        Schema::create('devices', function (Blueprint $table) {
            $table->id();

            // persistent identifier from app (stored in AsyncStorage)
            $table->string('uuid')->unique();

            // basic info
            $table->string('platform')->nullable();      // ios / android / web
            $table->string('app_version')->nullable();   // e.g. 1.0.0

            // push notifications
            $table->string('push_token')->nullable();    // Expo push token / FCM token
            $table->timestamp('push_token_synced_at')->nullable();

            // nice-to-have extra info
            $table->string('device_model')->nullable();  // e.g. "iPhone 13", "SM-A525F"
            $table->string('os_version')->nullable();    // e.g. "iOS 17.1", "Android 14"
            $table->string('locale', 10)->nullable();    // e.g. "fr-DZ", "ar-DZ", "en-US"

            // usage stats
            $table->unsignedInteger('submissions_count')->default(0);
            $table->timestamp('last_seen_at')->nullable();

            // flexible extra data
            $table->json('extra_data')->nullable();      // JSON for anything else

            $table->timestamps();
        });

        /* -------------------- CATEGORIES -------------------- */
        Schema::create('road_hazard_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name_en');          // "Speed bump", "Pothole", "Red light"
            $table->string('name_fr');
            $table->string('name_ar');

            $table->string('slug')->unique();    // "speed_bump", "pothole", "red_light"
            $table->string('icon')->nullable();  // Optional: icon name / path
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        /* -------------------- HAZARDS (canonical) -------------------- */
        Schema::create('road_hazards', function (Blueprint $table) {
            $table->id();

            // category: speed bump, pothole, red light, etc.
            $table->foreignId('road_hazard_category_id')
                ->constrained('road_hazard_categories')
                ->cascadeOnDelete();

            // device that first created this hazard (optional)
            $table->foreignId('device_id')
                ->nullable()
                ->constrained('devices')
                ->nullOnDelete();

            $table->tinyInteger('severity')->default(1); // 1–5
            $table->text('note')->nullable();

            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);

            $table->unsignedSmallInteger('upvotes')->default(0);
            $table->unsignedSmallInteger('downvotes')->default(0);

            $table->unsignedInteger('reports_count')->default(1);
            $table->timestamp('last_reported_at')->nullable();

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->index(['lat', 'lng']);
            $table->index(['road_hazard_category_id']);
            $table->index(['device_id']);
            $table->index(['is_active']);
        });

        /* -------------------- HAZARD HISTORIES (raw submissions) -------------------- */
        Schema::create('road_hazard_histories', function (Blueprint $table) {
            $table->id();

            // link to canonical hazard
            $table->foreignId('road_hazard_id')
                ->constrained('road_hazards')
                ->cascadeOnDelete();

            // category at time of submission
            $table->foreignId('road_hazard_category_id')
                ->constrained('road_hazard_categories')
                ->cascadeOnDelete();

            // device that submitted this history entry
            $table->foreignId('device_id')
                ->nullable()
                ->constrained('devices')
                ->nullOnDelete();

            $table->tinyInteger('severity')->default(1);
            $table->text('note')->nullable();

            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);

            $table->string('source_ip', 45)->nullable();
            $table->text('user_agent')->nullable();

            $table->timestamps();

            $table->index(['road_hazard_id']);
            $table->index(['road_hazard_category_id']);
            $table->index(['device_id']);
        });

        /* -------------------- DEVICE ACTIVITY (app opens) -------------------- */
        Schema::create('device_activity_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('device_id')
                ->constrained('devices')
                ->cascadeOnDelete();

            // e.g. "app_open", "foreground", "background"
            $table->string('event')->default('app_open');

            $table->timestamp('occurred_at')->useCurrent();

            // optional context
            $table->string('app_version')->nullable();
            $table->string('platform')->nullable();
            $table->string('locale', 10)->nullable();
            $table->string('ip', 45)->nullable();

            $table->json('meta')->nullable(); // anything else if needed

            $table->timestamps();

            $table->index(['device_id', 'event']);
            $table->index(['occurred_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('device_activity_logs');
        Schema::dropIfExists('road_hazard_histories');
        Schema::dropIfExists('road_hazards');
        Schema::dropIfExists('road_hazard_categories');
        Schema::dropIfExists('devices');
    }
};
