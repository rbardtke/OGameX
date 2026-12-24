<?php

namespace Modules\Orion\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\GameMessages\AnomalyDissipating;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyWave;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Services\FleetMissionService;
use OGame\Services\MessageService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Throwable;

/**
 * Class AnomalyWaveService.
 *
 * Settles the waves of anomalies (Orion). Waves are time-driven: each one is decided as of its own
 * arrival time, whenever it is processed (lazily on the owner's requests or by the scheduled command).
 *
 * Delivery waves (live): an NPC convoy flies "Transport" to the anomaly every 40 to 45 minutes. The
 * wave pays its share of the rewards if the fleets holding the anomaly at that time are cargo-only and
 * bring at least the convoy's cargo capacity. Any warship makes the convoy flee and the share is
 * forfeited. Each wave pays an equal share of the reward value, metal first, then crystal, then
 * deuterium (live, one mission); how a wave splits its value between resources beyond that order is
 * not known, so a wave fills metal, then crystal, then deuterium (assumed). The Control Centre bonuses
 * (4003, 4004, 4006) apply when the wave pays (live for 4006).
 *
 * Concurrency: every wave is settled inside a transaction that holds the anomaly row lock, and a wave
 * is only settled while its processed flag is still false, so concurrent requests and the scheduler
 * settle each wave exactly once. Lock order: anomaly, then the planets of the players with an attack due,
 * then fleet missions, then user. What is read under the anomaly lock is read with a lock too: a plain
 * read can still see the state from before the wait.
 */
class AnomalyWaveService
{
    /**
     * Tolerance when flooring shares, so float noise does not lose a unit.
     */
    private const float FLOAT_EPSILON = 1e-6;

    /**
     * The attack processAttacksBefore() is processing right now.
     */
    private static int|null $settlingAttackId = null;

    public function __construct(
        private ControlCentreService $controlCentreService,
        private PlayerServiceFactory $playerServiceFactory,
        private SettingsService $settingsService
    ) {
    }

    /**
     * The share of the possible rewards a wave pays before the Control Centre bonuses: an equal share
     * of the reward value per wave (live), filled with metal, then crystal, then deuterium (order live,
     * split within a wave assumed). The shares of all waves add up to the possible rewards exactly.
     */
    public function getWaveShare(Resources $possible, int $waves, int $wave): Resources
    {
        $after = $this->getCumulativeShare($possible, $waves, $wave);
        $before = $this->getCumulativeShare($possible, $waves, $wave - 1);

        return new Resources(
            $after->metal->get() - $before->metal->get(),
            $after->crystal->get() - $before->crystal->get(),
            $after->deuterium->get() - $before->deuterium->get(),
            0
        );
    }

    /**
     * What a wave pays: its share × the Control Centre bonuses of the owner at pay time, rounded to
     * the nearest unit (live: 1,309,749 deuterium × 1.02 paid 1,335,944).
     */
    public function getWavePayout(Resources $share, int $userId): Resources
    {
        // An Orion Resource Booster active at pay time raises it too.
        $booster = resolve(OrionBoosterService::class)->getResourceRewardFactor($userId);

        return new Resources(
            round($share->metal->get() * OrionBoosterService::combine($this->controlCentreService->getMetalRewardFactor($userId), $booster)),
            round($share->crystal->get() * OrionBoosterService::combine($this->controlCentreService->getCrystalRewardFactor($userId), $booster)),
            round($share->deuterium->get() * OrionBoosterService::combine($this->controlCentreService->getDeuteriumRewardFactor($userId), $booster)),
            0
        );
    }

