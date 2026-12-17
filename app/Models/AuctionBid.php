<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A player's total bid in one auction.
 *
 * @property int $id
 * @property int $auction_id
 * @property int $user_id
 * @property int $sum
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Guarded(['id'])]
class AuctionBid extends Model
{
}
