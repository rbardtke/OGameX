<?php

namespace Modules\Orion\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\GameMessages\AnomalyDissipating;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyWave;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\FleetMission;
use OGame\Models\Resources;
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
 * settle each wave exactly once. Lock order: anomaly, then fleet missions (Remove only), then user.
 * Nothing here locks planets, so it never waits on the fleet mission processing of a request, which
 * locks planets first.
 */
class AnomalyWaveService
{
    /**
     * Tolerance when flooring shares, so float noise does not lose a unit.
     */
    private const float FLOAT_EPSILON = 1e-6;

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
     * Settle the due waves of every anomaly of a user (called on the user's requests).
     *
     * @throws Throwable
     */
    public function processDueForUser(int $userId): void
    {
        if (!$this->settingsService->orionEnabled()) {
            return;
        }

        $ids = $this->dueAnomalies()->where('user_id', $userId)->pluck('id');

        foreach ($ids as $id) {
            $this->processDueWaves((int)$id);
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
            $this->processDueWaves((int)$id);
        }

        return $ids->count();
    }

    /**
     * Settle every wave of an anomaly whose arrival time has passed, in order, each one as of its own
     * arrival time. When the last wave has passed, the anomaly dissipates. Idempotent.
     *
     * @throws Throwable
     */
    public function processDueWaves(int $anomalyId): void
    {
        DB::transaction(function () use ($anomalyId) {
            $anomaly = Anomaly::where('id', $anomalyId)->lockForUpdate()->first();
            if ($anomaly === null || $anomaly->removed_at !== null) {
                return;
            }

            $now = $this->now();
            /** @var Collection<int, AnomalyWave> $waves */
            $waves = AnomalyWave::where('anomaly_id', $anomaly->id)
                ->where('processed', false)
                ->where('arrives_at', '<=', $now)
                ->orderBy('wave')
                ->get();

            foreach ($waves as $wave) {
                $this->settleWave($anomaly, $wave);
            }

            if (!$anomaly->dissipated && $anomaly->last_wave_at <= $now) {
                $this->dissipate($anomaly);
            }
        });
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

        // A mission counts as completed when its waves are over and at least one of them paid (assumed).
        $paid = AnomalyWave::where('anomaly_id', $anomaly->id)->where('paid', true)->exists();
        if ($completed && $paid) {
            DB::table('users')
                ->where('id', $anomaly->user_id)
                ->where('orion_max_completed_mission_level', '<', $anomaly->level)
                ->update(['orion_max_completed_mission_level' => $anomaly->level]);
        }

        $player = $this->playerServiceFactory->make($anomaly->user_id, true);
        $messageService = resolve(MessageService::class, ['player' => $player]);
        $expires = $anomaly->removed_at !== null ? $anomaly->removed_at : $anomaly->expires_at;
        $messageService->sendSystemMessageToPlayer($player, AnomalyDissipating::class, [
            'coordinates' => '[coordinates]' . $anomaly->getCoordinate()->asString() . '[/coordinates]',
            'time' => Date::createFromTimestamp($expires)->format('d.m.Y H:i:s'),
        ]);
    }

    /**
     * The Anomaly Encounter fleets of the owner that hold the anomaly at a moment: physically
     * arrived and their holding time not over.
     *
     * @return Collection<int, FleetMission>
     */
    public function getHoldingFleets(Anomaly $anomaly, int $time): Collection
    {
        return FleetMission::where('anomaly_id', $anomaly->id)
            ->where('mission_type', OrionConstants::MISSION_ANOMALY_ENCOUNTER)
            ->where('user_id', $anomaly->user_id)
            ->whereNull('parent_id')
            ->whereRaw('time_arrival - COALESCE(time_holding, 0) <= ?', [$time])
            ->where('time_arrival', '>=', $time)
            ->get();
    }

    /**
     * Anomalies with a wave due or a dissipation due.
     *
     * @return Builder<Anomaly>
     */
    private function dueAnomalies(): Builder
    {
        $now = $this->now();

        return Anomaly::whereNull('removed_at')
            ->where(function ($query) use ($now) {
                $query->whereHas('waveRows', function ($query) use ($now) {
                    $query->where('processed', false)->where('arrives_at', '<=', $now);
                })->orWhere(function ($query) use ($now) {
                    $query->where('dissipated', false)->where('last_wave_at', '<=', $now);
                });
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
            $player = $this->playerServiceFactory->make($anomaly->user_id, true);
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
                    $wave->reward_ships = $scanner->getWaveShipRewards($wave->npc_fleet['units'], $scanner->getShipRewardShare($anomaly->user_id, 1.0));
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

        $player = $this->playerServiceFactory->make($anomaly->user_id, true);
        $this->payResources($anomaly, $wave, $player);

        $scanner = resolve(AnomalyScannerService::class);
        $wave->reward_ships = $scanner->getWaveShipRewards($npcFleet['units'], $scanner->getShipRewardShare($anomaly->user_id, $scanner->getWaveShipShare($npcFleet, (float)$anomaly->ship_share)));
        if (OrionConstants::OFFER_TYPES[$anomaly->type]['lifeform'] ?? false) {
            // Lifeform Rescue: every won wave pays lifeform experience, an artefact wave also artefacts.
            $generator = resolve(AnomalyOfferGenerator::class);
            $xp = $scanner->getLifeformXpRange($anomaly->user_id, $anomaly->level, $anomaly->stars);
            $wave->reward_lifeform_xp = $generator->pickAmount($xp['min'], $xp['max']);
            if ($npcFleet['artefacts'] ?? false) {
                $artefacts = $scanner->getLifeformArtefactRange($anomaly->user_id, $anomaly->level);
                $wave->reward_artefacts = $generator->pickAmount($artefacts['min'], $artefacts['max']);
            }
        }
        $wave->paid = true;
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
        $payout = $this->getWavePayout($share, $anomaly->user_id);
        $wave->paid = true;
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
