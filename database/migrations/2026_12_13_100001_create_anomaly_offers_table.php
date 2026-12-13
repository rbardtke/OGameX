<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Orion slots bought with resources: extra scan results and extra concurrent anomaly missions.
            $table->unsignedInteger('orion_extra_scan_results')->default(0)->after('orion_max_completed_mission_level');
            $table->unsignedInteger('orion_extra_mission_slots')->default(0)->after('orion_extra_scan_results');
        });

        // Offers of the last scan of a player. A new scan replaces them; "Investigate" turns one into an anomaly.
        Schema::create('anomaly_offers', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id', false, true);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            // The planet or moon the scan was made from: distances are measured from it.
            $table->integer('planet_id', false, true)->nullable();
            $table->foreign('planet_id')->references('id')->on('planets')->nullOnDelete();
            $table->unsignedSmallInteger('galaxy');
            $table->unsignedSmallInteger('system');
            $table->unsignedTinyInteger('position');
            $table->unsignedInteger('level');
            $table->unsignedInteger('highest_level');
            $table->string('type', 32);
            $table->boolean('pvp')->default(false);
            $table->unsignedTinyInteger('stars');
            $table->unsignedTinyInteger('waves');
            // Seconds after "Investigate" at which each wave arrives.
            $table->json('wave_offsets');
            $table->unsignedBigInteger('claim_cost');
            $table->unsignedBigInteger('reward_metal');
            $table->unsignedBigInteger('reward_crystal');
            $table->unsignedBigInteger('reward_deuterium');
            $table->timestamps();

            $table->index('user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('anomaly_offers');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['orion_extra_scan_results', 'orion_extra_mission_slots']);
        });
    }
};
