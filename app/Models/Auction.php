<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One Auctioneer auction.
 *
 * @property int $id
 * @property string $item_ref
 * @property int $starts_at
 * @property int $ends_at
 * @property int|null $finished_at
 * @property int|null $highest_user_id
 * @property int $sum
 * @property int $bids
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $highestUser
 */
#[Guarded(['id'])]
class Auction extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function highestUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'highest_user_id');
    }
}
