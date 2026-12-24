<?php

namespace Modules\Orion\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Orion\GameConstants\OrionBoosterConstants;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\OrionBooster;
use OGame\Models\User;
use RuntimeException;

/**
 * Orion booster items of a player: activating them and the effects of the active ones (see
 * OrionBoosterConstants). Effects are read at the time they apply: a scan (level range), a Lithium
 * settlement (production) and a wave paying (resources and ships).
 */
class OrionBoosterService
{
    /**
     * Activate an item for a number of days. The same item already active is extended; another item
     * of a kind already active is refused.
     *
     * @throws InvalidArgumentException When the item or duration does not exist.
     * @throws RuntimeException When another booster of the same kind is active.
     */
    public function activate(int $userId, string $item, int $days): OrionBooster
    {
        $items = OrionBoosterConstants::items();
        if (!isset($items[$item])) {
            throw new InvalidArgumentException('Unknown Orion booster: ' . $item);
        }
        if (!in_array($days, OrionBoosterConstants::DURATIONS_DAYS, true)) {
            throw new InvalidArgumentException('An Orion booster lasts 7, 30 or 90 days.');
        }

        return DB::transaction(function () use ($userId, $item, $days, $items): OrionBooster {
            // One activation at a time: a parallel one would not see this booster and start a second one beside it.
            User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();

            $now = $this->now();
            $kind = $items[$item]['kind'];
            $active = $this->activeBooster($userId, $kind, true);
            if ($active !== null && $active->item !== $item) {
                throw new RuntimeException('Another booster of this kind is active: ' . $active->item);
            }
            if ($active !== null) {
                $active->expires_at += $days * 86400;
                $active->save();

                return $active;
            }

            return OrionBooster::create([
                'user_id' => $userId,
                'item' => $item,
                'kind' => $kind,
                'activated_at' => $now,
                'expires_at' => $now + $days * 86400,
            ]);
        });
    }

    /**
     * The active booster of a kind, or null.
     *
     * @param bool $lock Lock the row and read it as it is now (to change it, inside a transaction).
     */
    public function activeBooster(int $userId, string $kind, bool $lock = false): OrionBooster|null
    {
        $now = $this->now();

        return OrionBooster::where('user_id', $userId)->where('kind', $kind)
            ->where('activated_at', '<=', $now)->where('expires_at', '>', $now)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->orderByDesc('expires_at')->first();
    }

    /**
     * [low, high] share of the scan level an offer level is rolled in: ±20% without an Anomaly Computer.
     *
     * @return array{0: float, 1: float}
     */
    public function getLevelRange(int $userId): array
    {
        $effect = $this->effect($userId, OrionBoosterConstants::KIND_ANOMALY_COMPUTER);
        if ($effect === null || !isset($effect['level_range'])) {
            return [1 - OrionConstants::OFFER_LEVEL_SPREAD, 1 + OrionConstants::OFFER_LEVEL_SPREAD];
        }

        return $effect['level_range'];
    }

    /**
     * Factor on the Lithium the scanners produce (1 without a Lithium Production item).
     */
    public function getLithiumProductionFactor(int $userId): float
    {
        return $this->factor($userId, OrionBoosterConstants::KIND_LITHIUM_PRODUCTION);
    }

    /**
     * Factor on the metal, crystal and deuterium an Orion reward pays (1 without a booster).
     */
    public function getResourceRewardFactor(int $userId): float
    {
        return $this->factor($userId, OrionBoosterConstants::KIND_RESOURCE);
    }

    /**
     * Factor on the number of ships an Orion reward pays (1 without a booster).
     */
    public function getShipRewardFactor(int $userId): float
    {
        return $this->factor($userId, OrionBoosterConstants::KIND_SHIP);
    }

    /**
     * A Control Centre reward factor with a reward booster applied (see REWARD_BOOSTERS_MULTIPLY).
     */
    public static function combine(float $controlCentreFactor, float $boosterFactor): float
    {
        // @phpstan-ignore ternary.alwaysFalse (a constant to switch should live change the rule)
        return OrionBoosterConstants::REWARD_BOOSTERS_MULTIPLY
            ? $controlCentreFactor * $boosterFactor
            : $controlCentreFactor + ($boosterFactor - 1);
    }

    private function factor(int $userId, string $kind): float
    {
        return (float)($this->effect($userId, $kind)['factor'] ?? 1.0);
    }

    /**
     * @return array{kind: string, level_range?: array{0: float, 1: float}, factor?: float, percent?: int}|null
     */
    private function effect(int $userId, string $kind): array|null
    {
        $booster = $this->activeBooster($userId, $kind);

        return $booster === null ? null : (OrionBoosterConstants::items()[$booster->item] ?? null);
    }

    private function now(): int
    {
        return (int)Date::now()->timestamp;
    }
}
