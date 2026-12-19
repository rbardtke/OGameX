<?php

namespace OGame\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use OGame\Enums\Officer;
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

        return view('ingame.premium.index', [
            'darkMatter' => $darkMatter,
            'officersUntil' => $officersUntil,
        ]);
    }
}
