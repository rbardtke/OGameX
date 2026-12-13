<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Lifeform experience level per user and species (0-100). Settable in this sandbox; lifeform discovery
     * missions (how live OGame earns XP) are not implemented.
     */
    public function up(): void
    {
        Schema::create('user_lifeform_xp', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('species');
            $table->unsignedSmallInteger('level')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'species']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_lifeform_xp');
    }
};
