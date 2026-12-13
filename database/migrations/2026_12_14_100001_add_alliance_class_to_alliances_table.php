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
        Schema::table('alliances', function (Blueprint $table) {
            // Alliance class: 1 Warriors, 2 Traders, 3 Researchers; null for none.
            $table->unsignedTinyInteger('alliance_class')->nullable()->after('newcomer_rank_name');
            // Last class change (or deactivation); null if a class was never selected, so the first one is free.
            $table->timestamp('alliance_class_changed_at')->nullable()->after('alliance_class');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('alliances', function (Blueprint $table) {
            $table->dropColumn(['alliance_class', 'alliance_class_changed_at']);
        });
    }
};
