<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Lifeform queues per planet: kind 1 = lifeform buildings, kind 2 = lifeform research. Both run in parallel to
     * the normal building and research queues and to each other. Kept out of building_queues/research_queues so
     * the existing queue code never sees lifeform objects.
     */
    public function up(): void
    {
        Schema::create('lifeform_queues', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('planet_id');
            $table->foreign('planet_id')->references('id')->on('planets')->cascadeOnDelete();
            $table->unsignedTinyInteger('kind');
            $table->unsignedInteger('object_id');
            $table->unsignedInteger('object_level_target');
            $table->unsignedBigInteger('time_duration')->default(0);
            $table->unsignedBigInteger('time_start')->default(0);
            $table->unsignedBigInteger('time_end')->default(0);
            $table->double('metal')->default(0);
            $table->double('crystal')->default(0);
            $table->double('deuterium')->default(0);
            $table->tinyInteger('building')->default(0);
            $table->tinyInteger('processed')->default(0);
            $table->tinyInteger('canceled')->default(0);
            $table->timestamps();

            $table->index(['planet_id', 'kind', 'processed', 'canceled']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lifeform_queues');
    }
};
