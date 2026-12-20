<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use OGame\Services\ReportApiKeyService;

return new class () extends Migration {
    /**
     * The random part of an espionage report's API key (live OGame's "sr-<language>-<server>-<hash>" key a player pastes
     * into a combat simulator). Existing reports get a key too.
     */
    public function up(): void
    {
        Schema::table('espionage_reports', function (Blueprint $table) {
            $table->char('api_key', 40)->nullable()->unique()->after('id');
        });

        DB::table('espionage_reports')->whereNull('api_key')->orderBy('id')->chunkById(500, function ($reports): void {
            foreach ($reports as $report) {
                DB::table('espionage_reports')->where('id', $report->id)->update(['api_key' => ReportApiKeyService::generateHash()]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('espionage_reports', function (Blueprint $table) {
            $table->dropUnique(['api_key']);
            $table->dropColumn('api_key');
        });
    }
};
