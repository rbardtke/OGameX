<?php

namespace Modules\Orion\Services;

use Modules\Orion\GameConstants\OrionBoosterConstants;
use Modules\Orion\Models\OrionBooster;

/**
 * When a player's Lithium Production items ran: a planet can be settled long after an item started or ended.
 */
class LithiumProductionSpans
{
    /**
     * A time span split where a Lithium Production item starts or ends, each part with the factor on the Lithium
     * produced in it (1 without an item).
     *
     * @return list<array{hours: float, factor: float}>
     */
    public function split(int $userId, int $from, int $to): array
    {
        $boosters = OrionBooster::where('user_id', $userId)
            ->where('kind', OrionBoosterConstants::KIND_LITHIUM_PRODUCTION)
            ->where('activated_at', '<', $to)
            ->where('expires_at', '>', $from)
            ->orderBy('expires_at')
            ->get();

        $times = [$from, $to];
        foreach ($boosters as $booster) {
            $times[] = max($from, $booster->activated_at);
            $times[] = min($to, $booster->expires_at);
        }
        $times = array_values(array_unique($times));
        sort($times);

        $items = OrionBoosterConstants::items();
        $spans = [];
        for ($i = 1; $i < count($times); $i++) {
            $start = $times[$i - 1];
            // Of several, the one that ends last counts, as in OrionBoosterService::activeBooster().
            $active = $boosters->last(fn (OrionBooster $booster): bool => $booster->activated_at <= $start && $booster->expires_at > $start);
            $spans[] = [
                'hours' => ($times[$i] - $start) / 3600,
                'factor' => (float)($active === null ? 1.0 : ($items[$active->item]['factor'] ?? 1.0)),
            ];
        }

        return $spans;
    }
}
