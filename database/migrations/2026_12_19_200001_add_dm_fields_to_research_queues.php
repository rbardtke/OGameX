<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Research can be halved once, then completed (like buildings and the shipyard).
     */
    public function up(): void
    {
        Schema::table('research_queues', function (Blueprint $table) {
            $table->tinyInteger('dm_halved')->default(0)->after('processed');
            $table->tinyInteger('dm_completed')->default(0)->after('dm_halved');
        });

        // Research in progress that was already shortened by a halving counts as halved.
        DB::table('research_queues')
            ->where('processed', 0)
            ->where('canceled', 0)
            ->where('building', 1)
            ->whereRaw('time_end - time_start < time_duration')
            ->update(['dm_halved' => 1]);
    }

    public function down(): void
    {
        Schema::table('research_queues', function (Blueprint $table) {
            $table->dropColumn(['dm_halved', 'dm_completed']);
        });
    }
};
