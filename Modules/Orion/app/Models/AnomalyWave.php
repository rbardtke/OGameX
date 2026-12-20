<?php

namespace Modules\Orion\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use OGame\Models\Resources;

/**
 * One wave of an anomaly (Orion) and what it paid.
 *
 * @property int $id
 * @property int $anomaly_id
 * @property int $wave
 * @property int $arrives_at
 * @property int $convoy_large_cargo
 * @property int $convoy_capacity
 * @property bool $processed
 * @property bool $paid
 * @property bool $forfeited
 * @property bool $collected
 * @property int $metal
 * @property int $crystal
 * @property int $deuterium
 * @property array{units: array<string, int>, weapon: int, shield: int, armor: int, ships?: bool, artefacts?: bool}|null $npc_fleet
 * @property array<string, int>|null $reward_ships
 * @property int $reward_lifeform_xp
 * @property int $reward_artefacts
 * @property int|null $battle_report_id
 * @property int|null $earned_by_user_id Who earned the paid wave (null: the anomaly's owner); only they collect it.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Anomaly $anomaly
 */
#[Guarded(['id'])]
class AnomalyWave extends Model
{
    protected $casts = [
        'processed' => 'boolean',
        'paid' => 'boolean',
        'forfeited' => 'boolean',
        'collected' => 'boolean',
        'npc_fleet' => 'array',
        'reward_ships' => 'array',
    ];

    /**
     * @return BelongsTo<Anomaly, $this>
     */
    public function anomaly(): BelongsTo
    {
        return $this->belongsTo(Anomaly::class);
    }

    /**
     * What the wave paid.
     */
    public function getRewards(): Resources
    {
        return new Resources($this->metal, $this->crystal, $this->deuterium, 0);
    }
}
