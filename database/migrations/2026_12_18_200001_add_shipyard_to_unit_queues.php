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
        // Which shipyard an order is built in: 1 the planet's Shipyard, 2 the Mecha Shipyard (its own, parallel queue).
        Schema::table('unit_queues', function (Blueprint $table) {
            $table->unsignedTinyInteger('shipyard')->default(1)->after('object_amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('unit_queues', function (Blueprint $table) {
            $table->dropColumn('shipyard');
        });
    }
};
