<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Lifeform highscore types (live highscore numbering 8-11): lifeform, lifeform economy (buildings), lifeform
     * technology (research) and lifeform discovery, for players and alliances.
     */
    public function up(): void
    {
        Schema::table('highscores', function (Blueprint $table) {
            $table->bigInteger('lifeform')->default(0);
            $table->bigInteger('lifeform_economy')->default(0);
            $table->bigInteger('lifeform_technology')->default(0);
            $table->bigInteger('lifeform_discovery')->default(0);
            $table->bigInteger('lifeform_rank')->nullable()->default(null);
            $table->bigInteger('lifeform_economy_rank')->nullable()->default(null);
            $table->bigInteger('lifeform_technology_rank')->nullable()->default(null);
            $table->bigInteger('lifeform_discovery_rank')->nullable()->default(null);
        });

        Schema::table('alliance_highscores', function (Blueprint $table) {
            $table->bigInteger('lifeform')->default(0);
            $table->bigInteger('lifeform_economy')->default(0);
            $table->bigInteger('lifeform_technology')->default(0);
            $table->bigInteger('lifeform_discovery')->default(0);
            $table->integer('lifeform_rank')->nullable();
            $table->integer('lifeform_economy_rank')->nullable();
            $table->integer('lifeform_technology_rank')->nullable();
            $table->integer('lifeform_discovery_rank')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $columns = [
            'lifeform', 'lifeform_economy', 'lifeform_technology', 'lifeform_discovery',
            'lifeform_rank', 'lifeform_economy_rank', 'lifeform_technology_rank', 'lifeform_discovery_rank',
        ];

        Schema::table('highscores', function (Blueprint $table) use ($columns) {
            $table->dropColumn($columns);
        });

        Schema::table('alliance_highscores', function (Blueprint $table) use ($columns) {
            $table->dropColumn($columns);
        });
    }
};
