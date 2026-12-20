<?php

namespace Modules\CombatSimulator\Services;

use Illuminate\Support\Facades\Date;
use OGame\Contracts\Lifeforms;
use OGame\Contracts\Orion;
use OGame\GameMissions\BattleEngine\BattleEngine;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\GameObjects\Models\UnitObject;
use OGame\Models\EspionageReport;
use OGame\Services\AllianceClassService;
use OGame\Services\CharacterClassService;
use OGame\Services\LifeformUnitBonusService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\ReportApiKeyService;
use OGame\Services\SettingsService;

/**
 * Data the combat simulator page needs: the units with their base combat values, the player's own side, the
 * universe's battle settings, and the data of espionage reports (by API key).
 *
 * The simulator computes the combat values in the browser from the same inputs as the server's property services:
 * base value + floor(base x research levels x 10%), with the lifeform bonus (a fraction of the base value) added
 * before flooring once; hull plating is a tenth of the structural integrity, floored.
 */
class SimulatorDataService
{
    /**
     * Defence that never fights in a battle (it only acts in missile attacks).
     */
    private const array NON_COMBAT_DEFENSE = ['interplanetary_missile', 'anti_ballistic_missile'];

    /**
     * Research the simulator uses: combat technologies, drives (flight times and fuel) and hyperspace technology (cargo).
     */
    private const array TECHS = ['weapon_technology', 'shielding_technology', 'armor_technology', 'hyperspace_technology', 'combustion_drive', 'impulse_drive', 'hyperspace_drive'];

    public function __construct(private SettingsService $settings, private ReportApiKeyService $apiKeys)
    {
    }

    /**
     * Every unit that can take part in a battle: ships, then defence.
     *
     * Cargo capacity is the given player's (lifeform, class and research included).
     *
     * @param PlayerService $player
     * @return list<array<string, mixed>>
     */
    public function units(PlayerService $player): array
    {
        $units = [];
        $militaryShips = array_map(static fn (UnitObject $ship): string => $ship->machine_name, ObjectService::getMilitaryShipObjects());
        foreach ([...ObjectService::getShipObjects(), ...ObjectService::getDefenseObjects()] as $unit) {
            if (!self::fightsInBattle($unit)) {
                continue;
            }

            $rapidfire = [];
            foreach ($unit->rapidfire as $rapidfireObject) {
                $rapidfire[ObjectService::getUnitObjectByMachineName($rapidfireObject->object_machine_name)->id] = $rapidfireObject->amount;
            }

            $isShip = $unit->type === GameObjectType::Ship;
            $isMilitary = in_array($unit->machine_name, $militaryShips, true);
            $units[] = [
                'id' => $unit->id,
                'machine_name' => $unit->machine_name,
                'title' => $unit->title,
                'type' => $isShip ? 'ship' : 'defense',
                'attack' => $unit->properties->attack->rawValue,
                'shield' => $unit->properties->shield->rawValue,
                'structural_integrity' => $unit->properties->structural_integrity->rawValue,
                'rapidfire' => (object)$rapidfire,
                'price' => [
                    'metal' => (int)$unit->price->resources->metal->get(),
                    'crystal' => (int)$unit->price->resources->crystal->get(),
                    'deuterium' => (int)$unit->price->resources->deuterium->get(),
                ],
                // Ships without a drive (Solar Satellite, Crawler) only defend.
                'mobile' => $isShip && $unit->properties->speed->rawValue > 0,
                // Military ships count in full for fleet escape points, civil ships a quarter (TacticalRetreatService).
                'military' => $isMilitary,
                'base_cargo' => $isShip ? $unit->properties->capacity->rawValue : 0,
                'base_speed' => $isShip ? $unit->properties->speed->rawValue : 0,
                'base_fuel' => $isShip ? $unit->properties->fuel->rawValue : 0,
                'cargo' => $isShip ? $unit->properties->capacity->calculate($player)->totalValue : 0,
            ];
        }

        return $units;
    }

    /**
     * The missiles (they never fight in a battle): names, prices and values for the IPM simulator.
     *
     * @return list<array<string, mixed>>
     */
    public function missiles(): array
    {
        $missiles = [];
        foreach (self::NON_COMBAT_DEFENSE as $machineName) {
            $missile = ObjectService::getUnitObjectByMachineName($machineName);
            $missiles[] = [
                'id' => $missile->id,
                'machine_name' => $missile->machine_name,
                'title' => $missile->title,
                'attack' => $missile->properties->attack->rawValue,
                'structural_integrity' => $missile->properties->structural_integrity->rawValue,
                'price' => [
                    'metal' => (int)$missile->price->resources->metal->get(),
                    'crystal' => (int)$missile->price->resources->crystal->get(),
                    'deuterium' => (int)$missile->price->resources->deuterium->get(),
                ],
            ];
        }

        return $missiles;
    }

