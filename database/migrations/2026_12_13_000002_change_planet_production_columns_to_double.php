<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     *
     * Live OGame production per hour is fractional (bonuses and the production factor are applied
     * unrounded), so the stored per-hour values need decimals for exact accrual.
     */
    public function up(): void
    {
        Schema::table('planets', function (Blueprint $table) {
            $table->double('metal_production')->default(0)->change();
            $table->double('crystal_production')->default(0)->change();
            $table->double('deuterium_production')->default(0)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('planets', function (Blueprint $table) {
            $table->integer('metal_production')->default(0)->change();
            $table->integer('crystal_production')->default(0)->change();
            $table->integer('deuterium_production')->default(0)->change();
        });
    }
};
