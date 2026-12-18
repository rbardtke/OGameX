<?php

namespace OGame\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use OGame\Services\UniverseRewardsService;

class PremiumController extends OGameController
{
    /**
     * Shows the premium/officers index page
     *
     * @return View
     */
    public function index(): View
    {
        resolve(UniverseRewardsService::class)->track(auth()->id() === null ? null : (int)auth()->id(), 'visit_officers');
        $this->setBodyId('premium');

        // Get current user's dark matter balance
        $darkMatter = Auth::user()->dark_matter ?? 0;

        return view('ingame.premium.index', [
            'darkMatter' => $darkMatter,
        ]);
    }
}
