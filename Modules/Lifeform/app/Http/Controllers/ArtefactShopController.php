<?php

namespace Modules\Lifeform\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Lifeform\Services\ArtefactShopService;
use OGame\Exceptions\PlayerMessage;
use OGame\Http\Controllers\OGameController;
use OGame\Services\PlayerService;
use RuntimeException;

/**
 * The Artefact Shop page.
 */
class ArtefactShopController extends OGameController
{
    public function index(PlayerService $player, ArtefactShopService $shop): View
    {
        $this->setBodyId('artifactshop');

        return view('lifeform::artefactshop.index')->with(['state' => $shop->state($player), 'bonusPerDay' => $shop->config()['bonus_per_day']]);
    }

    /**
     * Buy a tier's standard item (slot "standard") or take its bonus item (slot "bonus").
     */
    public function claim(Request $request, PlayerService $player, ArtefactShopService $shop): JsonResponse
    {
        $tier = (int)$request->input('tier');
        try {
            if ($request->input('slot') === 'bonus') {
                $shop->claimBonus($player, $tier);
            } else {
                $shop->buy($player, $tier, (int)$request->input('index'));
            }
        } catch (RuntimeException $e) {
            return response()->json(['error' => true, 'message' => PlayerMessage::from($e)]);
        }

        return response()->json(['error' => false, 'message' => __('t_items.artefact_shop.claimed')]);
    }
}
