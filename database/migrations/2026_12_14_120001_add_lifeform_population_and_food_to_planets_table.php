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
        Schema::table('planets', function (Blueprint $table) {
            // T1 lifeform population and food stock of the planet's species; null until first settled (a planet
            // with a species then starts at its living space and a full food storage).
            $table->double('lifeform_population')->nullable()->after('lifeform_species');
            $table->double('lifeform_food')->nullable()->after('lifeform_population');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('planets', function (Blueprint $table) {
            $table->dropColumn(['lifeform_population', 'lifeform_food']);
        });
    }
};
