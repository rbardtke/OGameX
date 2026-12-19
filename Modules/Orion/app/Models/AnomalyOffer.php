<?php

namespace Modules\Orion\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Orion\GameConstants\OrionConstants;
use OGame\Models\Planet\Coordinate;

/**
 * An offer of an Interstellar Anomaly Scanner scan (Orion). "Investigate" turns it into an anomaly.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $planet_id
 * @property int $galaxy
 * @property int $system
 * @property int $position
 * @property int $level
 * @property int $highest_level
 * @property string $type
 * @property bool $pvp
 * @property int $stars
 * @property int $waves
 * @property array<int, int> $wave_offsets
 * @property array<int, array{units: array<string, int>, weapon: int, shield: int, armor: int, ships?: bool}>|null $wave_fleets
 * @property int $claim_cost
 * @property int $reward_metal
 * @property int $reward_crystal
 * @property int $reward_deuterium
 * @property float $ship_share Share of the reward value paid as ships: 0 resources only, 1 ships only.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Guarded(['id'])]
class AnomalyOffer extends Model
{
    protected $casts = [
        'pvp' => 'boolean',
        'ship_share' => 'float',
        'wave_offsets' => 'array',
        'wave_fleets' => 'array',
    ];

    /**
     * The in-game English name of the offer type (e.g. "Delivery: Metal").
     */
    public function getTypeName(): string
    {
        return OrionConstants::OFFER_TYPES[$this->type]['name'] ?? $this->type;
    }

    public function getCoordinate(): Coordinate
    {
        return new Coordinate($this->galaxy, $this->system, $this->position);
    }

    /**
     * Seconds from "Investigate" until the last wave.
     */
    public function getDuration(): int
    {
        return $this->wave_offsets === [] ? 0 : (int)max($this->wave_offsets);
    }
}
