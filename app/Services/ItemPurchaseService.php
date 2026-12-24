<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\DB;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Models\User;
use RuntimeException;

/**
 * Buying catalogue items with Dark Matter in the shop, optionally activating them at once ("Buy & Activate").
 */
class ItemPurchaseService
{
    public function __construct(
        private ItemService $itemService,
        private DarkMatterService $darkMatterService,
        private ItemActivationService $activationService,
    ) {
    }

    /**
     * Buy one item into the inventory for its Dark Matter price.
     */
    public function buy(int $userId, string $ref): void
    {
        $price = $this->price($ref);
        DB::transaction(function () use ($userId, $ref, $price): void {
            $user = User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
            try {
                $this->darkMatterService->debit($user, $price, DarkMatterTransactionType::ITEM_PURCHASE->value, 'Shop: ' . $this->itemService->get($ref)['title']);
            } catch (Exception) {
                throw new RuntimeException(__('t_items.shop.error_dark_matter'));
            }
            $this->itemService->add($userId, $ref);
            resolve(UniverseRewardsService::class)->track($userId, 'shop_purchase');
        });
    }

    /**
     * Buy one item and activate it on the current planet or moon. Nothing is paid when it cannot be activated.
     *
     * @return string The activation message.
     */
    public function buyAndActivate(PlayerService $player, PlanetService $body, string $ref): string
    {
        $this->price($ref);
        $refusal = $this->activationService->refusal($ref, $body);
        if ($refusal !== null) {
            throw new RuntimeException($refusal);
        }

        return DB::transaction(function () use ($player, $body, $ref): string {
            // The planet is locked before the player, as everywhere else.
            $this->activationService->lockBodies($player, $body, $ref);
            $this->buy($player->getId(), $ref);

            return $this->activationService->activate($player, $body, $ref);
        });
    }

    /**
     * The item's Dark Matter price; throws for items the shop does not sell or that could never be activated.
     */
    public function price(string $ref): int
    {
        if (!$this->itemService->exists($ref)) {
            throw new RuntimeException(__('t_items.activation.error_unknown'));
        }
        $price = $this->itemService->get($ref)['price'];
        if ($price === null) {
            throw new RuntimeException(__('t_items.shop.error_not_sold'));
        }
        $refusal = $this->activationService->universeRefusal($ref);
        if ($refusal !== null) {
            throw new RuntimeException($refusal);
        }

        return $price;
    }
}
