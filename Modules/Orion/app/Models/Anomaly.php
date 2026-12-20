<?php

namespace Modules\Orion\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Orion\GameConstants\OrionConstants;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;

/**
 * An anomaly in space (Orion), spawned when a player investigates a scanner offer.
 *
 * Lifecycle: it runs from "Investigate" (started_at) to its last wave (last_wave_at); its rewards can
 * be collected until expires_at (last wave + 1 h, live). "Remove" ends it early (removed_at).
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $holder_user_id The player holding the remaining waves after a PvP takeover (null: the owner).
 * @property int|null $planet_id
 * @property int $galaxy
 * @property int $system
 * @property int $position
 * @property int $level
 * @property string $type
 * @property bool $pvp
 * @property int $stars
 * @property int $waves
 * @property int $claim_cost
 * @property int $reward_metal
 * @property int $reward_crystal
 * @property int $reward_deuterium
 * @property float $ship_share Share of the reward value paid as ships: 0 resources only, 1 ships only.
 * @property int $started_at
 * @property int $last_wave_at
 * @property int $expires_at
 * @property int|null $removed_at
 * @property bool $dissipated
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, AnomalyWave> $waveRows
 */
#[Guarded(['id'])]
class Anomaly extends Model
{
    protected $casts = [
        'pvp' => 'boolean',
        'ship_share' => 'float',
        'dissipated' => 'boolean',
    ];

    /**
     * The waves of this anomaly, in order.
     *
     * @return HasMany<AnomalyWave, $this>
     */
    public function waveRows(): HasMany
    {
        return $this->hasMany(AnomalyWave::class)->orderBy('wave');
    }

    /**
     * The in-game English name of the anomaly's mission type (e.g. "Delivery: Metal").
     */
    public function getTypeName(): string
    {
        return OrionConstants::OFFER_TYPES[$this->type]['name'] ?? $this->type;
    }

    /**
     * Whether the waves are NPC fleets that fight the holding fleets (combat types), not convoys.
     */
    public function isCombat(): bool
    {
        return OrionConstants::OFFER_TYPES[$this->type]['combat'] ?? false;
    }

    /**
     * The player whose fleets hold the anomaly and who earns its remaining waves: the scanner's owner, or on
     * PvP the player who wiped out the holding fleets.
     */
    public function getHolderId(): int
    {
        return $this->holder_user_id ?? $this->user_id;
    }

    public function getCoordinate(): Coordinate
    {
        return new Coordinate($this->galaxy, $this->system, $this->position);
    }

    /**
     * The possible rewards of the whole mission.
     */
    public function getPossibleRewards(): Resources
    {
        return new Resources($this->reward_metal, $this->reward_crystal, $this->reward_deuterium, 0);
    }

    /**
     * Lithium to collect one wave: the claim cost ÷ waves (live).
     */
    public function getClaimCostPerWave(): int
    {
        return $this->waves > 0 ? intdiv($this->claim_cost, $this->waves) : 0;
    }

    /**
     * Whether the anomaly is still in space: not removed and its last wave has not passed. Fleets can
     * be sent to it and the galaxy shows it.
     */
    public function isInSpace(int $now): bool
    {
        return $this->removed_at === null && $now <= $this->last_wave_at;
    }

    /**
     * Whether the mission still takes a slot and its rewards can still be collected: not removed and
     * not expired (one hour after the last wave).
     */
    public function isActive(int $now): bool
    {
        return $this->removed_at === null && $now < $this->expires_at;
    }
}
