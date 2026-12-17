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
            // Discovery missions sent (the allowance counter) and lifeform finds (the discovery highscore).
            $table->unsignedInteger('discovery_missions_sent')->default(0);
            $table->unsignedInteger('lifeform_discoveries')->default(0);
            // Species the player has discovered (LifeformSpecies values); null: not yet tracked.
            $table->json('lifeforms_discovered')->nullable();
        });
        Schema::table('user_lifeform_xp', function (Blueprint $table) {
            // Experience gathered towards the next level.
            $table->unsignedInteger('xp')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_lifeform_xp', function (Blueprint $table) {
            $table->dropColumn('xp');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['discovery_missions_sent', 'lifeform_discoveries', 'lifeforms_discovered']);
        });
    }
};
