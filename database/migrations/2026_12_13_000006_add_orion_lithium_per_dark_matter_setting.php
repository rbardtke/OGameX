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
        // Lithium bought per Dark Matter. About 546 after the beta18 rework (players).
        DB::table('settings')->updateOrInsert(
            ['key' => 'orion_lithium_per_dark_matter'],
            ['value' => '546', 'created_at' => now(), 'updated_at' => now()]
        );
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        DB::table('settings')->where('key', 'orion_lithium_per_dark_matter')->delete();
    }
};
