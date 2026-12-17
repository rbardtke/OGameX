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
        // A player's item inventory: how many of each item (ItemConstants::ITEMS reference) they hold.
        Schema::create('user_items', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id', false, true);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->char('item_ref', 40);
            $table->unsignedInteger('amount')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'item_ref']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_items');
    }
};
