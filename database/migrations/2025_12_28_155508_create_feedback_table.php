<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('feedbacks', function (Blueprint $table) {
            $table->id();
            
            // Relate to device via UUID (since uuid is the key we have from the app)
            // Note: If you want a strict foreign key, ensure 'uuid' in 'devices' is indexed/unique.
            $table->string('device_uuid')->index(); 
            
            $table->string('email')->nullable();
            $table->text('message');
            
            // Helpful to store platform version, etc. from 'meta'
            $table->json('meta')->nullable();

            $table->timestamps();
            
            // Optional: Foreign key constraint if devices table exists
            // $table->foreign('device_uuid')->references('uuid')->on('devices')->onDelete('cascade');
        });
    }

    public function down()
    {
        Schema::dropIfExists('feedbacks');
    }
};