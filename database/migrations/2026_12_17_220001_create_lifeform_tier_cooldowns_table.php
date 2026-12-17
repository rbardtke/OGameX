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
        // When the next free reset of a planet's research tier is possible (per species slot set).
        Schema::create('planet_lifeform_tier_cooldowns', function (Blueprint $table) {
            $table->id();
            $table->integer('planet_id', false, true);
            $table->foreign('planet_id')->references('id')->on('planets')->cascadeOnDelete();
            $table->unsignedTinyInteger('species');
            $table->unsignedTinyInteger('tier');
            $table->unsignedInteger('free_reset_at');
            // The cooldown before the last free reset, put back when that reset is restored.
            $table->unsignedInteger('previous_free_reset_at')->nullable();
            $table->timestamps();
            $table->unique(['planet_id', 'species', 'tier']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('planet_lifeform_tier_cooldowns');
    }
};
