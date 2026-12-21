<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A Directive whose completion reward a player claimed.
 *
 * @property int $id
 * @property int $user_id
 * @property int $chapter_id
 * @property int $collected_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Guarded(['id'])]
class UserDirectiveChapter extends Model
{
}
