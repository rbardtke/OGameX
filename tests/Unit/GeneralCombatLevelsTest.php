<?php

namespace Tests\Unit;

use OGame\Enums\CharacterClass;
use OGame\GameMissions\BattleEngine\Models\AttackerFleet;
use OGame\GameMissions\BattleEngine\Models\DefenderFleet;
use OGame\GameMissions\BattleEngine\PhpBattleEngine;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Resources;
use OGame\Services\ObjectService;
use Tests\UnitTestCase;

/**
 * The General fights with +2 weapon, shield and armour levels (live OGame, confidence: sim), and the
 * Deathstar does not get the General's speed bonus.
 */
class GeneralCombatLevelsTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createAndSetPlanetModel([]);
        $this->createAndSetUserTechModel([
            'weapon_technology' => 2,
            'shielding_technology' => 3,
            'armor_technology' => 1,
            'hyperspace_drive' => 7,
            'impulse_drive' => 5,
        ]);
    }

    private function setClass(CharacterClass|null $class): void
    {
        $this->playerService->getUser()->character_class = $class?->value;
    }

    public function testNonGeneralUsesResearchLevels(): void
    {
        $this->setClass(CharacterClass::COLLECTOR);
        $lightFighter = ObjectService::getUnitObjectByMachineName('light_fighter');

        // 50 + 20%, 10 + 30%, 4,000 + 10%.
        $this->assertEquals(60, $lightFighter->properties->attack->calculate($this->playerService)->totalValue);
        $this->assertEquals(13, $lightFighter->properties->shield->calculate($this->playerService)->totalValue);
        $this->assertEquals(4400, $lightFighter->properties->structural_integrity->calculate($this->playerService)->totalValue);
    }

    public function testGeneralGetsTwoExtraLevels(): void
    {
        $this->setClass(CharacterClass::GENERAL);
        $lightFighter = ObjectService::getUnitObjectByMachineName('light_fighter');

        // 50 + 40%, 10 + 50%, 4,000 + 30%.
        $this->assertEquals(70, $lightFighter->properties->attack->calculate($this->playerService)->totalValue);
        $this->assertEquals(15, $lightFighter->properties->shield->calculate($this->playerService)->totalValue);
        $this->assertEquals(5200, $lightFighter->properties->structural_integrity->calculate($this->playerService)->totalValue);

        // Defences get the levels too: Rocket Launcher 80 + 40%.
        $rocketLauncher = ObjectService::getUnitObjectByMachineName('rocket_launcher');
        $this->assertEquals(112, $rocketLauncher->properties->attack->calculate($this->playerService)->totalValue);
    }

    public function testBattleReportShowsTheExtraLevelsOnce(): void
    {
        $this->setClass(CharacterClass::GENERAL);

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);

        $attacker = new AttackerFleet();
        $attacker->units = $units;
        $attacker->player = $this->playerService;
        $attacker->fleetMissionId = 0;
        $attacker->ownerId = $this->playerService->getId();
        $attacker->cargoResources = new Resources(0, 0, 0, 0);
        $attacker->isInitiator = true;
        $attacker->fleetMission = null;

        $engine = new PhpBattleEngine([$attacker], $this->planetService, [DefenderFleet::fromPlanet($this->planetService)], $this->settingsService);
        $result = $engine->simulateBattle();

        $this->assertEquals(4, $result->attackerWeaponLevel);
        $this->assertEquals(5, $result->attackerShieldLevel);
        $this->assertEquals(3, $result->attackerArmorLevel);
        $this->assertEquals(4, $result->defenderWeaponLevel);
    }

    public function testGeneralSpeedBonusExcludesDeathstar(): void
    {
        $this->setClass(CharacterClass::GENERAL);

        // Deathstar 100 + 7 · 30% = 310, no General bonus.
        $deathstar = ObjectService::getUnitObjectByMachineName('deathstar');
        $this->assertEquals(310, $deathstar->properties->speed->calculate($this->playerService)->totalValue);

        // Battleship 10,000 + 7 · 30% + 100% (General) = 41,000.
        $battleship = ObjectService::getUnitObjectByMachineName('battle_ship');
        $this->assertEquals(41000, $battleship->properties->speed->calculate($this->playerService)->totalValue);
    }
}
