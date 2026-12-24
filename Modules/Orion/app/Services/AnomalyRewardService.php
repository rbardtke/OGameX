<?php

namespace Modules\Orion\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyWave;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Services\PlanetLockService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Throwable;

/**
 * Class AnomalyRewardService.
 *
 * Collecting anomaly rewards (Orion), live rules:
 * - Earned waves are collected in wave order, per wave or at the end, fully or partly; each wave
 *   costs the claim cost ÷ waves in Lithium.
 * - Uncollected rewards are lost one hour after the last wave.
 * - The rewards fly home as mission 20 "Anomaly Reward Delivery" from deep space [g:s:16] of the
 *   receiving body's system, in Large Cargos (ceil(resources / 25,000)), in about 20 minutes, and are
 *   credited on arrival with "Anomaly reward arrived" (one message per collection).
 * They go to the planet or moon the fleet was sent from (live), whichever body the claim is made from;
 * without a fleet, to the body the anomaly was investigated from. Reward ships ride along as cargo and
 * join that body on arrival.
 *
 * Concurrency: a collection locks the anomaly row, then the receiving planet, then the user row (the Lithium
 * debit), and only collects waves that are still uncollected, so a wave is collected and paid for once.
 */
class AnomalyRewardService
{
    public function __construct(
        private AnomalyWaveService $waveService,
        private LithiumService $lithiumService,
        private LithiumConversionService $conversionService,
        private SettingsService $settingsService
    ) {
    }

    /**
     * Earned waves not collected yet, in wave order.
     *
     * @return Collection<int, AnomalyWave>
     */
    public function getCollectableWaves(Anomaly $anomaly, int|null $userId = null): Collection
    {
        return AnomalyWave::where('anomaly_id', $anomaly->id)
            ->where('paid', true)
            ->where('collected', false)
            // After a PvP takeover each player collects only the waves they won.
            ->when($userId !== null, fn ($query) => $query->where(function ($query) use ($anomaly, $userId) {
                $query->where('earned_by_user_id', $userId);
                if ($anomaly->user_id === $userId) {
                    $query->orWhereNull('earned_by_user_id');
                }
            }))
            ->orderBy('wave')
            ->get();
    }

    /**
     * Lithium to collect $waves waves: claim cost ÷ waves each (live).
     */
    public function getCollectCost(Anomaly $anomaly, int $waves): int
    {
        return $anomaly->getClaimCostPerWave() * $waves;
    }

    /**
     * Large Cargos of the reward transport: ceil(resources / 25,000) (live).
     */
    public function getTransportLargeCargos(Resources $resources): int
    {
        $total = (int)ceil($resources->sum());
        if ($total <= 0) {
            return 0;
        }

        return intdiv($total + OrionConstants::REWARD_DELIVERY_CARGO_PER_SHIP - 1, OrionConstants::REWARD_DELIVERY_CARGO_PER_SHIP);
    }

    /**
     * The body that receives the rewards of an anomaly: the planet or moon the owner's fleet was sent from (live:
     * rewards and reward ships fly back to it; with several fleets, the one sent last, assumed), else the body it
     * was investigated from, else the player's first planet. An abandoned body receives nothing: its row stays for a
     * while, but what lands there is lost.
     */
    public function getReceivingPlanet(PlayerService $player, Anomaly $anomaly): PlanetService
    {
        $fleetOrigin = FleetMission::where('anomaly_id', $anomaly->id)
            ->where('user_id', $player->getId())
            ->where('mission_type', OrionConstants::MISSION_ANOMALY_ENCOUNTER)
            ->whereNull('parent_id')
            ->whereNotNull('planet_id_from')
            ->orderByDesc('id')
            ->value('planet_id_from');

        foreach ([$fleetOrigin, $anomaly->planet_id] as $bodyId) {
            if ($bodyId === null) {
                continue;
            }
            $bodyId = (int)$bodyId;
            if ($player->planets->planetExistsAndOwnedByPlayer($bodyId)) {
                return $player->planets->getById($bodyId);
            }
            if (!Planet::where('id', $bodyId)->where('destroyed', 0)->exists()) {
                continue;
            }
            // A body the loaded player does not list yet (e.g. a moon made since): load it directly.
            $body = resolve(PlanetServiceFactory::class)->make($bodyId, true);
            if ($body !== null && $body->getPlayer()?->getId() === $player->getId()) {
                return $body;
            }
        }

        $first = $player->planets->first();
        if ($first === null) {
            throw new Exception('The player has no planet to receive the rewards.');
        }

        return $first;
    }

