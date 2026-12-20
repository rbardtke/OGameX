<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * The target's lifeform bonuses at scan time (live OGame's report API data carries them for combat simulators):
     * the class booster and each unit's weapon, shield, armour, cargo, speed and fuel bonus. Null for older reports.
     */
    public function up(): void
    {
        Schema::table('espionage_reports', function (Blueprint $table) {
            $table->json('lifeform_bonuses')->nullable()->after('research');
        });
    }

    public function down(): void
    {
        Schema::table('espionage_reports', function (Blueprint $table) {
            $table->dropColumn('lifeform_bonuses');
        });
    }
};
