<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Research picked for one slot of one species' slot set on a planet.
 *
 * @property int $id
 * @property int $planet_id
 * @property int $species
 * @property int $slot
 * @property int $object_id
 * @property int|null $previous_object_id
 * @property int|null $reset_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['planet_id', 'species', 'slot', 'object_id', 'previous_object_id', 'reset_at'])]
class PlanetLifeformResearchSlot extends Model
{
}
