<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Lifeform food a fleet carries (plundered food on an attack's way back), and whether an attack plunders food
     * ("Plunder food" on the fleet page).
     */
    public function up(): void
    {
        Schema::table('fleet_missions', function (Blueprint $table) {
            $table->double('food')->default(0)->after('deuterium');
            $table->boolean('loot_food')->default(false)->after('food');
        });
    }

    public function down(): void
    {
        Schema::table('fleet_missions', function (Blueprint $table) {
            $table->dropColumn(['food', 'loot_food']);
        });
    }
};
