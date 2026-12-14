<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Delivery types at the time of this migration (they pay resources only).
     *
     * @var array<string>
     */
    private const array DELIVERY_TYPES = ['delivery_metal', 'delivery_crystal', 'delivery_deuterium', 'valuable_delivery', 'lost_deliveries', 'mysterious_cloud_nebula'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['anomaly_offers', 'anomalies'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                // Share of the reward value paid as ships, rolled per offer: 0 resources only, 1 ships only, else mixed.
                $table->double('ship_share')->default(0)->after('reward_deuterium');
            });

            // Combat rows made before: their stored resources stay as they are and their waves keep paying the full
            // ship share, as they did.
            DB::table($table)->whereNotIn('type', self::DELIVERY_TYPES)->update(['ship_share' => 1.0]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['anomaly_offers', 'anomalies'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('ship_share');
            });
        }
    }
};