    /**
     * Collect the next $waves earned waves of an anomaly, in wave order: pay their Lithium and send
     * their rewards home as an Anomaly Reward Delivery.
     *
     * @return FleetMission The reward transport.
     * @throws Throwable When Orion is off, nothing can be collected, the rewards expired or the Lithium is short.
     */
    public function collect(PlayerService $player, int $anomalyId, int $waves): FleetMission
    {
        if (!$this->settingsService->orionEnabled()) {
            throw new Exception('Orion is not enabled in this universe.');
        }
        if ($waves < 1) {
            throw new Exception(__('t_orion.collect_nothing'));
        }

        // Settle the waves due so far and the Lithium made so far.
        $this->waveService->processDueWaves($anomalyId);
        $this->conversionService->settleAllPlanets($player);

        /** @var FleetMission $transport */
        $transport = DB::transaction(function () use ($player, $anomalyId, $waves) {
            $anomaly = Anomaly::where('id', $anomalyId)->lockForUpdate()->first();
            if ($anomaly === null) {
                throw new Exception(__('t_orion.anomaly_not_found'));
            }
            $now = (int)Date::now()->timestamp;
            if (!$anomaly->isActive($now)) {
                throw new Exception(__('t_orion.collect_expired'));
            }

            $collectable = $this->getCollectableWaves($anomaly, $player->getId());
            if ($collectable->count() < $waves) {
                throw new Exception(__('t_orion.collect_nothing'));
            }

            $chosen = $collectable->take($waves);
            $resources = new Resources(0, 0, 0, 0);
            $ships = [];
            $lifeform = ['xp' => 0, 'artefacts' => 0];
            foreach ($chosen as $wave) {
                $resources->add($wave->getRewards());
                foreach ($wave->reward_ships ?? [] as $machineName => $amount) {
                    $ships[$machineName] = ($ships[$machineName] ?? 0) + (int)$amount;
                }
                $lifeform['xp'] += (int)$wave->reward_lifeform_xp;
                $lifeform['artefacts'] += (int)$wave->reward_artefacts;
            }

            // The planet before the user row, the order everywhere else.
            $destination = $this->getReceivingPlanet($player, $anomaly);
            resolve(PlanetLockService::class)->lock($destination);

            // Locks the user row; throws when the Lithium is short, which rolls everything back.
            $this->lithiumService->debit($player->getUser(), $this->getCollectCost($anomaly, $waves));

            AnomalyWave::whereIn('id', $chosen->pluck('id'))->update(['collected' => true]);

            return $this->createTransport($player, $anomaly, $destination, $resources, $ships, $now, $lifeform);
        });

        return $transport;
    }

    /**
     * Deliveries of a player whose planet or moon was abandoned (or is deleted by now) fly on to the player's main
     * planet. Fleet missions are looked up by the player's planets, so nothing else finds them any more.
     *
     * @throws Throwable
     */
    public function redirectLostDeliveries(int $userId): void
    {
        $ids = FleetMission::where('user_id', $userId)
            ->where('mission_type', OrionConstants::MISSION_ANOMALY_REWARD_DELIVERY)
            ->where('processed', 0)
            ->where(fn ($query) => $query->whereNull('planet_id_to')
                ->orWhereIn('planet_id_to', Planet::where('user_id', $userId)->where('destroyed', '>', 0)->select('id')))
            ->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $userId) {
                $home = $this->lockMainPlanet($userId);
                $mission = FleetMission::where('id', $id)->lockForUpdate()->first();
                if ($home !== null && $mission !== null && !$mission->processed) {
                    $this->sendTo($mission, $home);
                    $mission->save();
                }
            }, 3);
        }
    }

    /**
     * Send a delivery to its owner's main planet when its target is abandoned or deleted. The caller saves it.
     */
    public function redirectIfLost(FleetMission $mission): void
    {
        if ($mission->planet_id_to === null || Planet::where('id', $mission->planet_id_to)->where('destroyed', '>', 0)->exists()) {
            $this->sendTo($mission, $this->lockMainPlanet($mission->user_id) ?? throw new Exception('The player has no planet to receive the rewards.'));
        }
    }

    private function lockMainPlanet(int $userId): PlanetService|null
    {
        $home = resolve(PlayerServiceFactory::class)->make($userId, true)->planets->first();
        if ($home !== null) {
            resolve(PlanetLockService::class)->lock($home);
        }

        return $home;
    }

    private function sendTo(FleetMission $mission, PlanetService $body): void
    {
        $coordinate = $body->getPlanetCoordinates();
        $mission->planet_id_to = $body->getPlanetId();
        $mission->type_to = $body->getPlanetType()->value;
        $mission->galaxy_to = $coordinate->galaxy;
        $mission->system_to = $coordinate->system;
        $mission->position_to = $coordinate->position;
    }

    /**
     * Create the Anomaly Reward Delivery that brings the rewards to the receiving body.
     */
    /**
     * @param array<string, int> $ships Reward ships, carried apart from the transport's Large Cargos.
     * @param array{xp: int, artefacts: int} $lifeform Lifeform Rescue's lifeform experience and artefacts.
     */
    private function createTransport(PlayerService $player, Anomaly $anomaly, PlanetService $destination, Resources $resources, array $ships, int $now, array $lifeform = ['xp' => 0, 'artefacts' => 0]): FleetMission
    {
        $coordinate = $destination->getPlanetCoordinates();

        $mission = new FleetMission();
        $mission->user_id = $player->getId();
        $mission->mission_type = OrionConstants::MISSION_ANOMALY_REWARD_DELIVERY;
        $mission->anomaly_id = $anomaly->id;
        $mission->planet_id_from = null;
        $mission->type_from = PlanetType::DeepSpace->value;
        $mission->galaxy_from = $coordinate->galaxy;
        $mission->system_from = $coordinate->system;
        $mission->position_from = OrionConstants::REWARD_DELIVERY_POSITION;
        $this->sendTo($mission, $destination);
        $mission->time_departure = $now;
        $mission->time_arrival = $now + OrionConstants::REWARD_DELIVERY_SECONDS;
        // A transport of reward ships only still comes as one Large Cargo (assumed: live always shows the carrier).
        $mission->large_cargo = max($ships === [] && $lifeform['xp'] + $lifeform['artefacts'] === 0 ? 0 : 1, $this->getTransportLargeCargos($resources));
        $mission->metal = (int)$resources->metal->get();
        $mission->crystal = (int)$resources->crystal->get();
        $mission->deuterium = (int)$resources->deuterium->get();
        $mission->anomaly_reward_ships = $ships === [] ? null : $ships;
        $mission->anomaly_reward_lifeform_xp = $lifeform['xp'] > 0 ? $lifeform['xp'] : null;
        $mission->anomaly_reward_artefacts = $lifeform['artefacts'] > 0 ? $lifeform['artefacts'] : null;
        $mission->save();

        return $mission;
    }
}
