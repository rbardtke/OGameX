<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Military points built, destroyed and lost, each with its own rank, next to the military points
     * (which stay: live shows military points and military points built as separate rankings).
     */
    public function up(): void
    {
        Schema::table('highscores', function (Blueprint $table) {
            $table->bigInteger('military_built')->default(0)->after('military');
            $table->bigInteger('military_destroyed')->default(0)->after('military_built');
            $table->bigInteger('military_lost')->default(0)->after('military_destroyed');

            $table->bigInteger('military_built_rank')->nullable()->default(null)->after('military_rank');
            $table->bigInteger('military_destroyed_rank')->nullable()->default(null)->after('military_built_rank');
            $table->bigInteger('military_lost_rank')->nullable()->default(null)->after('military_destroyed_rank');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('highscores', function (Blueprint $table) {
            $table->dropColumn(['military_built', 'military_destroyed', 'military_lost', 'military_built_rank', 'military_destroyed_rank', 'military_lost_rank']);
        });
    }
};
