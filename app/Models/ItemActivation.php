<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An activated item with a lasting effect (booster, slots), on a planet or moon or the whole account.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $planet_id
 * @property string $item_ref
 * @property string $kind
 * @property int $activated_at
 * @property int|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Guarded(['id'])]
class ItemActivation extends Model
{
}
