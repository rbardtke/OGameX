<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up(): void
    {
        // Orion (Interstellar Anomaly Scanner) is a per-universe switch in live OGame: only universes
        // opened from 6 Nov 2026 have it. Off by default so existing universes are unaffected.
        DB::table('settings')->updateOrInsert(
            ['key' => 'orion_enabled'],
            ['value' => '0', 'created_at' => now(), 'updated_at' => now()]
        );
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        DB::table('settings')->where('key', 'orion_enabled')->delete();
    }
};
