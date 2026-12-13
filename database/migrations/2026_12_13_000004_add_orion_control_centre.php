<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * The Control Centre buildings (ids 4001–4007).
     *
     * @var array<int, string>
     */
    private array $buildings = [
        'intergalactic_recovery_centre',
        'lithium_electrolysis_lab',
        'metal_recycling_unit',
        'crystal_finishing_station',
        'anomaly_analysis_centre',
        'high_pressure_deuterium_tanks',
        'catalytic_convertor',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('planets', function (Blueprint $table) {
            $after = 'interstellar_anomaly_scanner';
            foreach ($this->buildings as $building) {
                $table->integer($building)->default(0)->after($after);
                $after = $building;
            }
        });

        Schema::table('users', function (Blueprint $table) {
            // Highest anomaly mission level the player has completed. Unlocks the Control Centre
            // buildings (levels 50, 100, … 350). Until anomaly missions exist it is set by admins.
            $table->unsignedInteger('orion_max_completed_mission_level')->default(0)->after('lithium');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('planets', function (Blueprint $table) {
            $table->dropColumn($this->buildings);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('orion_max_completed_mission_level');
        });
    }
};
