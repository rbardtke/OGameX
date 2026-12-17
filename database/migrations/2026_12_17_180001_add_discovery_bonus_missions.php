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
        // Discovery bonus missions of an Artefact Shop event: the ones a player used, for which event.
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('discovery_bonus_event_id')->default(0);
            $table->unsignedInteger('discovery_bonus_used')->default(0);
        });
        // A discovery mission sent as an event bonus mission (higher artefact chance while the event runs).
        Schema::table('fleet_missions', function (Blueprint $table) {
            $table->boolean('discovery_bonus')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fleet_missions', function (Blueprint $table) {
            $table->dropColumn('discovery_bonus');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['discovery_bonus_event_id', 'discovery_bonus_used']);
        });
    }
};
