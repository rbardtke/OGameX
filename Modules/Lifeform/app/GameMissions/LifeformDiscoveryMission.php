<?php

namespace Modules\Lifeform\GameMissions;

use Illuminate\Support\Facades\DB;
use Modules\Lifeform\GameConstants\DiscoveryConstants;
use Modules\Lifeform\GameMessages\LifeformDiscoveryReport;
use Modules\Lifeform\Services\ArtefactShopService;
use Modules\Lifeform\Services\LifeformService;
use OGame\Enums\FleetMissionStatus;
use OGame\Enums\FleetSpeedType;
use OGame\Enums\LifeformSpecies;
use OGame\GameMissions\Abstracts\GameMission;
use OGame\GameMissions\Models\MissionPossibleStatus;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Models\User;
use OGame\Services\DirectiveService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;

/**
 * Lifeform discovery (mission 18): an Exploration Ship explores a position and reports nothing, artefacts, a lifeform
 * (new species or experience) or is lost (see DiscoveryConstants). Sent from the galaxy view, not the fleet dispatch.
 */
class LifeformDiscoveryMission extends GameMission
{
    protected static string $name = 'Lifeform Discovery';
    protected static int $typeId = DiscoveryConstants::MISSION_TYPE;
    protected static bool $hasReturnMission = true;
    protected static FleetSpeedType $fleetSpeedType = FleetSpeedType::peaceful;
    protected static FleetMissionStatus $friendlyStatus = FleetMissionStatus::Friendly;
    protected static bool $allowsEmptyTarget = true;
    // Exploration Ships cannot be recalled (assumed).
    protected static bool $recallable = false;

    public function isMissionPossible(PlanetService $planet, Coordinate $targetCoordinate, PlanetType $targetType, UnitCollection $units): MissionPossibleStatus
    {
        return new MissionPossibleStatus(false);
    }

    protected function processArrival(FleetMission $mission): void
    {
        $player = $this->playerServiceFactory->make($mission->user_id, true);
        $coordinates = '[coordinates]' . $mission->galaxy_to . ':' . $mission->system_to . ':' . $mission->position_to . '[/coordinates]';
        $outcome = $this->weighted($this->outcomeWeights($mission));
        $params = ['outcome' => $outcome, 'coordinates' => $coordinates];

        DB::transaction(function () use ($mission, $player, $outcome, &$params): void {
            if ($outcome === 'artefacts') {
                $weights = [];
                foreach (DiscoveryConstants::ARTEFACT_SIZES as $key => $sizeData) {
                    $weights[$key] = (float)$sizeData['weight'];
                }
                $size = $this->weighted($weights);
                $range = DiscoveryConstants::ARTEFACT_SIZES[$size];
                $amount = random_int($range['min'], $range['max']);
                $added = resolve(ArtefactShopService::class)->addArtefacts($player->getId(), $amount);
                // Directives: artefacts found on discovery missions are counted.
                resolve(DirectiveService::class)->recordEvent($player->getId(), 'artefacts_found', '', $added);
                $params = $added > 0
                    ? $params + ['artefacts' => (string)$added, 'size' => $size]
                    : ['outcome' => 'artefacts_full', 'coordinates' => $params['coordinates']];
            } elseif ($outcome === 'lifeform') {
                $params = array_merge($params, $this->findLifeform($player));
            }
            if ($outcome !== 'lost') {
                $this->startDiscoveryReturn($mission);
            }
            $mission->processed = 1;
            $mission->save();
        });

        $this->messageService->sendSystemMessageToPlayer($player, LifeformDiscoveryReport::class, $params);
    }

    /**
     * @inheritdoc
     */
    protected function prepareMission(FleetMission $mission, PlanetService $planet, Coordinate $targetCoordinate): void
    {
        // Directives: a discovery mission sent.
        resolve(DirectiveService::class)->recordEvent($mission->user_id, 'discovery_start');
    }

    protected function processReturn(FleetMission $mission): void
    {
        // The Exploration Ship is used up; nothing comes back.
        $mission->processed = 1;
        $mission->save();
    }

    /**
     * A random species: new ones are discovered, known ones give experience.
     *
     * @return array<string, string>
     */
    private function findLifeform(PlayerService $player): array
    {
        $all = LifeformSpecies::playable();
        $species = $all[random_int(0, count($all) - 1)];
        $user = User::query()->whereKey($player->getId())->lockForUpdate()->firstOrFail();
        $user->lifeform_discoveries = (int)$user->lifeform_discoveries + 1;
        $known = resolve(LifeformService::class)->discoveredSpecies($player);
        if (!in_array($species->value, $known, true)) {
            $known[] = $species->value;
            $user->lifeforms_discovered = $known;
            $user->save();
            // Directives: a new lifeform found.
            resolve(DirectiveService::class)->recordEvent($player->getId(), 'lifeform_found');

            return ['outcome' => 'lifeform', 'lifeform' => $species->getName()];
        }
        $user->save();
        $xp = random_int(DiscoveryConstants::XP_MIN, DiscoveryConstants::XP_MAX);
        resolve(LifeformService::class)->addXp($player, $species, $xp);

        return ['outcome' => 'xp', 'lifeform' => $species->getName(), 'xp' => number_format($xp, 0, ',', ',')];
    }

    /**
     * The empty Exploration Ship flies back the same time it took out.
     */
    private function startDiscoveryReturn(FleetMission $parent): void
    {
        $return = new FleetMission();
        $return->parent_id = $parent->id;
        $return->user_id = $parent->user_id;
        $return->mission_type = $parent->mission_type;
        $return->planet_id_from = $parent->planet_id_to;
        $return->type_from = $parent->type_to;
        $return->galaxy_from = $parent->galaxy_to;
        $return->system_from = $parent->system_to;
        $return->position_from = $parent->position_to;
        $return->planet_id_to = $parent->planet_id_from;
        $return->type_to = $parent->type_from;
        $return->galaxy_to = $parent->galaxy_from;
        $return->system_to = $parent->system_from;
        $return->position_to = $parent->position_from;
        $return->time_departure = $parent->time_arrival;
        $return->time_arrival = $parent->time_arrival + ($parent->time_arrival - $parent->time_departure);
        $return->save();
    }

    /**
     * The outcome chances: regular, or for an event bonus mission arriving while the event runs the higher artefact
     * chance, the other outcomes sharing the rest in their usual proportions.
     *
     * @return array<string, float>
     */
    private function outcomeWeights(FleetMission $mission): array
    {
        $weights = array_map('floatval', DiscoveryConstants::OUTCOMES);
        $shop = resolve(ArtefactShopService::class);
        if (!$mission->discovery_bonus || !$shop->isActive((int)$mission->time_arrival)) {
            return $weights;
        }
        $artefacts = (float)$shop->config()['bonus_artefact_chance'];
        $others = array_sum($weights) - $weights['artefacts'];
        foreach ($weights as $key => $weight) {
            $weights[$key] = $key === 'artefacts' ? $artefacts : $weight / $others * (100 - $artefacts);
        }

        return $weights;
    }

    /**
     * @param array<string, float|int> $weights
     */
    private function weighted(array $weights): string
    {
        $total = array_sum($weights);
        $roll = random_int(1, 1_000_000) / 1_000_000 * $total;
        foreach ($weights as $key => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return (string)$key;
            }
        }

        return (string)array_key_last($weights);
    }
}
