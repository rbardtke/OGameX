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
            // Orion: what the Interstellar Anomaly Scanner of this planet converts into Lithium.
            // Resource: metal, crystal or deuterium.
            $table->string('lithium_conversion_resource', 16)->default('metal')->after('catalytic_convertor');
            // Workload 0-10 (0% to 100% in 10% steps), like the *_percent production columns.
            $table->unsignedTinyInteger('lithium_conversion_percent')->default(10)->after('lithium_conversion_resource');
            // On/off switch. Conversion switches itself off when the Lithium storage is full.
            $table->boolean('lithium_conversion_active')->default(false)->after('lithium_conversion_percent');
            // Fraction of a Lithium converted but not yet credited to the account.
            $table->double('lithium_conversion_remainder')->default(0)->after('lithium_conversion_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('planets', function (Blueprint $table) {
            $table->dropColumn([
                'lithium_conversion_resource',
                'lithium_conversion_percent',
                'lithium_conversion_active',
                'lithium_conversion_remainder',
            ]);
        });
    }
};
