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
        foreach (['highscores', 'alliance_highscores'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->bigInteger('honour')->default(0)->after('military');
                $table->bigInteger('honour_rank')->nullable()->default(null)->after('military_rank');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['highscores', 'alliance_highscores'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['honour', 'honour_rank']);
            });
        }
    }
};
