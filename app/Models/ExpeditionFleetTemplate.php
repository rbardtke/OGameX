<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An expedition fleet template (Admiral): ships, fleet speed and expedition time.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property array<int|string, int> $ships
 * @property int $speed
 * @property int $expedition_time
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @mixin \Eloquent
 */
#[Fillable([
    'user_id',
    'name',
    'ships',
    'speed',
    'expedition_time',
])]
class ExpeditionFleetTemplate extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ships' => 'array',
            'speed' => 'integer',
            'expedition_time' => 'integer',
        ];
    }

    /**
     * The template as the galaxy page's script reads it (expeditionFleetTemplates).
     *
     * @return array{id: int, name: string, ships: array<int|string, int>, fleetSpeed: int, expeditionTime: int}
     */
    public function toScript(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'ships' => $this->ships,
            'fleetSpeed' => $this->speed,
            'expeditionTime' => $this->expedition_time,
        ];
    }
}
