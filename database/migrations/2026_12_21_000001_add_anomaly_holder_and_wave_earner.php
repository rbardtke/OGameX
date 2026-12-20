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
        // PvP anomalies: a player who wipes out the holding fleets holds the anomaly's remaining waves
        // (null: the scanner's owner holds it); each paid wave records who earned it.
        Schema::table('anomalies', function (Blueprint $table) {
            $table->integer('holder_user_id', false, true)->nullable()->after('user_id');
            $table->foreign('holder_user_id')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('anomaly_waves', function (Blueprint $table) {
            $table->integer('earned_by_user_id', false, true)->nullable();
            $table->foreign('earned_by_user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('anomaly_waves', function (Blueprint $table) {
            $table->dropForeign(['earned_by_user_id']);
            $table->dropColumn('earned_by_user_id');
        });
        Schema::table('anomalies', function (Blueprint $table) {
            $table->dropForeign(['holder_user_id']);
            $table->dropColumn('holder_user_id');
        });
    }
};
