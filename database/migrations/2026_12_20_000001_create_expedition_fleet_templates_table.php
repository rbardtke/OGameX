<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Expedition fleet templates (Admiral): ships, fleet speed and expedition time, sent from the galaxy's deep space
     * row.
     */
    public function up(): void
    {
        Schema::create('expedition_fleet_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->string('name');
            // Ship counts by ship id: {"202": 100, "210": 1}
            $table->json('ships');
            // Fleet speed in percent (10-100; 5% steps for the General).
            $table->unsignedTinyInteger('speed')->default(100);
            // Expedition (holding) time in hours.
            $table->unsignedTinyInteger('expedition_time')->default(1);
            $table->timestamps();

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expedition_fleet_templates');
    }
};
