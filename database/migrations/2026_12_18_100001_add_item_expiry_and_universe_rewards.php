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
        // Time-limited inventory items: a row per expiry; permanent items keep expires_at null.
        Schema::table('user_items', function (Blueprint $table) {
            $table->index('user_id', 'user_items_user_id_index');
            $table->unsignedInteger('expires_at')->nullable()->after('amount');
        });
        Schema::table('user_items', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'item_ref']);
            $table->index(['user_id', 'item_ref', 'expires_at']);
        });

        // Universe Rewards: a player's Tritium, task progress and claimed ranks per event.
        Schema::create('universe_reward_progress', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id', false, true);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('event_id');
            $table->unsignedInteger('tritium')->default(0);
            $table->json('tasks')->nullable();
            $table->json('claimed')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'event_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('universe_reward_progress');
        Schema::table('user_items', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'item_ref', 'expires_at']);
            $table->dropColumn('expires_at');
            $table->unique(['user_id', 'item_ref']);
        });
        Schema::table('user_items', function (Blueprint $table) {
            $table->dropIndex('user_items_user_id_index');
        });
    }
};
