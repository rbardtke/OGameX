<?php

namespace Modules\CombatSimulator\Services;

use OGame\Contracts\Lifeforms;
use OGame\GameMissions\BattleEngine\BattleEngine;
use OGame\GameMissions\BattleEngine\Services\DefenseRepairService;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\GameObjects\Models\UnitObject;
use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Services\CharacterClassService;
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

    public function __construct(private SettingsService $settings, private ReportApiKeyService $apiKeys)
    {
    }

    /**
     * Every unit that can take part in a battle: ships, then defence.
     *
     * Cargo capacity and the lifeform bonuses are the given player's (the attacker in the simulator).
     *
     * @param PlayerService $player
     * @return list<array<string, mixed>>
     */
    public function units(PlayerService $player): array
    {
        $lifeforms = resolve(Lifeforms::class);
        $units = [];
        foreach ([...ObjectService::getShipObjects(), ...ObjectService::getDefenseObjects()] as $unit) {
            if (!self::fightsInBattle($unit)) {
                continue;
            }

            $rapidfire = [];
            foreach ($unit->rapidfire as $rapidfireObject) {
                $rapidfire[ObjectService::getUnitObjectByMachineName($rapidfireObject->object_machine_name)->id] = $rapidfireObject->amount;
            }

            $isShip = $unit->type === GameObjectType::Ship;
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
                'cargo' => $isShip ? $unit->properties->capacity->calculate($player)->totalValue : 0,
                'lifeform' => [
                    'attack' => $lifeforms->sumResearchEffect($player, LifeformEffectType::ShipWeapon, $unit->id),
                    'shield' => $lifeforms->sumResearchEffect($player, LifeformEffectType::ShipShield, $unit->id),
                    'armour' => $lifeforms->sumResearchEffect($player, LifeformEffectType::ShipArmour, $unit->id),
                ],
            ];
        }

        return $units;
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
            'class' => app(CharacterClassService::class)->getCharacterClass($player->getUser())?->value,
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
     * The universe's battle settings the simulator needs after the rounds (debris, moon chance, defence repair).
     *
     * @return array<string, int|bool>
     */
    public function battleSettings(): array
    {
        return [
            'debris_ships' => $this->settings->debrisFieldFromShips(),
            'debris_defense' => $this->settings->debrisFieldFromDefense(),
            'debris_deuterium' => (bool)$this->settings->debrisFieldDeuteriumOn(),
            'max_moon_chance' => $this->settings->maximumMoonChance(),
            'defense_repair_rate' => $this->settings->defenseRepairRate(),
            'defense_repair_rate_engineer' => DefenseRepairService::repairRateWithEngineer($this->settings->defenseRepairRate()),
            'galaxies' => $this->settings->numberOfGalaxies(),
            'systems' => $this->settings->numberOfSystems(),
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
            ],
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
     * The player's own espionage reports for the picker, newest first.
     *
     * @param PlayerService $player
     * @param int $limit
     * @return list<array{key: string, label: string}>
     */
    public function ownReports(PlayerService $player, int $limit): array
    {
        $reportIds = Message::where('user_id', $player->getId())
            ->whereNotNull('espionage_report_id')
            ->orderByDesc('id')
            ->limit($limit)
            ->pluck('espionage_report_id');

        $reports = EspionageReport::whereIn('id', $reportIds)->orderByDesc('id')->get();

        $list = [];
        foreach ($reports as $report) {
            $key = $this->apiKeys->espionageReportKey($report);
            if ($key === null) {
                continue;
            }

            $list[] = [
                'key' => $key,
                'label' => '[' . $report->planet_galaxy . ':' . $report->planet_system . ':' . $report->planet_position . ']'
                    . ($report->planet_type === 3 ? ' ' . __('combatsimulator::t_combatsimulator.moon') : '')
                    . ' ' . ($report->player_info['player_name'] ?? '')
                    . ' - ' . $report->created_at?->format('d.m.Y H:i:s'),
            ];
        }

        return $list;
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
