<?php

namespace Modules\Lifeform\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When the next free reset of a lifeform research tier of a planet is possible.
 *
 * @property int $id
 * @property int $planet_id
 * @property int $species
 * @property int $tier
 * @property int $free_reset_at
 * @property int|null $previous_free_reset_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Guarded(['id'])]
class PlanetLifeformTierCooldown extends Model
{
}
