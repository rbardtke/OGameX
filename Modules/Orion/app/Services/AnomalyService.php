<?php

namespace Modules\Orion\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyOffer;
use Modules\Orion\Models\AnomalyWave;
use OGame\Contracts\Lifeforms;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Models\User;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Throwable;

/**
 * Class AnomalyService.
 *
 * Lifecycle of anomalies (Orion):
 * - "Investigate" turns a scanner offer into an anomaly in space at the offer's position, with its
 *   waves scheduled from that moment (live: an anomaly appears when an offer is investigated).
 * - It is visible to everyone in the galaxy view until its last wave (live).
 * - After the last wave it dissipates ("Anomaly dissipating", live) and its rewards can be collected
 *   for one more hour (live).
 * - "Remove" ends it at once: open waves pay nothing, holding fleets return and uncollected rewards
 *   are lost (assumed).
 * - The scheduled command deletes anomalies a day after they ended (housekeeping, not a game rule).
 *
 * Mission slots: an anomaly takes one of the player's concurrent mission slots until it is removed or
 * its rewards expire (assumed).
 */
class AnomalyService
{
    /**
     * Anomalies are deleted this long after they expired or were removed. Housekeeping only; the
     * delay keeps them for reward transports still under way.
     */
    public const int DELETE_AFTER_SECONDS = 86400;

    public function __construct(
        private AnomalyScannerService $scannerService,
        private AnomalyWaveService $waveService,
        private AnomalyOfferGenerator $generator,
        private SettingsService $settingsService
    ) {
    }

    /**
     * Anomalies of a user that still take a mission slot (not removed, rewards not expired).
     *
     * @return Collection<int, Anomaly>
     */
    public function getActiveAnomalies(int $userId): Collection
    {
        return Anomaly::where('user_id', $userId)
            ->whereNull('removed_at')
            ->where('expires_at', '>', $this->now())
            ->orderBy('started_at')
            ->get();
    }

    /**
     * The anomalies the Missions tab lists for a user: their own, those they hold after a PvP takeover, and
     * those with waves they won and can still collect. Not removed and rewards not expired.
     *
     * @return Collection<int, Anomaly>
     */
    public function getMissionAnomalies(int $userId): Collection
    {
        return Anomaly::where(function ($query) use ($userId) {
            $query->where('user_id', $userId)
                ->orWhere('holder_user_id', $userId)
                ->orWhereHas('waveRows', fn ($query) => $query->where('earned_by_user_id', $userId));
        })
            ->whereNull('removed_at')
            ->where('expires_at', '>', $this->now())
            ->orderBy('started_at')
            ->get();
    }

    /**
     * The anomaly in space at a position, if any.
     */
    public function findInSpaceAt(Coordinate $coordinate): Anomaly|null
    {
        return Anomaly::where('galaxy', $coordinate->galaxy)
            ->where('system', $coordinate->system)
            ->where('position', $coordinate->position)
            ->whereNull('removed_at')
            ->where('last_wave_at', '>=', $this->now())
            ->first();
    }

    /**
     * The anomaly in space at a position that a user holds (their own, or one they took over on PvP), if any.
     */
    public function findHeldInSpaceAt(int $userId, Coordinate $coordinate): Anomaly|null
    {
        return Anomaly::where(function ($query) use ($userId) {
            $query->where('holder_user_id', $userId)
                ->orWhere(fn ($query) => $query->whereNull('holder_user_id')->where('user_id', $userId));
        })
            ->where('galaxy', $coordinate->galaxy)
            ->where('system', $coordinate->system)
            ->where('position', $coordinate->position)
            ->whereNull('removed_at')
            ->where('last_wave_at', '>=', $this->now())
            ->first();
    }

    /**
     * Anomalies in space in a system, for the galaxy view.
     *
     * @return Collection<int, Anomaly>
     */
    public function getInSpaceInSystem(int $galaxy, int $system): Collection
    {
        return Anomaly::where('galaxy', $galaxy)
            ->where('system', $system)
            ->whereNull('removed_at')
            ->where('last_wave_at', '>=', $this->now())
            ->orderBy('position')
            ->get();
    }

