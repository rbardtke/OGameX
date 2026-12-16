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
        Schema::create('orion_boosters', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id', false, true);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            // Item key from OrionBoosterConstants::ITEMS and its kind (one active booster per kind).
            $table->string('item', 64);
            $table->string('kind', 32);
            $table->unsignedInteger('activated_at');
            $table->unsignedInteger('expires_at');
            $table->timestamps();
            $table->index(['user_id', 'kind', 'expires_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orion_boosters');
    }
};