    /**
     * Settle every anomaly of a user, and those a fleet of the user attacks, that has something due (called on the
     * user's requests, before the fleet missions).
     *
     * @throws Throwable
     */
    public function processDueForUser(int $userId): void
    {
        if (!$this->settingsService->orionEnabled()) {
            return;
        }

        $ids = $this->dueAnomalies()->where(function ($query) use ($userId) {
            $query->where('user_id', $userId)->orWhere('holder_user_id', $userId)
                ->orWhereIn('id', $this->dueAttacks()->where('user_id', $userId)->select('anomaly_id'));
        })->pluck('id');

        foreach ($ids as $id) {
            $this->tryProcessDueWaves((int)$id);
        }

        // An attack can already be back home: the request goes on with the planets as they are now.
        if ($ids->isNotEmpty() && app()->bound(PlayerService::class)) {
            $player = resolve(PlayerService::class);
            if ($player->getId() === $userId) {
                $player->load($userId);
            }
        }
    }

    /**
     * A broken anomaly must not lock its players out of the game or stop the ones after it. It is logged at most
     * every ten minutes.
     */
    private function tryProcessDueWaves(int $anomalyId): void
    {
        try {
            $this->processDueWaves($anomalyId);
        } catch (Throwable $e) {
            if (Cache::add('anomaly-failed-' . $anomalyId, true, 600)) {
                report($e);
            }
            resolve(PlanetServiceFactory::class)->flush();
        }
    }

    /**
     * Settle the due waves of every anomaly (called by the scheduled command).
     *
     * @return int Anomalies processed.
     * @throws Throwable
     */
    public function processAllDue(): int
    {
        $ids = $this->dueAnomalies()->pluck('id');

        foreach ($ids as $id) {
            $this->tryProcessDueWaves((int)$id);
        }

        return $ids->count();
    }

    /**
     * Settle every wave of an anomaly whose arrival time has passed, in order, each one as of its own
     * arrival time, and the attacks in between. When the last wave has passed, the anomaly dissipates. Idempotent.
     *
     * @param FleetMission|null $before Settle only what happened before this attack arrived.
     * @throws Throwable
     */
    public function processDueWaves(int $anomalyId, FleetMission|null $before = null): void
    {
        $attempt = 0;
        DB::transaction(function () use ($anomalyId, $before, &$attempt) {
            if (++$attempt > 1) {
                // The database rolled back the previous attempt (deadlock): start again from what is stored.
                resolve(PlanetServiceFactory::class)->flush();
            }

            $anomaly = Anomaly::where('id', $anomalyId)->lockForUpdate()->first();
            if ($anomaly === null) {
                return;
            }

            $now = $before !== null ? $before->time_arrival : $this->now();
            $this->lockPlanetsOfAttackers($anomaly->id, $now);
            if ($anomaly->removed_at !== null) {
                // Nothing happens there any more: the attacks turn around.
                $this->processAttacksBefore($anomaly, $now + 1, $before);
                return;
            }

            /** @var Collection<int, AnomalyWave> $waves */
            $waves = AnomalyWave::where('anomaly_id', $anomaly->id)
                ->where('processed', false)
                ->where('arrives_at', '<=', $now)
                ->orderBy('wave')
                ->lockForUpdate()
                ->get();

            foreach ($waves as $wave) {
                // A PvP attack that arrived before the wave fights the holding fleets first.
                $this->processAttacksBefore($anomaly, $wave->arrives_at, $before);
                $this->reload($anomaly);
                $this->settleWave($anomaly, $wave);
            }

            // Attacks that arrived after the last settled wave, up to now.
            $this->processAttacksBefore($anomaly, $now + 1, $before);
            if ($before !== null) {
                return;
            }
            $this->reload($anomaly);

            if (!$anomaly->dissipated && $anomaly->last_wave_at <= $now) {
                $this->dissipate($anomaly);
            }
        }, 3);
    }

