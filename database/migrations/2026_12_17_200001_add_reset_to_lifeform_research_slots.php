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
        // object_id 0: the slot is empty (its tier was reset). previous_object_id/reset_at: the pick before the reset,
        // which can be restored for an hour.
        Schema::table('planet_lifeform_research_slots', function (Blueprint $table) {
            $table->unsignedInteger('previous_object_id')->nullable();
            $table->unsignedInteger('reset_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('planet_lifeform_research_slots', function (Blueprint $table) {
            $table->dropColumn(['previous_object_id', 'reset_at']);
        });
    }
};
