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
        // Directives: running totals of counted missions ("Find 200 Artefacts"), by mission index.
        Schema::table('user_directive_tasks', function (Blueprint $table) {
            $table->json('counters')->nullable()->after('done_actions');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_directive_tasks', function (Blueprint $table) {
            $table->dropColumn('counters');
        });
    }
};
