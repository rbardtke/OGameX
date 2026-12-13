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
        Schema::create('anomalies', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id', false, true);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            // The body the anomaly was scanned from; rewards are delivered there.
            $table->integer('planet_id', false, true)->nullable();
            $table->foreign('planet_id')->references('id')->on('planets')->nullOnDelete();
            $table->unsignedSmallInteger('galaxy');
            $table->unsignedSmallInteger('system');
            $table->unsignedTinyInteger('position');
            $table->unsignedInteger('level');
            $table->string('type', 32);
            $table->boolean('pvp')->default(false);
            $table->unsignedTinyInteger('stars');
            $table->unsignedTinyInteger('waves');
            $table->unsignedBigInteger('claim_cost');
            $table->unsignedBigInteger('reward_metal');
            $table->unsignedBigInteger('reward_crystal');
            $table->unsignedBigInteger('reward_deuterium');
            // Unix timestamps: investigated, last wave, rewards gone (last wave + 1 h), removed by the player.
            $table->unsignedInteger('started_at');
            $table->unsignedInteger('last_wave_at');
            $table->unsignedInteger('expires_at');
            $table->unsignedInteger('removed_at')->nullable();
            // Whether the "Anomaly dissipating" message has been sent.
            $table->boolean('dissipated')->default(false);
            $table->timestamps();

            $table->index('user_id');
            $table->index(['galaxy', 'system', 'position']);
            $table->index('expires_at');
        });

        Schema::create('anomaly_waves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('anomaly_id')->constrained('anomalies')->cascadeOnDelete();
            $table->unsignedTinyInteger('wave');
            $table->unsignedInteger('arrives_at');
            // The NPC convoy of a delivery wave.
            $table->unsignedInteger('convoy_large_cargo')->default(0);
            $table->unsignedBigInteger('convoy_capacity')->default(0);
            // processed: the wave has been settled. paid: a qualifying fleet held it and earned its share.
            // forfeited: a fleet held it with a warship (delivery) and lost the share.
            $table->boolean('processed')->default(false);
            $table->boolean('paid')->default(false);
            $table->boolean('forfeited')->default(false);
            $table->boolean('collected')->default(false);
            // What the wave paid, Control Centre bonuses included.
            $table->unsignedBigInteger('metal')->default(0);
            $table->unsignedBigInteger('crystal')->default(0);
            $table->unsignedBigInteger('deuterium')->default(0);
            $table->timestamps();

            $table->unique(['anomaly_id', 'wave']);
            $table->index(['processed', 'arrives_at']);
        });

        Schema::table('fleet_missions', function (Blueprint $table) {
            // The anomaly an Anomaly Encounter (mission 14) flies to, or whose rewards an Anomaly Reward
            // Delivery (mission 20) brings home.
            $table->unsignedBigInteger('anomaly_id')->nullable()->after('union_slot');
            $table->foreign('anomaly_id')->references('id')->on('anomalies')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fleet_missions', function (Blueprint $table) {
            $table->dropForeign(['anomaly_id']);
            $table->dropColumn('anomaly_id');
        });
        Schema::dropIfExists('anomaly_waves');
        Schema::dropIfExists('anomalies');
    }
};
