<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Lifeform state per planet: the active species (0 = none) and a key/value table of lifeform building and
     * research levels keyed by object id. Levels of every species stay stored when a planet switches species.
     */
    public function up(): void
    {
        Schema::table('planets', function (Blueprint $table) {
            $table->unsignedTinyInteger('lifeform_species')->default(0);
        });

        Schema::create('planet_lifeform_levels', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('planet_id');
            $table->foreign('planet_id')->references('id')->on('planets')->cascadeOnDelete();
            $table->unsignedInteger('object_id');
            $table->unsignedInteger('level')->default(0);
            $table->timestamps();

            $table->unique(['planet_id', 'object_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('planet_lifeform_levels');

        Schema::table('planets', function (Blueprint $table) {
            $table->dropColumn('lifeform_species');
        });
    }
};
