<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\DB;
use OGame\GameConstants\AuctionConstants;
use OGame\Models\Resources;
use RuntimeException;

/**
 * Paying the Auctioneer and Import / Export with resources from any of a player's planets and moons.
 */
class TraderPaymentService
{
    /**
     * Turn submitted amounts (planet or moon id => metal/crystal/deuterium) into whole, non-negative amounts per body
     * the player owns. Bodies with nothing to pay are left out.
     *
     * @param array<mixed> $sources
     * @return array<int, Resources>
     */
    public function sanitize(PlayerService $player, array $sources): array
    {
        $result = [];
        foreach ($sources as $id => $amounts) {
            if (!is_array($amounts) || !is_numeric($id)) {
                continue;
            }
            try {
                $player->planets->getById((int)$id);
            } catch (Exception) {
                throw new RuntimeException(__('t_merchant.trader.error_unknown_planet'));
            }
            $metal = max(0, (int)($amounts['metal'] ?? 0));
            $crystal = max(0, (int)($amounts['crystal'] ?? 0));
            $deuterium = max(0, (int)($amounts['deuterium'] ?? 0));
            if ($metal + $crystal + $deuterium > 0) {
                $result[(int)$id] = new Resources($metal, $crystal, $deuterium, 0);
            }
        }

        return $result;
    }

    /**
     * Honour points offered with the payment (the "honor" entry of the submitted amounts).
     *
     * @param array<mixed> $sources
     */
    public function honour(array $sources): int
    {
        return max(0, (int)($sources['honor'] ?? 0));
    }

    /**
     * Take honour points from the player; throws when they have fewer. Call inside the payment's transaction.
     */
    public function deductHonour(int $userId, int $honour): void
    {
        if ($honour <= 0) {
            return;
        }
        $affected = DB::table('users')->where('id', $userId)->where('honour_points', '>=', $honour)->decrement('honour_points', $honour);
        if ($affected === 0) {
            throw new RuntimeException(__('t_merchant.trader.error_not_enough_honour'));
        }
    }

    /**
     * The value of resources in a bid or payment (crystal 1.5, deuterium 3), rounded down.
     *
     * @param array<int, Resources> $perBody
     */
    public function value(array $perBody): int
    {
        $value = 0.0;
        foreach ($perBody as $resources) {
            $value += $resources->metal->get() * AuctionConstants::RESOURCE_VALUES['metal']
                + $resources->crystal->get() * AuctionConstants::RESOURCE_VALUES['crystal']
                + $resources->deuterium->get() * AuctionConstants::RESOURCE_VALUES['deuterium'];
        }

        return (int)floor($value + 1e-9);
    }

    /**
     * Take only as much as a price needs: metal, then crystal, then deuterium, body by body.
     *
     * @param array<int, Resources> $perBody
     * @return array<int, Resources>
     */
    public function capToValue(array $perBody, int $cap): array
    {
        $left = (float)$cap;
        $result = [];
        foreach ($perBody as $id => $resources) {
            $take = [];
            foreach (['metal', 'crystal', 'deuterium'] as $kind) {
                $unitValue = AuctionConstants::RESOURCE_VALUES[$kind];
                $units = min($resources->$kind->get(), $left > 0 ? ceil($left / $unitValue - 1e-9) : 0);
                $take[$kind] = $units;
                $left -= $units * $unitValue;
            }
            if ($take['metal'] + $take['crystal'] + $take['deuterium'] > 0) {
                $result[$id] = new Resources($take['metal'], $take['crystal'], $take['deuterium'], 0);
            }
        }

        return $result;
    }

    /**
     * Deduct the resources from each body. Call inside a transaction: throws when a body lacks them, so everything
     * deducted before is rolled back.
     *
     * @param array<int, Resources> $perBody
     */
    public function deduct(PlayerService $player, array $perBody): void
    {
        foreach ($perBody as $id => $resources) {
            $body = $player->planets->getById($id);
            if (!$body->deductResourcesAtomic($resources)) {
                $body->reloadPlanet();
                throw new RuntimeException(__('t_merchant.trader.error_not_enough_resources'));
            }
        }
    }
}
