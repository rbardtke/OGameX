<?php

namespace Modules\Lifeform\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An item a player took from the Artefact Shop: the tier's standard item (bought) or its Commanding Staff bonus item.
 *
 * @property int $id
 * @property int $user_id
 * @property int $event_id
 * @property int $tier
 * @property string $slot
 * @property int $item_index
 * @property string $item_ref
 * @property int $claimed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Guarded(['id'])]
class ArtefactShopClaim extends Model
{
}