    /**
     * Read an anomaly again under its lock (refresh() could return its state from before the lock).
     */
    public function reload(Anomaly $anomaly): void
    {
        $anomaly->setRawAttributes(Anomaly::where('id', $anomaly->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
    }

    /**
     * Whether the waves and attacks of an anomaly are settled here, so its fleets wait for that. Not when it was
     * removed or deleted, and not when it ended so long ago that it should be deleted: then settling it keeps
     * failing, and its fleets fly home.
     */
    public function isSettledHere(int|null $anomalyId): bool
    {
        $anomaly = $anomalyId === null ? null : Anomaly::find($anomalyId);

        return $anomaly !== null
            && $anomaly->removed_at === null
            && $anomaly->expires_at >= $this->now() - AnomalyService::DELETE_AFTER_SECONDS;
    }

    /**
     * Whether an attack that arrived is left to processDueWaves(), which locks the anomaly before the planets and the
     * fleets. False while processDueWaves() is processing it.
     */
    public function settlesAttackLater(FleetMission $attack): bool
    {
        return !$this->isSettling($attack) && $this->isSettledHere($attack->anomaly_id);
    }

    /**
     * Whether processDueWaves() is processing this attack right now.
     */
    public function isSettling(FleetMission $attack): bool
    {
        return self::$settlingAttackId === $attack->id;
    }

    /**
     * Lock the planets of the players whose attacks are processed: their fleets can already be back home. All at
     * once, before the fleet missions, as a request of these players does.
     */
    private function lockPlanetsOfAttackers(int $anomalyId, int $time): void
    {
        $attackers = $this->pendingAttacks($anomalyId)->where('time_arrival', '<=', $time)->distinct()->pluck('user_id');
        if ($attackers->isEmpty()) {
            return;
        }
        foreach (Planet::whereIn('user_id', $attackers)->orderBy('id')->pluck('id') as $planetId) {
            Planet::where('id', $planetId)->lockForUpdate()->first(['id']);
        }
    }

    /**
     * Process the Attack missions on the anomaly that arrived before $time (and before the attack $before) and
     * are not processed yet, in arrival order, so the waves and the attacks happen in the order they arrived.
     * Each is processed as its owner's fleet mission (AttackMission → AnomalyPvpService::resolveAttack()). The
     * caller holds the anomaly row lock and the locks on the attackers' planets.
     */
    private function processAttacksBefore(Anomaly $anomaly, int $time, FleetMission|null $before): void
    {
        $query = $this->pendingAttacks($anomaly->id)->where('time_arrival', '<', $time);
        if ($before !== null) {
            $query->where(fn ($query) => $query->where('time_arrival', '<', $before->time_arrival)
                ->orWhere(fn ($query) => $query->where('time_arrival', $before->time_arrival)->where('id', '<', $before->id)));
        }

        foreach ($query->orderBy('time_arrival')->orderBy('id')->get() as $attack) {
            $owner = $this->playerServiceFactory->make($attack->user_id, true);
            $outer = self::$settlingAttackId;
            self::$settlingAttackId = $attack->id;
            try {
                resolve(FleetMissionService::class, ['player' => $owner])->updateMission($attack);
            } finally {
                self::$settlingAttackId = $outer;
            }
        }
    }

    /**
     * The Attack missions on an anomaly that have not arrived or not been processed yet.
     *
     * @return Builder<FleetMission>
     */
    public function pendingAttacks(int $anomalyId): Builder
    {
        return $this->openAttacks()->where('anomaly_id', $anomalyId);
    }

    /**
     * The Attack missions that arrived at any anomaly and are not processed yet.
     *
     * @return Builder<FleetMission>
     */
    private function dueAttacks(): Builder
    {
        return $this->openAttacks()->whereNotNull('anomaly_id')->where('time_arrival', '<=', $this->now());
    }

    /**
     * @return Builder<FleetMission>
     */
    private function openAttacks(): Builder
    {
        return FleetMission::whereIn('mission_type', [OrionConstants::MISSION_ATTACK, OrionConstants::MISSION_ACS_ATTACK])
            ->whereNull('parent_id')
            ->where('processed', 0)
            ->where('canceled', 0);
    }

    /**
     * Mark every wave of an anomaly that has not been settled as settled without pay (on Remove).
     * The caller holds the anomaly row lock.
     */
    public function cancelOpenWaves(Anomaly $anomaly): void
    {
        AnomalyWave::where('anomaly_id', $anomaly->id)
            ->where('processed', false)
            ->update(['processed' => true]);
    }

    /**
     * Send the "Anomaly dissipating" message and, when the mission ran to its last wave with at least
     * one wave paid, record the completed mission level (it unlocks the Control Centre). A removed
     * mission does not count as completed. The caller holds the anomaly row lock.
     */
    public function dissipate(Anomaly $anomaly, bool $completed = true): void
    {
        if ($anomaly->dissipated) {
            return;
        }

        $anomaly->dissipated = true;
        $anomaly->save();

        // A mission counts as completed when its waves are over and at least one of them paid (assumed); after a
        // PvP takeover, for each player who earned a paid wave (assumed).
        $earners = AnomalyWave::where('anomaly_id', $anomaly->id)->where('paid', true)->get()
            ->map(fn (AnomalyWave $wave): int => $wave->earned_by_user_id ?? $anomaly->user_id)->unique();
        if ($completed) {
            foreach ($earners as $earner) {
                DB::table('users')
                    ->where('id', $earner)
                    ->where('orion_max_completed_mission_level', '<', $anomaly->level)
                    ->update(['orion_max_completed_mission_level' => $anomaly->level]);
            }
        }

        $expires = $anomaly->removed_at !== null ? $anomaly->removed_at : $anomaly->expires_at;
        foreach (array_unique([$anomaly->user_id, $anomaly->getHolderId()]) as $userId) {
            $player = $this->playerServiceFactory->make($userId, true);
            $messageService = resolve(MessageService::class, ['player' => $player]);
            $messageService->sendSystemMessageToPlayer($player, AnomalyDissipating::class, [
                'coordinates' => '[coordinates]' . $anomaly->getCoordinate()->asString() . '[/coordinates]',
                'time' => Date::createFromTimestamp($expires)->format('d.m.Y H:i:s'),
            ]);
        }
    }

    /**
     * The Anomaly Encounter fleets of the holder (the owner, or after a PvP takeover the attacker) that hold
     * the anomaly at a moment: physically arrived and their holding time not over. A fleet that already started home
     * keeps its ships on the finished flight, so finished flights do not count. Locks them: a battle changes them.
     *
     * @return Collection<int, FleetMission>
     */
    public function getHoldingFleets(Anomaly $anomaly, int $time): Collection
    {
        return FleetMission::where('anomaly_id', $anomaly->id)
            ->where('mission_type', OrionConstants::MISSION_ANOMALY_ENCOUNTER)
            ->where('user_id', $anomaly->getHolderId())
            ->whereNull('parent_id')
            ->where('processed', 0)
            ->whereRaw('time_arrival - COALESCE(time_holding, 0) <= ?', [$time])
            ->where('time_arrival', '>=', $time)
            ->lockForUpdate()
            ->get();
    }

    /**
     * Anomalies with a wave, a dissipation or an attack due (an attack also on a removed one: it turns around).
     *
     * @return Builder<Anomaly>
     */
    private function dueAnomalies(): Builder
    {
        $now = $this->now();

        return Anomaly::where(function ($query) use ($now) {
            $query->where(function ($query) use ($now) {
                $query->whereNull('removed_at')->where(function ($query) use ($now) {
                    $query->whereHas('waveRows', function ($query) use ($now) {
                        $query->where('processed', false)->where('arrives_at', '<=', $now);
                    })->orWhere(function ($query) use ($now) {
                        $query->where('dissipated', false)->where('last_wave_at', '<=', $now);
                    });
                });
            })->orWhereIn('id', $this->dueAttacks()->select('anomaly_id'));
        });
    }

    /**
     * Settle one wave as of its arrival time.
     */
    private function settleWave(Anomaly $anomaly, AnomalyWave $wave): void
    {
        $fleets = $this->getHoldingFleets($anomaly, $wave->arrives_at);

        $wave->processed = true;
        if ($anomaly->isCombat()) {
            $this->settleCombatWave($anomaly, $wave, $fleets);
        } elseif ($fleets->isNotEmpty()) {
            $player = $this->playerServiceFactory->make($anomaly->getHolderId(), true);
            $capacity = 0;
            $warship = false;
            foreach ($fleets as $fleet) {
                $units = $this->getUnits($fleet);
                foreach ($units->units as $entry) {
                    if ($entry->amount > 0 && !in_array($entry->unitObject->machine_name, OrionConstants::DELIVERY_ALLOWED_SHIPS, true)) {
                        $warship = true;
                    }
                }
                $capacity += $units->getTotalCargoCapacity($player);
            }

            if ($warship) {
                // Any warship makes the convoy flee: the wave's rewards are lost (live).
                $wave->forfeited = true;
            } elseif ($capacity >= $wave->convoy_capacity) {
                $this->payResources($anomaly, $wave, $player);
                if ($wave->npc_fleet['ships'] ?? false) {
                    // A delivery's ship wave pays a share of its convoy's ships, as a combat wave of its fleet.
                    $scanner = resolve(AnomalyScannerService::class);
                    $wave->reward_ships = $scanner->getWaveShipRewards($wave->npc_fleet['units'], $scanner->getShipRewardShare($anomaly->getHolderId(), 1.0));
                }
            }
        }

        $wave->save();
    }

    /**
     * A combat wave fights the fleets holding the anomaly. When they destroy it all, the wave pays its
     * resource share and its ships (live: every logged fight ended with the whole wave destroyed; that a
     * wave not destroyed pays nothing is assumed). With no fleet holding, the wave passes and pays nothing
     * (assumed).
     *
     * @param Collection<int, FleetMission> $fleets
     */
    private function settleCombatWave(Anomaly $anomaly, AnomalyWave $wave, Collection $fleets): void
    {
        // A fleet lost to an earlier wave holds no ships any more.
        $fleets = $fleets->filter(fn (FleetMission $fleet): bool => $this->getUnits($fleet)->getAmount() > 0)->values();
        $npcFleet = $wave->npc_fleet;
        if ($fleets->isEmpty() || $npcFleet === null) {
            return;
        }

        $won = resolve(AnomalyBattleService::class)->fightWave($anomaly, $wave, $fleets);
        if (!$won) {
            return;
        }

        $player = $this->playerServiceFactory->make($anomaly->getHolderId(), true);
        $this->payResources($anomaly, $wave, $player);

        $scanner = resolve(AnomalyScannerService::class);
        $wave->reward_ships = $scanner->getWaveShipRewards($npcFleet['units'], $scanner->getShipRewardShare($anomaly->getHolderId(), $scanner->getWaveShipShare($npcFleet, (float)$anomaly->ship_share)));
        if (OrionConstants::OFFER_TYPES[$anomaly->type]['lifeform'] ?? false) {
            // Lifeform Rescue: every won wave pays lifeform experience, an artefact wave also artefacts.
            $generator = resolve(AnomalyOfferGenerator::class);
            $xp = $scanner->getLifeformXpRange($anomaly->getHolderId(), $anomaly->level, $anomaly->stars);
            $wave->reward_lifeform_xp = $generator->pickAmount($xp['min'], $xp['max']);
            if ($npcFleet['artefacts'] ?? false) {
                $artefacts = $scanner->getLifeformArtefactRange($anomaly->getHolderId(), $anomaly->level);
                $wave->reward_artefacts = $generator->pickAmount($artefacts['min'], $artefacts['max']);
            }
        }
        $wave->paid = true;
        $wave->earned_by_user_id = $this->earnerId($anomaly);
    }

    /**
     * Who earns a wave paid now: null for the scanner's owner, else the player who took the anomaly over.
     */
    private function earnerId(Anomaly $anomaly): int|null
    {
        return $anomaly->getHolderId() === $anomaly->user_id ? null : $anomaly->getHolderId();
    }

    /**
     * Pay a wave's resource share: the owner's class bonus (General) at pay time, then the Control Centre
     * bonuses, so the payout is the listed reward's share.
     */
    private function payResources(Anomaly $anomaly, AnomalyWave $wave, PlayerService $player): void
    {
        // A mixed offer's waves pay all ships or all resources: the resources are shared by its resource waves.
        $resourceWaves = [];
        $flagged = false;
        foreach (AnomalyWave::where('anomaly_id', $anomaly->id)->orderBy('wave')->get() as $each) {
            if (isset($each->npc_fleet['ships']) || isset($each->npc_fleet['artefacts'])) {
                $flagged = true;
            }
            // Lifeform Rescue: an artefact wave pays artefacts instead of resources.
            if (!($each->npc_fleet['ships'] ?? false) && !($each->npc_fleet['artefacts'] ?? false)) {
                $resourceWaves[] = $each->wave;
            }
        }
        if ($flagged) {
            $index = array_search($wave->wave, $resourceWaves, true);
            if ($index === false) {
                $wave->paid = true;
                $wave->earned_by_user_id = $this->earnerId($anomaly);
                return;
            }
            $share = $this->getWaveShare($anomaly->getPossibleRewards(), count($resourceWaves), $index + 1);
        } else {
            $share = $this->getWaveShare($anomaly->getPossibleRewards(), $anomaly->waves, $wave->wave);
        }
        $classFactor = resolve(AnomalyScannerService::class)->getClassRewardFactor($player, (bool)$anomaly->pvp);
        $share = new Resources(
            $share->metal->get() * $classFactor,
            $share->crystal->get() * $classFactor,
            $share->deuterium->get() * $classFactor,
            0
        );
        $payout = $this->getWavePayout($share, $anomaly->getHolderId());
        $wave->paid = true;
        $wave->earned_by_user_id = $this->earnerId($anomaly);
        $wave->metal = (int)$payout->metal->get();
        $wave->crystal = (int)$payout->crystal->get();
        $wave->deuterium = (int)$payout->deuterium->get();
    }

    /**
     * The ships of a fleet mission.
     */
    private function getUnits(FleetMission $mission): UnitCollection
    {
        $units = new UnitCollection();
        foreach (ObjectService::getShipObjects() as $ship) {
            $amount = (int)$mission->{$ship->machine_name};
            if ($amount > 0) {
                $units->addUnit($ship, $amount);
            }
        }

        return $units;
    }

    /**
     * Rewards paid by the first $waves waves together: the reward value × waves ÷ all waves, filled
     * with metal, then crystal, then deuterium. All waves together pay the possible rewards exactly.
     */
    private function getCumulativeShare(Resources $possible, int $waves, int $wave): Resources
    {
        if ($wave <= 0 || $waves <= 0) {
            return new Resources(0, 0, 0, 0);
        }
        if ($wave >= $waves) {
            return new Resources($possible->metal->get(), $possible->crystal->get(), $possible->deuterium->get(), 0);
        }

        $worth = OrionConstants::REWARD_RESOURCE_WORTH;
        $total = $possible->metal->get() * $worth['metal'] + $possible->crystal->get() * $worth['crystal'] + $possible->deuterium->get() * $worth['deuterium'];
        $target = $total * $wave / $waves;

        $metal = min($possible->metal->get(), floor($target / $worth['metal'] + self::FLOAT_EPSILON));
        $target -= $metal * $worth['metal'];
        $crystal = min($possible->crystal->get(), floor($target / $worth['crystal'] + self::FLOAT_EPSILON));
        $target -= $crystal * $worth['crystal'];
        $deuterium = min($possible->deuterium->get(), floor($target / $worth['deuterium'] + self::FLOAT_EPSILON));

        return new Resources($metal, $crystal, $deuterium, 0);
    }

    private function now(): int
    {
        return (int)Date::now()->timestamp;
    }
}
