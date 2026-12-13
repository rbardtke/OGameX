<?php

namespace Tests\Feature\Lifeform;

use OGame\Enums\CharacterClass;
use OGame\Enums\LifeformSpecies;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameMissions\BattleEngine\Models\AttackerFleet;
use OGame\GameMissions\BattleEngine\Models\DefenderFleet;
use OGame\GameMissions\BattleEngine\PhpBattleEngine;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Resources;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Fleet parts of the class enhancement (lifeform slot-18 research, 0.2% per level): the class bonuses on ship
 * speed, cargo and fuel are multiplied by (1 + enhancement); the General's extra combat levels are
 * floor(2 * (1 + enhancement)) (assumed). Mechan General Enhancement 0.4% per level (live); Rock'tal Collector
 * Enhancement 3rd-party.
 */
class LifeformClassFleetBonusTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $settings = resolve(SettingsService::class);
        $settings->set('lifeforms_enabled', 1);
        $settings->set('general_fuel_consumption_reduction', '0.5');
    }

    private function player(): PlayerService
    {
        return resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
    }

    private function setClass(CharacterClass $class): void
    {
        $user = $this->player()->getUser();
        $user->character_class = $class->value;
        $user->save();
    }

    private function stat(string $machineName, string $property): int
    {
        return ObjectService::getUnitObjectByMachineName($machineName)->properties->{$property}->calculate($this->player())->totalValue;
    }

    /**
     * General with Mechan General Enhancement 25 (+10% at 0.4% per level). Recycler cargo with Hyperspace Technology 3:
     * 20,000 + 3,000 + 20,000 * 20% * 1.1 = 27,400; Pathfinder 10,000 + 1,500 + 2,200 = 13,700.
     */
    public function test_general_recycler_and_pathfinder_cargo(): void
    {
        $this->setClass(CharacterClass::GENERAL);
        $this->playerSetResearchLevel('hyperspace_technology', 3);
        $this->assertSame(27000, $this->stat('recycler', 'capacity'));

        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->planetService->setLifeformLevel(13218, 25);

        $this->assertSame(27400, $this->stat('recycler', 'capacity'));
        $this->assertSame(13700, $this->stat('pathfinder', 'capacity'));
        // Transporters get no General bonus.
        $this->assertSame(28750, $this->stat('large_cargo', 'capacity'));
    }

    /**
     * General with Mechan General Enhancement 25 (+10% at 0.4% per level): combat ship and recycler speed +100% * 1.1: Light Fighter
     * 12,500 + 13,750 = 26,250, Recycler 2,000 + 2,200 = 4,200. Fuel cut 50% * 1.1 = 55%: Heavy Fighter
     * floor(75 * 45 / 100) = 33. At level 18 (+7.2%) the cut is 53.6%: floor(75 * 46.4 / 100) = 34.
     */
    public function test_general_speed_and_fuel(): void
    {
        $this->setClass(CharacterClass::GENERAL);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->planetService->setLifeformLevel(13218, 25);

        $this->assertSame(26250, $this->stat('light_fighter', 'speed'));
        $this->assertSame(4200, $this->stat('recycler', 'speed'));
        $this->assertSame(33, $this->stat('heavy_fighter', 'fuel'));
        // Deathstar: no speed bonus, no fuel cut.
        $this->assertSame(100, $this->stat('deathstar', 'speed'));
        $this->assertSame(1, $this->stat('deathstar', 'fuel'));

        $this->planetService->setLifeformLevel(13218, 18);
        $this->assertSame(34, $this->stat('heavy_fighter', 'fuel'));
    }

    /**
     * General combat levels: floor(2 * (1 + enhancement)). Weapons 0: Light Fighter 50 + 2 levels = 60 at +10%;
     * 50 + 3 levels = 65 at +50% (level 125).
     */
    public function test_general_combat_levels(): void
    {
        $this->setClass(CharacterClass::GENERAL);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->planetService->setLifeformLevel(13218, 25);
        $this->assertSame(60, $this->stat('light_fighter', 'attack'));

        $this->planetService->setLifeformLevel(13218, 125);
        $this->assertSame(65, $this->stat('light_fighter', 'attack'));
        $this->assertSame(13, $this->stat('light_fighter', 'shield'));
        $this->assertSame(5200, $this->stat('light_fighter', 'structural_integrity'));
    }

    /**
     * Collector with Rock'tal Collector Enhancement 50 (+10%): transporter speed +100% * 1.1 and cargo +25% * 1.1.
     * Small Cargo speed 5,000 + 5,500 = 10,500; cargo 5,000 + 1,375 = 6,375. At level 37 (+7.4%): Large Cargo cargo
     * 25,000 + 6,712.5 -> 31,712; Small Cargo speed 5,000 + 5,370 = 10,370.
     */
    public function test_collector_transporter_speed_and_cargo(): void
    {
        $this->setClass(CharacterClass::COLLECTOR);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12218, 50);

        $this->assertSame(10500, $this->stat('small_cargo', 'speed'));
        $this->assertSame(6375, $this->stat('small_cargo', 'capacity'));

        $this->planetService->setLifeformLevel(12218, 37);
        $this->assertSame(31712, $this->stat('large_cargo', 'capacity'));
        $this->assertSame(10370, $this->stat('small_cargo', 'speed'));
    }

    /**
     * The battle report shows the same combat levels the fight uses: weapons 4 plus floor(2 * 1.5) = 3 General
     * levels at Mechan General Enhancement 125 (+50%), on both sides (attacker and defender are the same player).
     */
    public function test_general_battle_report_combat_levels(): void
    {
        $this->setClass(CharacterClass::GENERAL);
        $this->playerSetResearchLevel('weapon_technology', 4);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->planetService->setLifeformLevel(13218, 125);

        $player = $this->player();
        $planet = $player->planets->getById($this->planetService->getPlanetId());
        $this->assertInstanceOf(PlanetService::class, $planet);

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 1);

        $attacker = new AttackerFleet();
        $attacker->units = $units;
        $attacker->player = $player;
        $attacker->fleetMissionId = 0;
        $attacker->ownerId = $player->getId();
        $attacker->cargoResources = new Resources(0, 0, 0, 0);
        $attacker->isInitiator = true;
        $attacker->fleetMission = null;

        $engine = new PhpBattleEngine([$attacker], $planet, [DefenderFleet::fromPlanet($planet)], resolve(SettingsService::class));
        $result = $engine->simulateBattle();

        $this->assertSame(7, $result->attackerWeaponLevel);
        $this->assertSame(7, $result->defenderWeaponLevel);
        $this->assertSame(3, $result->attackerShieldLevel);
        $this->assertSame(3, $result->defenderArmorLevel);
    }
}
