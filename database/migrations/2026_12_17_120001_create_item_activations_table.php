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
        // Activated items with a lasting effect: on a planet or moon (planet_id) or the whole account (planet_id null).
        // expires_at null: permanent.
        Schema::create('item_activations', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id', false, true);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->integer('planet_id', false, true)->nullable();
            $table->foreign('planet_id')->references('id')->on('planets')->cascadeOnDelete();
            $table->char('item_ref', 40);
            $table->string('kind', 48);
            $table->unsignedInteger('activated_at');
            $table->unsignedInteger('expires_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'kind']);
        });

        // Extra fields from Planet Fields and Moon Fields items.
        Schema::table('planets', function (Blueprint $table) {
            $table->unsignedSmallInteger('item_fields')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('planets', function (Blueprint $table) {
            $table->dropColumn('item_fields');
        });
        Schema::dropIfExists('item_activations');
    }
};
