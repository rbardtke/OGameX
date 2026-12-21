<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A player's Universe Rewards progress in one event: Tritium, task progress and the ranks claimed.
 *
 * @property int $id
 * @property int $user_id
 * @property int $event_id
 * @property int $tritium
 * @property array<string, array{progress: int, done: bool}>|null $tasks
 * @property array<int|string, array{reward: int, staff: bool}>|null $claimed
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Guarded(['id'])]
#[Table(name: 'universe_reward_progress')]
class UniverseRewardProgress extends Model
{
    protected function casts(): array
    {
        return [
            'tasks' => 'array',
            'claimed' => 'array',
        ];
    }
}
