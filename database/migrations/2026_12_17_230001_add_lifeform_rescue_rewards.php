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
        // Lifeform Rescue waves pay lifeform experience and artefacts; the reward delivery brings them.
        Schema::table('anomaly_waves', function (Blueprint $table) {
            $table->unsignedInteger('reward_lifeform_xp')->default(0);
            $table->unsignedInteger('reward_artefacts')->default(0);
        });
        Schema::table('fleet_missions', function (Blueprint $table) {
            $table->unsignedInteger('anomaly_reward_lifeform_xp')->nullable();
            $table->unsignedInteger('anomaly_reward_artefacts')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('anomaly_waves', function (Blueprint $table) {
            $table->dropColumn(['reward_lifeform_xp', 'reward_artefacts']);
        });
        Schema::table('fleet_missions', function (Blueprint $table) {
            $table->dropColumn(['anomaly_reward_lifeform_xp', 'anomaly_reward_artefacts']);
        });
    }
};
