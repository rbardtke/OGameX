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
        // Artefacts: the Artefact Shop's currency.
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('artefacts')->default(0);
        });

        // What a player took from the Artefact Shop in an event: one standard and one bonus item per tier.
        Schema::create('artefact_shop_claims', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id', false, true);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('event_id');
            $table->unsignedTinyInteger('tier');
            $table->string('slot', 16);
            $table->unsignedTinyInteger('item_index')->default(0);
            $table->char('item_ref', 40);
            $table->unsignedInteger('claimed_at');
            $table->timestamps();
            $table->unique(['user_id', 'event_id', 'tier', 'slot']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('artefact_shop_claims');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('artefacts');
        });
    }
};
