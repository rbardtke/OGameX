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
        // Auctioneer: one auction per hour; sum/highest_user_id/bids are the leading bid.
        Schema::create('auctions', function (Blueprint $table) {
            $table->id();
            $table->char('item_ref', 40);
            $table->unsignedInteger('starts_at')->unique();
            $table->unsignedInteger('ends_at');
            $table->unsignedInteger('finished_at')->nullable();
            $table->integer('highest_user_id', false, true)->nullable();
            $table->foreign('highest_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedBigInteger('sum')->default(0);
            $table->unsignedInteger('bids')->default(0);
            $table->timestamps();
            $table->index(['finished_at', 'ends_at']);
        });

        // A player's total bid in an auction (bids add up).
        Schema::create('auction_bids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auction_id')->constrained('auctions')->cascadeOnDelete();
            $table->integer('user_id', false, true);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedBigInteger('sum')->default(0);
            $table->timestamps();
            $table->unique(['auction_id', 'user_id']);
        });

        // Import / Export: a player's container of the day; item_ref is known once bought.
        Schema::create('import_export_offers', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id', false, true);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->date('day');
            $table->string('rarity', 16);
            $table->unsignedBigInteger('price');
            $table->char('item_ref', 40)->nullable();
            $table->unsignedInteger('bought_at')->nullable();
            $table->unsignedTinyInteger('exchanges')->default(0);
            $table->unsignedInteger('taken_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'day']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('import_export_offers');
        Schema::dropIfExists('auction_bids');
        Schema::dropIfExists('auctions');
    }
};
