<?php

namespace Tests\Unit\BattleEngine;

use Illuminate\Support\Facades\Date;
use OGame\Enums\CharacterClass;
use OGame\GameMissions\BattleEngine\Models\AttackerFleet;
use OGame\GameMissions\BattleEngine\Models\BattleResult;
use OGame\GameMissions\BattleEngine\Models\DefenderFleet;
use OGame\GameMissions\BattleEngine\PhpBattleEngine;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Resources;
use OGame\Services\ObjectService;
use Tests\UnitTestCase;

/**
 * The Discoverer loots 75% only from inactive players, 50% otherwise.
 */
class DiscovererLootTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createAndSetPlanetModel([
            'metal' => 10000,
            'crystal' => 10000,
            'deuterium' => 0,
        ]);
        $this->createAndSetUserTechModel([]);
    }

    private function attack(CharacterClass $class, int $lastActivity): BattleResult
    {
        // Attacker and defender share the test player, so the class and activity apply to both.
        $user = $this->playerService->getUser();
        $user->character_class = $class->value;
        $user->time = (string)$lastActivity;

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 10);

        $attacker = new AttackerFleet();
        $attacker->units = $units;
        $attacker->player = $this->playerService;
        $attacker->fleetMissionId = 0;
        $attacker->ownerId = $this->playerService->getId();
        $attacker->cargoResources = new Resources(0, 0, 0, 0);
        $attacker->isInitiator = true;
        $attacker->fleetMission = null;

        $engine = new PhpBattleEngine([$attacker], $this->planetService, [DefenderFleet::fromPlanet($this->planetService)], $this->settingsService);

        return $engine->simulateBattle();
    }

    public function testDiscovererLoots75PercentFromInactivePlayer(): void
    {
        $result = $this->attack(CharacterClass::DISCOVERER, (int)Date::now()->subDays(8)->timestamp);
        $this->assertEquals(75, $result->lootPercentage);
        $this->assertEquals(7500, $result->loot->metal->get());
        $this->assertEquals(7500, $result->loot->crystal->get());
    }

    public function testDiscovererLoots50PercentFromActivePlayer(): void
    {
        $result = $this->attack(CharacterClass::DISCOVERER, (int)Date::now()->timestamp);
        $this->assertEquals(50, $result->lootPercentage);
        $this->assertEquals(5000, $result->loot->metal->get());
        $this->assertEquals(5000, $result->loot->crystal->get());
    }

    public function testOtherClassesLoot50PercentFromInactivePlayer(): void
    {
        $result = $this->attack(CharacterClass::GENERAL, (int)Date::now()->subDays(8)->timestamp);
        $this->assertEquals(50, $result->lootPercentage);
        $this->assertEquals(5000, $result->loot->metal->get());
    }
}
