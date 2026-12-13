<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The expedition Dark Matter range is no longer read from settings: the packages are
     * constants in DarkMatterService and a Pathfinder no longer changes Dark Matter finds.
     *
     * @var array<string, string>
     */
    private array $settings = [
        'expedition_dark_matter_min_pathfinder' => '300',
        'expedition_dark_matter_max_pathfinder' => '400',
        'expedition_dark_matter_min_no_pathfinder' => '150',
        'expedition_dark_matter_max_no_pathfinder' => '200',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('settings')->whereIn('key', array_keys($this->settings))->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ($this->settings as $key => $value) {
            DB::table('settings')->insertOrIgnore(['key' => $key, 'value' => $value]);
        }
    }
};
