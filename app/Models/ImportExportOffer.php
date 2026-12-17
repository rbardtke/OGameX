<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A player's Import / Export container of one day.
 *
 * @property int $id
 * @property int $user_id
 * @property string $day
 * @property string $rarity
 * @property int $price
 * @property string|null $item_ref
 * @property int|null $bought_at
 * @property int $exchanges
 * @property int|null $taken_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Guarded(['id'])]
class ImportExportOffer extends Model
{
}
