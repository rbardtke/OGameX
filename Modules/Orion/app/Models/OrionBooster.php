<?php

namespace Modules\Orion\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use OGame\Models\User;

/**
 * An active (or expired) Orion booster item of a player.
 *
 * @property int $id
 * @property int $user_id
 * @property string $item
 * @property string $kind
 * @property int $activated_at
 * @property int $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
#[Guarded(['id'])]
class OrionBooster extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