    /**
     * The player's own side: combat research, the extra combat levels (General, alliance class), class and the ships
     * on the current planet that can fly.
     *
     * @param PlayerService $player
     * @param PlanetService $planet
     * @return array<string, mixed>
     */
    public function ownSide(PlayerService $player, PlanetService $planet): array
    {
        $weapon = $player->getResearchLevel('weapon_technology');
        $effective = BattleEngine::combatResearchLevels($player);
        $coordinates = $planet->getPlanetCoordinates();

        $ships = [];
        foreach ($planet->getShipUnits()->units as $entry) {
            if ($entry->amount > 0 && $entry->unitObject->properties->speed->rawValue > 0) {
                $ships[$entry->unitObject->machine_name] = $entry->amount;
            }
        }

        return [
            'weapon' => $weapon,
            'shield' => $player->getResearchLevel('shielding_technology'),
            'armour' => $player->getResearchLevel('armor_technology'),
            'bonus_levels' => $effective['weapon'] - $weapon,
            'techs' => array_combine(self::TECHS, array_map(static fn (string $tech): int => $player->getResearchLevel($tech), self::TECHS)),
            'buildings' => ['space_dock' => $planet->isMoon() ? 0 : $planet->getObjectLevel('space_dock')],
            'class' => app(CharacterClassService::class)->getCharacterClass($player->getUser())?->value,
            'alliance_class' => app(AllianceClassService::class)->getAllianceClass($player->getUser())?->value,
            'lifeform' => $this->lifeformData(resolve(LifeformUnitBonusService::class)->forPlayer($player)),
            'ships' => (object)$ships,
            'planet' => [
                'name' => $planet->getPlanetName(),
                'galaxy' => $coordinates->galaxy,
                'system' => $coordinates->system,
                'position' => $coordinates->position,
            ],
            'detailed_speed' => app(CharacterClassService::class)->hasDetailedFleetSpeedSettings($player->getUser()),
        ];
    }

    /**
     * The universe's settings as the simulator page reads them (its own field names): galaxy layout, fleet speeds,
     * debris, repair, class bonuses, wreck field thresholds and the highest moon chance.
     *
     * @return array<string, int|float|string>
     */
    public function serverSettings(): array
    {
        $s = $this->settings;

        return [
            'community' => strtolower(substr((string)config('app.fallback_locale', 'en'), 0, 2)),
            'number' => ReportApiKeyService::SERVER_NUMBER,
            'name' => $s->universeName(),
            'lifeforms' => resolve(Lifeforms::class)->enabled() ? 1 : 0,
            'galaxies' => $s->numberOfGalaxies(),
            'systems' => $s->numberOfSystems(),
            'donutGalaxy' => $s->galaxyWrapAround() ? 1 : 0,
            'donutSystem' => $s->systemWrapAround() ? 1 : 0,
            'rapidFire' => 1,
            'speedFleetWar' => $s->fleetSpeedWar(),
            'speedFleetPeaceful' => $s->fleetSpeedPeaceful(),
            'speedFleetHolding' => $s->fleetSpeedHolding(),
            'repairFactor' => $s->defenseRepairRate() / 100,
            'globalDeuteriumSaveFactor' => 1,
            'probeCargo' => ObjectService::getShipObjectByMachineName('espionage_probe')->properties->capacity->rawValue > 0 ? 1 : 0,
            // Hyperspace Technology: +5% cargo per level (CapacityPropertyService).
            'cargoHyperspaceTechMultiplier' => 5,
            'warriorBonusFasterCombatShips' => $s->warriorBonusFasterCombatShips(),
            'warriorBonusFasterRecyclers' => $s->warriorBonusFasterRecyclers(),
            'warriorBonusFuelConsumption' => $s->generalFuelConsumptionReduction(),
            'warriorBonusRecyclerFuelConsumption' => 0,
            'warriorBonusRecyclerCargoCapacity' => $s->warriorBonusRecyclerCargoCapacity(),
            'combatDebrisFieldLimit' => $s->combatDebrisFieldLimit(),
            'minerBonusIncreasedCargoCapacityForTradingShips' => $s->minerBonusIncreasedCargoCapacityForTradingShips(),
            'minerBonusFasterTradingShips' => $s->minerBonusFasterTradingShips(),
            'debrisFactor' => $s->debrisFieldFromShips() / 100,
            'debrisFactorDef' => $s->debrisFieldFromDefense() / 100,
            'deuteriumInDebris' => $s->debrisFieldDeuteriumOn() ? 1 : 0,
            'fleetIgnoreEmptySystems' => $s->ignoreEmptySystemsOn() ? 1 : 0,
            'fleetIgnoreInactiveSystems' => $s->ignoreInactiveSystemsOn() ? 1 : 0,
            'wfEnabled' => 1,
            'wfMinimumRessLost' => $s->wreckFieldMinResourcesLoss(),
            'wfMinimumLossPercentage' => $s->wreckFieldMinFleetPercentage(),
            'wfBasicPercentageRepairable' => 45,
            'maxMoonChance' => $s->maximumMoonChance(),
        ];
    }

