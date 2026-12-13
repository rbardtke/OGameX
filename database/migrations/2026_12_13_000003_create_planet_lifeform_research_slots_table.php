<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Lifeform research slot picks per planet and species: which research sits in slot 1-18 of a species' slot set.
     * Each species keeps its own set, so switching species and back restores the picks. A slot without a row holds
     * the species' own research for that slot.
     */
    public function up(): void
    {
        Schema::create('planet_lifeform_research_slots', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('planet_id');
            $table->foreign('planet_id')->references('id')->on('planets')->cascadeOnDelete();
            $table->unsignedTinyInteger('species');
            $table->unsignedTinyInteger('slot');
            $table->unsignedInteger('object_id');
            $table->timestamps();

            $table->unique(['planet_id', 'species', 'slot']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('planet_lifeform_research_slots');
    }
};
