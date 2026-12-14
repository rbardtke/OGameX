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
        Schema::table('anomaly_offers', function (Blueprint $table) {
            // Combat offers: the NPC fleet of every wave, fixed when the offer is scanned so the listed
            // "Random Ships" range is what a full collection brings. Null for deliveries.
            $table->json('wave_fleets')->nullable()->after('wave_offsets');
        });

        Schema::table('anomaly_waves', function (Blueprint $table) {
            // Combat waves: the NPC fleet (units and its weapons, shielding and armour levels).
            $table->json('npc_fleet')->nullable()->after('convoy_capacity');
            // Ships the wave paid (machine name => amount), collected like its resources.
            $table->json('reward_ships')->nullable()->after('deuterium');
            $table->unsignedBigInteger('battle_report_id')->nullable()->after('reward_ships');
        });

        Schema::table('fleet_missions', function (Blueprint $table) {
            // Anomaly Reward Delivery: the reward ships it brings, apart from its own NPC Large Cargos.
            $table->json('anomaly_reward_ships')->nullable()->after('anomaly_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fleet_missions', function (Blueprint $table) {
            $table->dropColumn('anomaly_reward_ships');
        });

        Schema::table('anomaly_waves', function (Blueprint $table) {
            $table->dropColumn(['npc_fleet', 'reward_ships', 'battle_report_id']);
        });

        Schema::table('anomaly_offers', function (Blueprint $table) {
            $table->dropColumn('wave_fleets');
        });
    }
};