    /**
     * What an espionage report showed, as the API key returns it. Sections the report could not reveal are null
     * (an empty list means the report showed the section and there was nothing in it).
     *
     * @param EspionageReport $report
     * @return array<string, mixed>
     */
    public function reportData(EspionageReport $report): array
    {
        $class = $report->player_info['character_class'] ?? '';

        return [
            'key' => $this->apiKeys->espionageReportKey($report),
            'type' => 'espionage_report',
            'created_at' => $report->created_at?->toIso8601String(),
            'coordinates' => [
                'galaxy' => $report->planet_galaxy,
                'system' => $report->planet_system,
                'position' => $report->planet_position,
                'type' => $report->planet_type,
            ],
            'player' => [
                'name' => $report->player_info['player_name'] ?? null,
                'class' => $class === '' ? null : (int)$class,
                'alliance_class' => ($report->player_info['alliance_class'] ?? '') === '' ? null : (int)$report->player_info['alliance_class'],
            ],
            // The target's lifeform bonuses at scan time (fractions of the base value); null for older reports.
            'lifeform' => $report->lifeform_bonuses === null ? null : $this->lifeformData($report->lifeform_bonuses),
            'resources' => [
                'metal' => (int)($report->resources['metal'] ?? 0),
                'crystal' => (int)($report->resources['crystal'] ?? 0),
                'deuterium' => (int)($report->resources['deuterium'] ?? 0),
                'energy' => (int)($report->resources['energy'] ?? 0),
            ],
            'debris' => $report->debris === null ? null : [
                'metal' => (int)($report->debris['metal'] ?? 0),
                'crystal' => (int)($report->debris['crystal'] ?? 0),
                'deuterium' => (int)($report->debris['deuterium'] ?? 0),
            ],
            'ships' => $this->section($report->ships),
            'defense' => $this->section($report->defense),
            'buildings' => $this->section($report->buildings),
            'research' => $this->section($report->research),
            'counter_espionage_chance' => $report->counter_espionage_chance,
        ];
    }

    /**
     * The player's coming anomaly combat waves (empty without the Orion module).
     *
     * @param PlayerService $player
     * @return list<array<string, mixed>>
     */
    public function anomalyWaves(PlayerService $player): array
    {
        $waves = [];
        foreach (resolve(Orion::class)->getSimulatorWaves($player) as $wave) {
            $wave['units'] = (object)$wave['units'];
            $wave['fleet'] = (object)$wave['fleet'];
            $wave['label'] = __('combatsimulator::t_combatsimulator.wave_label', [
                'coordinates' => $wave['coordinates'],
                'wave' => $wave['wave'],
                'waves' => $wave['waves'],
                'time' => Date::createFromTimestamp($wave['arrives_at'])->format('d.m.Y H:i:s'),
            ]);
            $waves[] = $wave;
        }

        return $waves;
    }

    /**
     * Lifeform bonuses as JSON for the page: unit maps as objects, so an empty one stays {}.
     *
     * @param array{class_booster?: float, units?: array<string, array<string, float>>} $bonuses
     * @return array{class_booster: float, units: object}
     */
    private function lifeformData(array $bonuses): array
    {
        $units = [];
        foreach ($bonuses['units'] ?? [] as $machineName => $unitBonuses) {
            $units[$machineName] = (object)$unitBonuses;
        }

        return ['class_booster' => (float)($bonuses['class_booster'] ?? 0), 'units' => (object)$units];
    }

    /**
     * A section of the report (machine name => amount or level), or null if the report did not reveal it.
     *
     * @param array<string, int>|null $section
     * @return object|null
     */
    private function section(array|null $section): object|null
    {
        if ($section === null) {
            return null;
        }

        return (object)array_map('intval', $section);
    }

    /**
     * A unit's combat value as the server's property services compute it (see the class description).
     *
     * @param int $base Base value.
     * @param int $levels Research levels, including extra combat levels.
     * @param float $lifeform Lifeform bonus as a fraction of the base value.
     * @return int
     */
    public static function combatValue(int $base, int $levels, float $lifeform): int
    {
        if ($lifeform > 0) {
            return $base + (int)floor($base * $levels * 10 / 100 + $base * $lifeform + 1e-6);
        }

        return $base + intdiv($base * $levels * 10, 100);
    }

    /**
     * Whether a unit takes part in battles.
     *
     * @param UnitObject $unit
     * @return bool
     */
    public static function fightsInBattle(UnitObject $unit): bool
    {
        return !in_array($unit->machine_name, self::NON_COMBAT_DEFENSE, true);
    }
}
