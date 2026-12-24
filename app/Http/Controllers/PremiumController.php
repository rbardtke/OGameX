<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use OGame\Enums\Officer;
use OGame\Exceptions\PlayerMessage;
use OGame\Services\OfficerHireService;
use OGame\Services\PlayerService;
use OGame\Services\UniverseRewardsService;

class PremiumController extends OGameController
{
    /**
     * Shows the premium/officers index page
     *
     * @return View
     */
    public function index(PlayerService $player): View
    {
        resolve(UniverseRewardsService::class)->track(auth()->id() === null ? null : (int)auth()->id(), 'visit_officers');
        $this->setBodyId('premium');

        // Get current user's dark matter balance
        $darkMatter = Auth::user()->dark_matter ?? 0;

        // Expiry of each hired officer, keyed by officer name.
        $officersUntil = [];
        foreach (Officer::cases() as $officer) {
            if ($player->hasOfficer($officer)) {
                $officersUntil[$officer->value] = $player->getOfficerExpiry($officer);
            }
        }

        // The detail panel of each officer tile (ref = live's openDetail number).
        $hireDetails = [];
        $refs = [2 => 'commander', 3 => 'admiral', 4 => 'engineer', 5 => 'geologist', 6 => 'technocrat', 12 => OfficerHireService::COMMANDING_STAFF];
        foreach ($refs as $ref => $key) {
            $staff = $key === OfficerHireService::COMMANDING_STAFF;
            $until = $staff
                ? (count($officersUntil) === Officer::count() ? collect($officersUntil)->min() : null)
                : ($officersUntil[$key] ?? null);
            $hireDetails[$ref] = [
                'key' => $key,
                'sprite' => $staff ? 'allOfficers' : $key,
                'name' => (string)__($staff ? 't_rewards.commanding_staff' : 't_rewards.officer_' . $key),
                'description' => (string)__('t_ingame.premium.description_' . $key),
                'benefits' => (array)__('t_ingame.premium.benefits_' . $key),
                'days' => $until === null ? null : (int)floor(Date::now()->diffInDays($until)),
            ];
        }

        return view('ingame.premium.index', [
            'darkMatter' => $darkMatter,
            'officersUntil' => $officersUntil,
            'prices' => resolve(OfficerHireService::class)->prices(),
            'openDetail' => (int)request('openDetail', 0),
            'hireDetails' => $hireDetails,
        ]);
    }

    /**
     * Hires an officer or the Commanding Staff for a week or three months.
     */
    public function hire(Request $request, PlayerService $player, OfficerHireService $hireService): RedirectResponse
    {
        $key = (string)$request->input('officer', '');
        $detail = (int)$request->input('detail', 0);
        try {
            $hireService->hire($player, $key, (string)$request->input('duration', ''));
        } catch (Exception $e) {
            return redirect()->route('premium.index', ['openDetail' => $detail])->with('error', PlayerMessage::from($e));
        }

        return redirect()->route('premium.index', ['openDetail' => $detail])->with('status', __('t_ingame.premium.hire_done'));
    }
}
