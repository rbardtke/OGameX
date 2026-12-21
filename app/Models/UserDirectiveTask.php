<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A player's progress in one Directives task: which of its missions are done, and when its rewards were collected.
 *
 * @property int $id
 * @property int $user_id
 * @property int $task_id
 * @property list<int>|null $done_actions Indexes of the task's missions that are done.
 * @property int|null $collected_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Guarded(['id'])]
class UserDirectiveTask extends Model
{
    protected $casts = [
        'done_actions' => 'array',
    ];
}
