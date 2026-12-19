<?php

namespace Modules\AdminPanel\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Nwidart\Modules\Facades\Module;
use OGame\Models\DarkMatterTransaction;
use OGame\Models\Highscore;
use OGame\Models\User;
use OGame\Services\SettingsService;

/**
 * Admin panel start page: server figures, universe settings, newest players and the top of the highscore.
 */
class DashboardController extends Controller
{
    public function index(SettingsService $settings): View
    {
        $now = (int)Date::now()->timestamp;

        $stats = [
            'players' => User::count(),
            'active_day' => User::where('time', '>=', $now - 86400)->count(),
            'active_week' => User::where('time', '>=', $now - 7 * 86400)->count(),
            'banned' => DB::table('bans')->where('canceled', false)
                ->where(fn ($q) => $q->whereNull('banned_until')->orWhere('banned_until', '>', Date::now()))
                ->distinct('user_id')->count('user_id'),
            'planets' => DB::table('planets')->where('planet_type', 1)->where('destroyed', 0)->count(),
            'moons' => DB::table('planets')->where('planet_type', 3)->where('destroyed', 0)->count(),
            'fleets' => DB::table('fleet_missions')->where('processed', 0)->where('canceled', 0)->count(),
            'building_queue' => DB::table('building_queues')->where('processed', 0)->where('canceled', 0)->count(),
            'research_queue' => DB::table('research_queues')->where('processed', 0)->where('canceled', 0)->count(),
            'unit_queue' => DB::table('unit_queues')->where('processed', 0)->count(),
            'dark_matter' => (int)User::sum('dark_matter'),
            'dark_matter_spent_day' => -(int)DarkMatterTransaction::where('amount', '<', 0)->where('created_at', '>=', Date::now()->subDay())->sum('amount'),
            'modules' => count(Module::allEnabled()),
        ];

        $universe = [
            'name' => $settings->universeName(),
            'economy_speed' => $settings->economySpeed(),
            'research_speed' => $settings->researchSpeed(),
            'fleet_speed_war' => $settings->fleetSpeedWar(),
            'galaxies' => $settings->numberOfGalaxies(),
        ];

        return view('adminpanel::dashboard', [
            'stats' => $stats,
            'universe' => $universe,
            'newest' => User::orderByDesc('id')->limit(8)->get(['id', 'username', 'created_at']),
            'top' => Highscore::with('player:id,username')->where('general_rank', '>', 0)->orderBy('general_rank')->limit(8)->get(),
        ]);
    }
}
