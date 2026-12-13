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
            // Officer is active while its expiry time is in the future; null means never hired.
            $table->timestamp('officer_commander_until')->nullable();
            $table->timestamp('officer_admiral_until')->nullable();
            $table->timestamp('officer_engineer_until')->nullable();
            $table->timestamp('officer_geologist_until')->nullable();
            $table->timestamp('officer_technocrat_until')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'officer_commander_until',
                'officer_admiral_until',
                'officer_engineer_until',
                'officer_geologist_until',
                'officer_technocrat_until',
            ]);
        });
    }
};
