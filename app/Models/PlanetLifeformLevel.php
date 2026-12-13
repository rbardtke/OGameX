<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Level of one lifeform building or research on one planet.
 *
 * @property int $id
 * @property int $planet_id
 * @property int $object_id
 * @property int $level
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['planet_id', 'object_id', 'level'])]
class PlanetLifeformLevel extends Model
{
}
