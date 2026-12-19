<?php

namespace Modules\Lifeform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use OGame\Enums\LifeformQueueKind;

/**
 * One item of a planet's lifeform building or lifeform research queue.
 *
 * @property int $id
 * @property int $planet_id
 * @property LifeformQueueKind $kind
 * @property int $object_id
 * @property int $object_level_target
 * @property int $time_duration
 * @property int $time_start
 * @property int $time_end
 * @property float $metal
 * @property float $crystal
 * @property float $deuterium
 * @property int $building
 * @property int $processed
 * @property int $canceled
 * @property int $dm_halved
 * @property int $dm_completed
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LifeformQueue extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => LifeformQueueKind::class,
            'object_id' => 'integer',
            'object_level_target' => 'integer',
            'time_duration' => 'integer',
            'time_start' => 'integer',
            'time_end' => 'integer',
            'metal' => 'float',
            'crystal' => 'float',
            'deuterium' => 'float',
            'building' => 'integer',
            'processed' => 'integer',
            'canceled' => 'integer',
        ];
    }
}
