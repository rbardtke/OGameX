<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use OGame\Exceptions\PlayerMessage;
use OGame\GameConstants\AuctionConstants;
use OGame\Models\ImportExportOffer;
use OGame\Services\AuctionService;
use OGame\Services\ImportExportService;
use OGame\Services\ItemService;
use OGame\Services\PlayerService;
use RuntimeException;

/**
 * The Auctioneer and Import / Export pages of the merchant.
 */
class TraderController extends OGameController
{
    public function auctioneer(Request $request, PlayerService $player, AuctionService $auctionService): View
    {
        $this->setBodyId('traderOverview');
        $auctionService->sync();

        return $this->merchantView($request, 'ingame.merchant.auctioneer', 'ingame.merchant.partials.auctioneer', [
            'state' => $auctionService->state($player->getId()),
            'history' => $auctionService->history($player->getId()),
            'bodies' => $this->bodies($player),
            'values' => AuctionConstants::RESOURCE_VALUES + ['honor' => AuctionConstants::HONOUR_VALUE],
            'honour' => $this->honour($player),
            'playerId' => $player->getId(),
        ]);
    }

    public function auctioneerState(PlayerService $player, AuctionService $auctionService): JsonResponse
    {
        $auctionService->sync();

        return response()->json(['state' => $auctionService->state($player->getId())]);
    }

    public function auctioneerBid(Request $request, PlayerService $player, AuctionService $auctionService): JsonResponse
    {
        $auctionService->sync();
        try {
            $auctionService->bid($player, (array)$request->input('bid', []));
        } catch (RuntimeException $e) {
            return response()->json(['error' => true, 'message' => PlayerMessage::from($e), 'state' => $auctionService->state($player->getId()), 'bodies' => $this->bodies($player), 'honour' => $this->honour($player)]);
        }

        return response()->json(['error' => false, 'message' => __('t_merchant.auction.bid_accepted'), 'state' => $auctionService->state($player->getId()), 'bodies' => $this->bodies($player), 'honour' => $this->honour($player)]);
    }

    public function importExport(Request $request, PlayerService $player, ImportExportService $importExportService, ItemService $itemService): View
    {
        $this->setBodyId('traderOverview');
        $offer = $importExportService->offer($player->getId());

        return $this->merchantView($request, 'ingame.merchant.import-export', 'ingame.merchant.partials.import-export', [
            'offer' => $this->offerView($offer, $importExportService, $itemService, $player->getId()),
            'bodies' => $this->bodies($player),
            'values' => AuctionConstants::RESOURCE_VALUES + ['honor' => AuctionConstants::HONOUR_VALUE],
            'honour' => $this->honour($player),
        ]);
    }

    public function importExportAction(Request $request, PlayerService $player, ImportExportService $importExportService, ItemService $itemService): JsonResponse
    {
        $message = '';
        try {
            switch ((string)$request->input('action')) {
                case 'trade':
                    $offer = $importExportService->buy($player, (array)$request->input('bid', []));
                    $message = __('t_merchant.import.bought');
                    break;
                case 'bargain':
                    $offer = $importExportService->exchange($player);
                    break;
                case 'takeItem':
                    $offer = $importExportService->take($player);
                    $message = __('t_merchant.import.taken');
                    break;
                default:
                    throw new RuntimeException(__('t_merchant.error_retry'));
            }
        } catch (RuntimeException $e) {
            return response()->json(['error' => true, 'message' => PlayerMessage::from($e)]);
        }

        return response()->json([
            'error' => false,
            'message' => $message,
            'offer' => $this->offerView($offer, $importExportService, $itemService, $player->getId()),
            'bodies' => $this->bodies($player),
            'honour' => $this->honour($player),
            'darkMatter' => (int)($player->getUser()->fresh()->dark_matter ?? 0),
        ]);
    }

    /**
     * A merchant page, or only its content below the merchant header when the merchant page switches to it in place
     * (requested with ?ajax=1 or as an AJAX request).
     *
     * @param view-string $page
     * @param view-string $content
     * @param array<string, mixed> $data
     */
    private function merchantView(Request $request, string $page, string $content, array $data): View
    {
        $fragment = $request->ajax() || $request->boolean('ajax');

        return view($fragment ? $content : $page, $data);
    }

    /**
     * @return array<string, mixed>
     */
    private function offerView(ImportExportOffer $offer, ImportExportService $importExportService, ItemService $itemService, int $userId): array
    {
        $item = null;
        if ($offer->item_ref !== null && $itemService->exists($offer->item_ref)) {
            $amount = $itemService->count($userId, $offer->item_ref);
            $item = $itemService->get($offer->item_ref) + ['amount' => $amount, 'tooltip' => $itemService->tooltip($offer->item_ref, $amount), 'pictures' => $itemService->pictures($offer->item_ref)];
        }

        return [
            'rarity' => $offer->rarity,
            'price' => $offer->price,
            'bought' => $offer->bought_at !== null,
            'taken' => $offer->taken_at !== null,
            'exchangesLeft' => max(0, AuctionConstants::CONTAINER_EXCHANGES - $offer->exchanges),
            'exchangeCost' => $importExportService->exchangeCost($offer),
            'item' => $item,
        ];
    }

    private function honour(PlayerService $player): int
    {
        return max(0, (int)(DB::table('users')->where('id', $player->getId())->value('honour_points') ?? 0));
    }

    /**
     * The player's planets and moons with their resources, for choosing what to pay with.
     *
     * @return array<int, array{id: int, name: string, coordinates: string, moon: bool, metal: int, crystal: int, deuterium: int}>
     */
    private function bodies(PlayerService $player): array
    {
        $bodies = [];
        foreach ([...$player->planets->allPlanets(), ...$player->planets->allMoons()] as $body) {
            $body->reloadPlanet();
            $bodies[] = [
                'id' => $body->getPlanetId(),
                'name' => $body->getPlanetName(),
                'coordinates' => $body->getPlanetCoordinates()->asString(),
                'moon' => $body->isMoon(),
                'metal' => (int)$body->metal()->get(),
                'crystal' => (int)$body->crystal()->get(),
                'deuterium' => (int)$body->deuterium()->get(),
            ];
        }

        return $bodies;
    }
}
