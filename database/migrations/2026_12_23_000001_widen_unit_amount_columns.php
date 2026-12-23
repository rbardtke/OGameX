<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    private const array SHIPS = [
        'light_fighter', 'heavy_fighter', 'cruiser', 'battle_ship', 'battlecruiser', 'bomber', 'destroyer', 'deathstar',
        'reaper', 'pathfinder', 'small_cargo', 'large_cargo', 'colony_ship', 'recycler', 'espionage_probe',
        'crawler',
    ];

    private const array SHIPS_ON_PLANETS = ['solar_satellite'];

    private const array DEFENSE = [
        'rocket_launcher', 'light_laser', 'heavy_laser', 'gauss_cannon', 'ion_cannon', 'plasma_turret',
        'anti_ballistic_missile', 'interplanetary_missile',
    ];

    /**
     * Ship and defense amounts were signed 32-bit integers (at most 2,147,483,647).
     */
    public function up(): void
    {
        $this->changeColumns(fn (Blueprint $table, string $column) => $table->unsignedBigInteger($column));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->changeColumns(fn (Blueprint $table, string $column) => $table->integer($column));
    }

    /**
     * Give every amount column the type that $type defines, one statement per table.
     *
     * @param Closure(Blueprint, string): ColumnDefinition $type
     */
    private function changeColumns(Closure $type): void
    {
        Schema::table('planets', function (Blueprint $table) use ($type) {
            foreach ([...self::SHIPS, ...self::SHIPS_ON_PLANETS, ...self::DEFENSE] as $column) {
                $type($table, $column)->default(0)->change();
            }
        });

        Schema::table('fleet_missions', function (Blueprint $table) use ($type) {
            foreach ([...self::SHIPS, 'interplanetary_missile'] as $column) {
                $type($table, $column)->default(0)->change();
            }
        });

        Schema::table('unit_queues', function (Blueprint $table) use ($type) {
            $type($table, 'object_amount')->change();
            $type($table, 'object_amount_progress')->default(0)->change();
        });
    }
};
