<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Lifeform experience level of one user for one species.
 *
 * @property int $id
 * @property int $user_id
 * @property int $species
 * @property int $level
 * @property int $xp
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'species', 'level', 'xp'])]
#[Table(name: 'user_lifeform_xp')]
class UserLifeformXp extends Model
{
}
