<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * How many of one item a player holds in their inventory; time-limited items have a row per expiry.
 *
 * @property int $id
 * @property int $user_id
 * @property string $item_ref
 * @property int $amount
 * @property int|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
#[Guarded(['id'])]
class UserItem extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