    /**
     * "Investigate" an offer: the anomaly appears at the offer's position and its waves are scheduled. The body
     * it is investigated from (without one, the body the offer was scanned from) receives the rewards when no
     * fleet was sent; otherwise they go to the fleet's body (AnomalyRewardService::getReceivingPlanet()).
     *
     * The user row is locked while the free mission slots are counted, so concurrent requests cannot
     * exceed the slots or investigate the same offer twice.
     *
     * @throws Throwable When Orion is off, the offer is unknown, no slot is free or the position is taken.
     */
    public function investigate(PlayerService $player, int $offerId, PlanetService|null $from = null): Anomaly
    {
        if (!$this->settingsService->orionEnabled()) {
            throw new Exception('Orion is not enabled in this universe.');
        }

        $userId = $player->getId();

        $fromId = $from !== null && $from->getPlayer()?->getId() === $userId ? $from->getPlanetId() : null;

        // A Lifeform Rescue offer scanned while lifeforms were on cannot be started without them; it is removed
        // (outside the transaction below, so the removal is kept).
        $stale = AnomalyOffer::where('id', $offerId)->where('user_id', $userId)->first();
        if ($stale !== null && (OrionConstants::OFFER_TYPES[$stale->type]['lifeform'] ?? false) && !resolve(Lifeforms::class)->enabled()) {
            $stale->delete();
            throw new Exception(__('t_orion.offer_needs_lifeforms'));
        }
        /** @var Anomaly $anomaly */
        $anomaly = DB::transaction(function () use ($userId, $offerId, $fromId) {
            $user = User::where('id', $userId)->lockForUpdate()->first();
            if ($user === null) {
                throw new Exception('User not found.');
            }

            $offer = AnomalyOffer::where('id', $offerId)->where('user_id', $userId)->first();
            if ($offer === null) {
                throw new Exception(__('t_orion.offer_not_found'));
            }

            if ($this->getActiveAnomalies($userId)->count() >= $this->scannerService->getMissionSlotsMax($user)) {
                throw new Exception(__('t_orion.no_free_mission_slot'));
            }

            if (!$this->scannerService->isPositionFree($offer->getCoordinate())) {
                $offer->delete();
                throw new Exception(__('t_orion.offer_position_taken'));
            }

            $now = $this->now();
            $offsets = $offer->wave_offsets;
            if ($offsets === []) {
                throw new Exception(__('t_orion.offer_not_found'));
            }
            ksort($offsets);
            $lastWaveAt = $now + (int)max($offsets);

            $anomaly = Anomaly::create([
                'user_id' => $userId,
                'planet_id' => $fromId ?? $offer->planet_id,
                'galaxy' => $offer->galaxy,
                'system' => $offer->system,
                'position' => $offer->position,
                'level' => $offer->level,
                'type' => $offer->type,
                'pvp' => $offer->pvp,
                'stars' => $offer->stars,
                'waves' => $offer->waves,
                'claim_cost' => $offer->claim_cost,
                'reward_metal' => $offer->reward_metal,
                'reward_crystal' => $offer->reward_crystal,
                'reward_deuterium' => $offer->reward_deuterium,
                'ship_share' => $offer->ship_share,
                'started_at' => $now,
                'last_wave_at' => $lastWaveAt,
                'expires_at' => $lastWaveAt + OrionConstants::REWARD_EXPIRY_SECONDS,
                'removed_at' => null,
                'dissipated' => false,
            ]);

            $possible = $anomaly->getPossibleRewards();
            $fleets = $offer->wave_fleets ?? [];
            // A delivery that pays ships: its resources are shared by the waves that pay no ships.
            $resourceWaves = [];
            foreach (range(1, max(1, count($offsets))) as $each) {
                if (!($fleets[$each]['ships'] ?? false)) {
                    $resourceWaves[] = $each;
                }
            }
            $wave = 0;
            foreach ($offsets as $offset) {
                $wave++;
                // Combat waves are the NPC fleets fixed at scan time; delivery waves are convoys (of the reward
                // ships, for a delivery's ship wave).
                $npcFleet = $fleets[$wave] ?? null;
                $largeCargos = 0;
                $capacity = 0;
                if (!$anomaly->isCombat()) {
                    if ($npcFleet['ships'] ?? false) {
                        $capacity = $this->getConvoyCapacity($npcFleet['units']);
                    } else {
                        $index = array_search($wave, $resourceWaves, true);
                        $share = $fleets === []
                            ? $this->waveService->getWaveShare($possible, $anomaly->waves, $wave)
                            : $this->waveService->getWaveShare($possible, count($resourceWaves), (int)$index + 1);
                        $largeCargos = $this->generator->getConvoyLargeCargos((int)$share->sum());
                        $capacity = $largeCargos * AnomalyOfferGenerator::CONVOY_SHIP_CAPACITY;
                    }
                }
                AnomalyWave::create([
                    'anomaly_id' => $anomaly->id,
                    'wave' => $wave,
                    'arrives_at' => $now + (int)$offset,
                    'convoy_large_cargo' => $largeCargos,
                    'convoy_capacity' => $capacity,
                    'npc_fleet' => $npcFleet,
                ]);
            }

            $offer->delete();

            return $anomaly;
        });

        return $anomaly;
    }

