<?php

namespace Tests\Unit;

use Illuminate\Contracts\Container\BindingResolutionException;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameMissions\BattleEngine\Models\AttackerFleet;
use OGame\GameMissions\BattleEngine\Models\DefenderFleet;
use OGame\GameMissions\BattleEngine\PhpBattleEngine;
use OGame\GameMissions\BattleEngine\RustBattleEngine;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Resources;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Test that the Hamill Manoeuvre (Light Fighter vs Deathstar) works correctly.
 */
class HamillManoeuvreTest extends IsolatedAccountTestCase
{
    protected int $userPlanetAmount = 2;

    /**
     * Set up the test - create a second planet for battle testing.
     *
     * @throws BindingResolutionException
     */
    protected function setUp(): void
    {
        parent::setUp();

        // Create a second planet for the same user to act as defender
        $planetServiceFactory = resolve(PlanetServiceFactory::class);
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }

        // Determine a new planet position
        $coordinate = $planetServiceFactory->determineNewPlanetPosition();

        // Create the additional planet
        $this->secondPlanetService = $planetServiceFactory->createAdditionalPlanetForPlayer($player, $coordinate);
    }

    /**
     * Helper method to create a battle engine with the new multi-attacker architecture.
     *
     * @param UnitCollection $attackerFleet
     * @param PlayerService $player
     * @param PlanetService $defenderPlanet
     * @param SettingsService $settingsService
     * @return PhpBattleEngine
     */
    private function createBattleEngine(UnitCollection $attackerFleet, PlayerService $player, PlanetService $defenderPlanet, SettingsService $settingsService): PhpBattleEngine
    {
        // Create defenders array with planet's stationary forces
        $defenders = [DefenderFleet::fromPlanet($defenderPlanet)];

        // Convert UnitCollection to AttackerFleet for the new multi-attacker architecture
        $attacker = new AttackerFleet();
        $attacker->units = $attackerFleet;
        $attacker->player = $player;
        $attacker->fleetMissionId = 0; // 0 for test battles without a real fleet mission
        $attacker->ownerId = $player->getId();
        $attacker->cargoResources = new Resources(0, 0, 0, 0);
        $attacker->isInitiator = true;
        $attacker->fleetMission = null;

        return new PhpBattleEngine([$attacker], $defenderPlanet, $defenders, $settingsService);
    }

    /**
     * Test that General class Light Fighter can destroy a Deathstar with Hamill Manoeuvre.
     *
     * @throws BindingResolutionException
     */
    public function testHamillManoeuvreTriggersForGeneral(): void
    {
        // Set up General class player
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }
        $user = $player->getUser();
        $user->character_class = 2; // General class
        $user->save();

        // Set Hamill Manoeuvre probability to 100% for testing (1 in 1)
        $settingsService = app(SettingsService::class);
        $settingsService->set('hamill_manoeuvre_chance', 1);

        // Create defender planet with 1 Deathstar
        $defenderPlanet = $this->secondPlanetService;
        if ($defenderPlanet === null) {
            $this->fail('Second planet service not initialized.');
        }
        $defenderPlanet->addUnit('deathstar', 1);

        // Create attacker fleet with Light Fighters
        $attackerFleet = new UnitCollection();
        $attackerFleet->addUnit(ObjectService::getShipObjectByMachineName('light_fighter'), 100);

        // Create battle engine
        $battleEngine = $this->createBattleEngine($attackerFleet, $player, $defenderPlanet, $settingsService);

        // Run battle simulation
        $result = $battleEngine->simulateBattle();

        // Verify Hamill Manoeuvre triggered
        $this->assertTrue($result->hamillManoeuvreTriggered, 'Hamill Manoeuvre should have triggered');

        // Verify Deathstar was present at start
        $this->assertEquals(1, $result->defenderUnitsStart->getAmountByMachineName('deathstar'), 'Deathstar should be in starting units');

        // Verify Deathstar was counted as lost (Hamill Manoeuvre destroyed it)
        $this->assertGreaterThanOrEqual(1, $result->defenderUnitsLost->getAmountByMachineName('deathstar'), 'At least 1 Deathstar should be in lost units due to Hamill Manoeuvre');
    }

    /**
     * Test that non-General class cannot trigger Hamill Manoeuvre.
     *
     * @throws BindingResolutionException
     */
    public function testHamillManoeuvreDoesNotTriggerForNonGeneral(): void
    {
        // Set up Collector class player
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }
        $user = $player->getUser();
        $user->character_class = 1; // Collector class
        $user->save();

        // Set Hamill Manoeuvre probability to 100% for testing
        $settingsService = app(SettingsService::class);
        $settingsService->set('hamill_manoeuvre_chance', 1);

        // Create defender planet with 1 Deathstar
        $defenderPlanet = $this->secondPlanetService;
        if ($defenderPlanet === null) {
            $this->fail('Second planet service not initialized.');
        }
        $defenderPlanet->addUnit('deathstar', 1);

        // Create attacker fleet with Light Fighters
        $attackerFleet = new UnitCollection();
        $attackerFleet->addUnit(ObjectService::getShipObjectByMachineName('light_fighter'), 100);

        // Create battle engine
        $battleEngine = $this->createBattleEngine($attackerFleet, $player, $defenderPlanet, $settingsService);

        // Run battle simulation
        $result = $battleEngine->simulateBattle();

        // Verify Hamill Manoeuvre did NOT trigger
        $this->assertFalse($result->hamillManoeuvreTriggered, 'Hamill Manoeuvre should not trigger for non-General class');

        // Verify Deathstar is still present
        $this->assertEquals(1, $result->defenderUnitsStart->getAmountByMachineName('deathstar'), 'Deathstar should still be in starting units');
    }

    /**
     * Test that Hamill Manoeuvre requires Light Fighters to be present.
     *
     * @throws BindingResolutionException
     */
    public function testHamillManoeuvreRequiresLightFighters(): void
    {
        // Set up General class player
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }
        $user = $player->getUser();
        $user->character_class = 2; // General class
        $user->save();

        // Set Hamill Manoeuvre probability to 100% for testing
        $settingsService = app(SettingsService::class);
        $settingsService->set('hamill_manoeuvre_chance', 1);

        // Create defender planet with 1 Deathstar
        $defenderPlanet = $this->secondPlanetService;
        if ($defenderPlanet === null) {
            $this->fail('Second planet service not initialized.');
        }
        $defenderPlanet->addUnit('deathstar', 1);

        // Create attacker fleet WITHOUT Light Fighters (use Heavy Fighters instead)
        $attackerFleet = new UnitCollection();
        $attackerFleet->addUnit(ObjectService::getShipObjectByMachineName('heavy_fighter'), 100);

        // Create battle engine
        $battleEngine = $this->createBattleEngine($attackerFleet, $player, $defenderPlanet, $settingsService);

        // Run battle simulation
        $result = $battleEngine->simulateBattle();

        // Verify Hamill Manoeuvre did NOT trigger
        $this->assertFalse($result->hamillManoeuvreTriggered, 'Hamill Manoeuvre should not trigger without Light Fighters');

        // Verify Deathstar is still present
        $this->assertEquals(1, $result->defenderUnitsStart->getAmountByMachineName('deathstar'), 'Deathstar should still be in starting units');
    }

    /**
     * Test that Hamill Manoeuvre requires defender to have a Deathstar.
     *
     * @throws BindingResolutionException
     */
    public function testHamillManoeuvreRequiresDeathstar(): void
    {
        // Set up General class player
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }
        $user = $player->getUser();
        $user->character_class = 2; // General class
        $user->save();

        // Set Hamill Manoeuvre probability to 100% for testing
        $settingsService = app(SettingsService::class);
        $settingsService->set('hamill_manoeuvre_chance', 1);

        // Create defender planet WITHOUT Deathstar
        $defenderPlanet = $this->secondPlanetService;
        if ($defenderPlanet === null) {
            $this->fail('Second planet service not initialized.');
        }
        $defenderPlanet->addUnit('battle_ship', 10);

        // Create attacker fleet with Light Fighters
        $attackerFleet = new UnitCollection();
        $attackerFleet->addUnit(ObjectService::getShipObjectByMachineName('light_fighter'), 100);

        // Create battle engine
        $battleEngine = $this->createBattleEngine($attackerFleet, $player, $defenderPlanet, $settingsService);

        // Run battle simulation
        $result = $battleEngine->simulateBattle();

        // Verify Hamill Manoeuvre did NOT trigger
        $this->assertFalse($result->hamillManoeuvreTriggered, 'Hamill Manoeuvre should not trigger without Deathstar');
    }

    /**
     * Test that Hamill Manoeuvre only destroys ONE Deathstar.
     *
     * @throws BindingResolutionException
     */
    public function testHamillManoeuvreDestroysOnlyOneDeathstar(): void
    {
        // Set up General class player
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }
        $user = $player->getUser();
        $user->character_class = 2; // General class
        $user->save();

        // Set Hamill Manoeuvre probability to 100% for testing
        $settingsService = app(SettingsService::class);
        $settingsService->set('hamill_manoeuvre_chance', 1);

        // Create defender planet with 3 Deathstars
        $defenderPlanet = $this->secondPlanetService;
        if ($defenderPlanet === null) {
            $this->fail('Second planet service not initialized.');
        }
        $defenderPlanet->addUnit('deathstar', 3);

        // Create attacker fleet with Light Fighters
        $attackerFleet = new UnitCollection();
        $attackerFleet->addUnit(ObjectService::getShipObjectByMachineName('light_fighter'), 100);

        // Create battle engine
        $battleEngine = $this->createBattleEngine($attackerFleet, $player, $defenderPlanet, $settingsService);

        // Run battle simulation
        $result = $battleEngine->simulateBattle();

        // Verify Hamill Manoeuvre triggered
        $this->assertTrue($result->hamillManoeuvreTriggered, 'Hamill Manoeuvre should have triggered');

        // Verify all 3 Deathstars were present at start
        $this->assertEquals(3, $result->defenderUnitsStart->getAmountByMachineName('deathstar'), '3 Deathstars should be in starting units');

        // Verify exactly ONE Deathstar was lost due to Hamill Manoeuvre
        // (The test ensures only 1 is destroyed by Hamill Manoeuvre, not by battle)
        $this->assertEquals(1, $result->defenderUnitsLost->getAmountByMachineName('deathstar'), 'Exactly 1 Deathstar should be lost due to Hamill Manoeuvre');
    }

    /**
     * Both engines: the destroyed Deathstar does not fight, was there at the start and is lost. With nothing else to
     * defend the planet the attacker wins and takes loot.
     */
    public function testAttackerWinsWhenTheOnlyDefenderIsDestroyed(): void
    {
        foreach ([PhpBattleEngine::class, RustBattleEngine::class] as $engine) {
            [$settings, $attacker, $defenderPlanet] = $this->generalAgainst(['deathstar' => 1]);
            $defenderPlanet->addResources(new Resources(10000, 10000, 10000, 0));

            $result = (new $engine([$attacker], $defenderPlanet, [DefenderFleet::fromPlanet($defenderPlanet)], $settings))->simulateBattle();

            $this->assertTrue($result->hamillManoeuvreTriggered, $engine);
            $this->assertCount(0, $result->rounds, $engine);
            $this->assertSame(1, $result->defenderUnitsStart->getAmountByMachineName('deathstar'), $engine);
            $this->assertSame(0, $result->defenderUnitsResult->getAmount(), $engine);
            $this->assertSame(1, $result->defenderUnitsLost->getAmountByMachineName('deathstar'), $engine);
            $this->assertSame(0, $result->attackerUnitsLost->getAmount(), $engine);
            $this->assertGreaterThan(0, $result->loot->sum(), $engine);

            $fleet = $result->defenderFleetResults[0];
            $this->assertSame(1, $fleet->unitsStart->getAmountByMachineName('deathstar'), $engine);
            $this->assertSame(1, $fleet->unitsLost->getAmountByMachineName('deathstar'), $engine);
            $this->assertTrue($fleet->completelyDestroyed, $engine);
            $defenderPlanet->removeUnit('deathstar', 1);
        }
    }

    /**
     * Both engines: the totals and the results per fleet agree, and the rounds are fought by the other units.
     */
    public function testTotalsAndFleetResultsAgree(): void
    {
        foreach ([PhpBattleEngine::class, RustBattleEngine::class] as $engine) {
            [$settings, $attacker, $defenderPlanet] = $this->generalAgainst(['deathstar' => 2, 'rocket_launcher' => 5]);

            $result = (new $engine([$attacker], $defenderPlanet, [DefenderFleet::fromPlanet($defenderPlanet)], $settings))->simulateBattle();

            $this->assertTrue($result->hamillManoeuvreTriggered, $engine);
            $this->assertNotEmpty($result->rounds, $engine);
            $fleet = $result->defenderFleetResults[0];
            foreach (['deathstar' => 2, 'rocket_launcher' => 5] as $unit => $amount) {
                $lost = $result->defenderUnitsLost->getAmountByMachineName($unit);
                $this->assertSame($amount, $result->defenderUnitsStart->getAmountByMachineName($unit), $engine . ' ' . $unit);
                $this->assertSame($amount - $lost, $result->defenderUnitsResult->getAmountByMachineName($unit), $engine . ' ' . $unit);
                $this->assertSame($amount, $fleet->unitsStart->getAmountByMachineName($unit), $engine . ' ' . $unit);
                $this->assertSame($lost, $fleet->unitsLost->getAmountByMachineName($unit), $engine . ' ' . $unit);
                $this->assertSame($amount - $lost, $fleet->unitsResult->getAmountByMachineName($unit), $engine . ' ' . $unit);
            }
            // Light Fighters cannot scratch the other Deathstar.
            $this->assertSame(1, $result->defenderUnitsLost->getAmountByMachineName('deathstar'), $engine);
            $defenderPlanet->removeUnit('deathstar', 2);
            $defenderPlanet->removeUnit('rocket_launcher', 5);
        }
    }

    /**
     * A General with 100 Light Fighters against a planet with these units; the manoeuvre always succeeds.
     *
     * @param array<string, int> $units
     * @return array{SettingsService, AttackerFleet, PlanetService}
     */
    private function generalAgainst(array $units): array
    {
        $player = $this->planetService->getPlayer();
        $defenderPlanet = $this->secondPlanetService;
        if ($player === null || $defenderPlanet === null) {
            $this->fail('Player or second planet not found.');
        }
        $player->getUser()->character_class = 2;
        $player->getUser()->save();
        $settings = app(SettingsService::class);
        $settings->set('hamill_manoeuvre_chance', 1);
        foreach ($units as $unit => $amount) {
            $defenderPlanet->addUnit($unit, $amount);
        }

        $attacker = new AttackerFleet();
        $attacker->units = new UnitCollection();
        $attacker->units->addUnit(ObjectService::getShipObjectByMachineName('light_fighter'), 100);
        $attacker->player = $player;
        $attacker->fleetMissionId = 0;
        $attacker->ownerId = $player->getId();
        $attacker->cargoResources = new Resources(0, 0, 0, 0);
        $attacker->isInitiator = true;
        $attacker->fleetMission = null;

        return [$settings, $attacker, $defenderPlanet];
    }
}