    /**
     * Cargo capacity of a convoy of reward ships at their base capacity: the holding fleet must bring as much (live
     * rule for convoys).
     *
     * @param array<string, int> $units
     */
    private function getConvoyCapacity(array $units): int
    {
        $capacity = 0;
        foreach ($units as $machineName => $amount) {
            $capacity += $amount * (int)ObjectService::getUnitObjectByMachineName($machineName)->properties->capacity->rawValue;
        }

        return $capacity;
    }

    /**
     * "Remove" an anomaly of the player: the waves due so far are settled, the open ones pay nothing,
     * fleets holding it or on their way return and uncollected rewards are lost.
     *
     * Lock order: anomaly, then the fleet mission rows.
     *
     * @throws Throwable
     */
    public function remove(PlayerService $player, int $anomalyId): void
    {
        // After a PvP takeover the owner can no longer remove it (assumed).
        $anomaly = Anomaly::where('id', $anomalyId)->where('user_id', $player->getId())->whereNull('holder_user_id')->first();
        if ($anomaly === null) {
            throw new Exception(__('t_orion.anomaly_not_found'));
        }

        // Settle what happened before the removal.
        $this->waveService->processDueWaves($anomaly->id);

        DB::transaction(function () use ($anomalyId) {
            $anomaly = Anomaly::where('id', $anomalyId)->lockForUpdate()->first();
            if ($anomaly === null || $anomaly->removed_at !== null) {
                return;
            }

            $now = $this->now();
            $anomaly->removed_at = $now;
            $anomaly->save();

            $this->waveService->cancelOpenWaves($anomaly);
            $this->endHolding($anomaly, $now);
            $this->waveService->dissipate($anomaly, false);
        });
    }

    /**
     * Delete anomalies that ended (expired or removed) more than a day ago, and settle anomalies whose
     * waves are due.
     *
     * @return int Anomalies deleted.
     */
    public function deleteEnded(): int
    {
        $before = $this->now() - self::DELETE_AFTER_SECONDS;

        return Anomaly::where(function ($query) use ($before) {
            $query->where('expires_at', '<', $before)
                ->orWhere('removed_at', '<', $before);
        })->delete();
    }

    /**
     * Shorten the holding time of the anomaly's fleets so they return now (or turn back on arrival).
     * The return trip takes as long as the way there, so time_holding shrinks by the same amount as
     * time_arrival. The caller holds the anomaly row lock.
     */
    private function endHolding(Anomaly $anomaly, int $now): void
    {
        $missions = FleetMission::where('anomaly_id', $anomaly->id)
            ->where('mission_type', OrionConstants::MISSION_ANOMALY_ENCOUNTER)
            ->whereNull('parent_id')
            ->where('processed', 0)
            ->where('canceled', 0)
            ->where('time_arrival', '>', $now)
            ->lockForUpdate()
            ->get();

        foreach ($missions as $mission) {
            $physicalArrival = $mission->time_arrival - (int)($mission->time_holding ?? 0);
            $newArrival = max($physicalArrival, $now);
            $mission->time_holding = $newArrival - $physicalArrival;
            $mission->time_arrival = $newArrival;
            $mission->save();
        }
    }

    private function now(): int
    {
        return (int)Date::now()->timestamp;
    }
}
