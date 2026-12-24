<?php

namespace Tests\Feature\FleetDispatch;

use Exception;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Enums\CharacterClass;
use OGame\Enums\LifeformSpecies;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameMessages\ExpeditionGainDarkMatter;
use OGame\GameMessages\ExpeditionGainResources;
use OGame\GameMessages\ExpeditionGainShips;
use OGame\GameMissions\ExpeditionMission;
use OGame\GameMissions\Models\ExpeditionOutcomeType;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\BattleReport;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Highscore;
use OGame\Models\Message;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\DarkMatterService;
use OGame\Services\DarkMatterTransactionService;
use OGame\Services\FleetMissionService;
use OGame\Services\MessageService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use ReflectionMethod;
use Tests\FleetDispatchTestCase;
use Tests\OverridesModuleStatuses;

/**
 * Test that fleet dispatch works as expected for expedition missions.
 */
class FleetDispatchExpeditionTest extends FleetDispatchTestCase
{
    // The lifeform bonus tests need lifeforms: the Lifeform module stays on even when the fixture switches it off.
    use OverridesModuleStatuses;

    protected function moduleStatuses(): array
    {
        return ['Lifeform' => true];
    }

    /**
     * @var int The mission type for the test.
     */
    protected int $missionType = 15;

    /**
     * @var string The mission name for the test, displayed in UI.
     */
    protected string $missionName = 'Expedition';

    /**
     * Prepare the planet for the test, so it has the required buildings and research.
     *
     * @return void
     */
    protected function basicSetup(): void
    {
        $this->planetAddUnit('large_cargo', 5000);
        $this->planetAddUnit('espionage_probe', 1);

        // Set astrophysics research level to 1 to allow expeditions.
        $this->playerSetResearchLevel('astrophysics', 1);
        // Set computer technology to a high enough level to allow enough concurrent fleets.
        $this->playerSetResearchLevel('computer_technology', 10);

        // Set the fleet and economy speed to 1x for this test.
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);
        $settingsService->set('fleet_speed_war', 1);
        $settingsService->set('fleet_speed_holding', 1);
        $settingsService->set('fleet_speed_peaceful', 1);
        $this->planetAddResources(new Resources(0, 0, 100000, 0));
    }

    /**
     * Get the current planet's player, failing the test if it is null.
     */
    private function planetPlayer(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Planet has no player.');
        }

        return $player;
    }

    protected function messageCheckMissionArrival(): void
    {
        // Assert that message has been sent to player and contains the correct information.
        $this->assertMessageReceivedAndContains('fleets', 'expeditions', [
            'Expedition report',
        ]);
    }

    protected function messageCheckMissionReturn(): void
    {
        // Assert that message has been sent to player and contains the correct information.
        $this->assertMessageReceivedAndContains('fleets', 'other', [
            'Your fleet is returning from',
            $this->planetService->getPlanetName(),
        ]);
    }

    /**
     * Assert that check request to dispatch fleet to own planet fails with expedition mission.
     */
    public function testFleetCheckToOwnPlanetError(): void
    {
        $this->basicSetup();
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1);
        $this->fleetCheckToSecondPlanet($unitCollection, false);
    }

    /**
     * Assert that check request to dispatch fleet to planet of other player fails with expedition mission.
     */
    public function testFleetCheckToForeignPlanetError(): void
    {
        $this->basicSetup();
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1);
        $this->fleetCheckToOtherPlayer($unitCollection, false);
    }

    /**
     * Assert that check request to dispatch fleet to position 16 fails if user has expedition level 0.
     */
    public function testFleetCheckToPosition16Error(): void
    {
        $this->basicSetup();

        // Set astrophysics research level to 0 to disallow expeditions.
        $this->playerSetResearchLevel('astrophysics', 0);

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1);
        $this->fleetCheckToPosition16($unitCollection, false);
    }

    /**
     * Assert that check request to dispatch fleet to position 16 succeeds with expedition mission.
     */
    public function testFleetCheckToPosition16Success(): void
    {
        $this->basicSetup();
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1);
        $this->fleetCheckToPosition16($unitCollection, true);
    }

    /**
     * Assert that expedition cannot target debris fields.
     */
    public function testFleetCheckToPosition16DebrisFieldFails(): void
    {
        $this->basicSetup();
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1);

        $currentPlanetCoords = $this->planetService->getPlanetCoordinates();
        $coordinates = new Coordinate($currentPlanetCoords->galaxy, $currentPlanetCoords->system, 16);
        $this->checkTargetFleet($coordinates, $unitCollection, PlanetType::DebrisField, false);
    }

    /**
     * Test that max expedition slots restriction works correctly based on astrophysics level.
     */
    public function testMaxExpeditionSlotsRestriction(): void
    {
        $this->basicSetup();

        // Set astrophysics to level 1 (default from basicSetup)
        $this->playerSetResearchLevel('astrophysics', 1);

        // First expedition should succeed
        $this->sendTestExpedition();
        $this->assertEquals(1, $this->planetPlayer()->getExpeditionSlotsInUse(), 'Expedition slots in use should be 1 after first expedition');

        // Second expedition should fail due to max expedition slots restriction
        $this->sendTestExpedition(false);
        $this->assertEquals(1, $this->planetPlayer()->getExpeditionSlotsInUse(), 'Expedition mission has been created but should have been rejected due to max expedition slots restriction (astrophysics level 1)');

        // Upgrade astrophysics to level 4 to allow 2 expedition slots
        $this->playerSetResearchLevel('astrophysics', 4);

        // Now second expedition should succeed
        $this->sendTestExpedition();
        $this->assertEquals(2, $this->planetPlayer()->getExpeditionSlotsInUse(), 'Expedition slots in use should be 2 after second expedition');
    }

    /**
     * Test that current expedition slots in use is calculated correctly.
     */
    public function testCurrentExpeditionSlotsInUse(): void
    {
        $this->basicSetup();

        // Set astrophysics to level 9 to allow 3 expedition slots
        $this->playerSetResearchLevel('astrophysics', 9);

        // Send first expedition
        $this->sendTestExpedition();
        $this->assertEquals(1, $this->planetPlayer()->getExpeditionSlotsInUse(), 'Expedition slots in use should be 1 after first expedition');

        // Send second expedition
        $this->sendTestExpedition();
        $this->assertEquals(2, $this->planetPlayer()->getExpeditionSlotsInUse(), 'Expedition slots in use should be 2 after second expedition');

        // Send third expedition
        $this->sendTestExpedition();
        $this->assertEquals(3, $this->planetPlayer()->getExpeditionSlotsInUse(), 'Expedition slots in use should be 3 after third expedition');

        // Increase time by 10 hours to ensure all expeditions are done
        $this->travel(10)->hours();

        // Do a request to trigger the update logic
        $response = $this->get('/overview');
        $response->assertStatus(200);

        // Ensure that the expedition slots in use are updated correctly
        $this->assertEquals(0, $this->planetPlayer()->getExpeditionSlotsInUse(), 'Expedition slots in use should be 0 after all expeditions are done');
    }

    /**
     * Verify that an active mission also shows the (not yet existing) return trip in the fleet event list.
     * @throws Exception
     */
    public function testDispatchFleetReturnShown(): void
    {
        $this->basicSetup();

        // Send the expedition mission.
        $this->sendTestExpedition(true);

        // The eventbox should show 1 mission.
        $response = $this->get('/ajax/fleet/eventbox/fetch');
        $response->assertStatus(200);
        $response->assertJsonFragment(['friendly' => 1]);
        // The event list should show 3 missions (the parent, the parent + arrival time, and the to-be-created return trip)
        $response = $this->get('/ajax/fleet/eventlist/fetch');
        $response->assertStatus(200);

        // We should see the mission name and the return mission name in the event list.
        $response->assertSee($this->missionName);
        $response->assertSee($this->missionName .  ' (R)');

        // Assert that we see two arrival missions (initial arrival and time_holding) and one return mission
        $content = (string)$response->getContent();
        $this->assertNotEmpty($content, 'Fleet event list content is null');
        $this->assertEquals(2, substr_count($content, 'data-return-flight="false"'), 'Should see two parent mission rows');
        $this->assertEquals(1, substr_count($content, 'data-return-flight="true"'), 'Should see one return mission row');

        // Cancel the fleet mission, so it doesn't interfere with other tests.
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $fleetMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($fleetMission === null) {
            $this->fail('No active fleet mission found.');
        }
        $fleetMissionService->cancelMission($fleetMission);
    }

    /**
     * Test that recalling an expedition during travel results in return time equal to time traveled.
     * This verifies the fix for bug #920 where recalled expeditions would include hold time in return trip.
     *
     * @return void
     * @throws Exception
     */
    public function testDispatchFleetRecallDuringTravel(): void
    {
        $this->basicSetup();

        // Send the expedition mission
        $this->sendTestExpedition(true);

        // Get the fleet mission
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $parentMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($parentMission === null) {
            $this->fail('No active fleet mission found.');
        }

        // Record when the mission departed
        $departureTime = (int)$parentMission->time_departure;
        $travelTime = $parentMission->time_arrival - $parentMission->time_departure;
        $holdingTime = $parentMission->time_holding;

        // Verify the expedition has holding time (should be at least 1 hour)
        $this->assertGreaterThan(0, $holdingTime, 'Expedition should have holding time set');

        // Wait for 5 seconds of travel time
        $this->travel(5)->seconds();

        // Recall the fleet after 5 seconds
        $currentTime = (int)Date::now()->timestamp;
        $fleetMissionService->cancelMission($parentMission);

        // Reload the fleet mission service
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);

        // Get the return mission
        $returnMission = $fleetMissionService->getFleetMissionByParentId($parentMission->id, false);
        $this->assertNotNull($returnMission, 'Return mission should be created after recall');

        // Calculate expected return time
        // The fleet has been traveling for approximately 5 seconds, so it should take approximately 5 seconds to return
        $timeAlreadyTraveled = $currentTime - $departureTime;
        $expectedReturnTime = $currentTime + $timeAlreadyTraveled;

        // Allow 2 second tolerance for processing time
        $this->assertEqualsWithDelta(
            $expectedReturnTime,
            $returnMission->time_arrival,
            2,
            'Return mission should arrive at current_time + time_already_traveled (not including hold time)'
        );

        // Verify that the return time does NOT include the holding time
        // If the bug were present, the return time would be: current_time + time_traveled + holding_time
        $buggyReturnTime = $currentTime + $timeAlreadyTraveled + $holdingTime;
        $this->assertNotEquals(
            $buggyReturnTime,
            $returnMission->time_arrival,
            'Return mission should NOT include holding time when recalled'
        );
    }

    /**
     * Send an expedition mission to position 16 with only espionage units.
     *
     * @return void
     */
    public function testExpeditionWithOnlyEspionageUnits(): void
    {
        $this->basicSetup();
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('espionage_probe'), 1);

        // The fleet check should succeed
        $this->fleetCheckToPosition16($unitCollection, true);

        // But the fleet dispatch should fail
        $this->sendMissionToPosition16($unitCollection, new Resources(1, 1, 0, 0), false);
    }

    /**
     * Send an expedition mission expecting failed mission result.
     *
     * @return void
     */
    public function testExpeditionWithFailedResult(): void
    {
        $this->basicSetup();

        // Get the number of ships before the expedition.
        $initialShipCount = $this->planetService->getShipUnits()->getAmount();

        // Enable only the "failed" expedition outcome.
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::Failed]);

        // Send the expedition mission.
        $this->sendTestExpedition(true);

        // Wait for the mission to complete.
        $this->travel(10)->hours();

        // Load the planet again to get the latest state.
        $this->get('/overview');
        $this->planetService->reloadPlanet();

        // Assert that we still have the same number of ships on the planet as before we started the expedition.
        $this->assertEquals($initialShipCount, $this->planetService->getShipUnits()->getAmount());

        // Assert that the mission failed.
        $this->assertMessageReceivedAndContains('fleets', 'expeditions', [
            'Expedition Result',
        ]);
    }

    /**
     * Test that expedition return mission timing correctly includes holding time.
     * This verifies the fix for the bug where return trips would complete instantly
     * because the start time was set to parent arrival instead of parent arrival + holding time.
     *
     * @return void
     */
    public function testExpeditionReturnMissionTimingIncludesHoldingTime(): void
    {
        $this->basicSetup();

        // Enable only the "failed" expedition outcome to avoid delay/speedup complications.
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::Failed]);

        // Send the expedition mission.
        $this->sendTestExpedition(true);

        // Get the parent mission.
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $parentMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($parentMission === null) {
            $this->fail('No active fleet mission found.');
        }

        // Verify the parent mission has holding time set (expeditions should have at least 1 hour).
        $this->assertGreaterThan(0, $parentMission->time_holding, 'Expedition mission should have holding time set');
        $this->assertGreaterThanOrEqual(3600, $parentMission->time_holding, 'Expedition holding time should be at least 1 hour (3600 seconds)');

        // Calculate expected return mission start time (parent arrival + holding time).
        $expectedReturnStartTime = $parentMission->time_arrival + $parentMission->time_holding;
        $parentMissionId = $parentMission->id;
        $travelTime = $parentMission->time_arrival - $parentMission->time_departure;
        $holdingTime = $parentMission->time_holding;

        // Advance time to expedition arrival + holding time + 1 second to ensure arrival is fully processed.
        // This ensures the expedition has completed and return mission has been created.
        $this->travel($travelTime + $holdingTime + 1)->seconds();

        // Trigger update to process the arrival and create the return mission.
        $this->get('/overview');

        // Reload service to get updated missions.
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);

        // Get the return mission that should have been created.
        $returnMission = $fleetMissionService->getFleetMissionByParentId($parentMissionId, false);

        // Verify return mission was created.
        $this->assertNotNull($returnMission, 'Return mission should be created after expedition arrival');

        // Verify return mission start time equals parent arrival + holding time.
        // This is the key assertion - the return mission should start AFTER the holding time.
        $this->assertEquals(
            $expectedReturnStartTime,
            $returnMission->time_departure,
            'Return mission start time should equal parent arrival + holding time (not just arrival time)'
        );

        // Verify return mission arrival time is calculated correctly.
        $expectedReturnArrivalTime = $expectedReturnStartTime + ($parentMission->time_arrival - $parentMission->time_departure);
        $this->assertEquals(
            $expectedReturnArrivalTime,
            $returnMission->time_arrival,
            'Return mission arrival time should be calculated from the correct start time'
        );

        // Verify return mission is not processed (not auto-completed).
        $this->assertEquals(0, $returnMission->processed, 'Return mission should not be auto-completed immediately after creation');
    }

    /**
     * A fleet above the expedition point cap finds f × cap metal: 1000 large cargos are 60,000
     * points, a top score of 100M caps them at 25,000, so a normal find with f = 50 is worth
     * 1,250,000 metal (625,000 crystal or 416,666 deuterium).
     *
     * @return void
     */
    public function testExpeditionWithGainResourcesResultHighPoints(): void
    {
        $this->basicSetup();

        // Enable only the "gain resources" expedition outcome.
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainResources]);

        // Set all existing highscores to 0 for this test.
        Highscore::query()->update(['general' => 0]);

        // Create a highscore record with 100.000.000 points to test max resource find.
        $highscore = Highscore::create([
            'player_id' => $this->planetPlayer()->getId(),
            'general' => 100000000,
        ]);
        $highscore->save();

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1000);
        $missionId = $this->sendExpeditionAndGetMissionId($units);

        // Pin the roll to the top of the normal range; the top score comes from the highscore table.
        $this->bindForcedExpeditionFindVariant('normal', 50);

        $this->processExpedition();

        // Delete the highscore record to not interfere with other tests.
        $highscore->delete();

        $this->assertResourceFind(1250000, $this->getFoundResources($missionId));

        // Assert that the expedition message contains the correct information.
        $this->assertMessageReceivedAndContains('fleets', 'expeditions', [
            'Expedition Result',
            'have been captured',
        ]);
    }

    /**
     * A fleet below the expedition point cap finds f × its own points: 4 large cargos are 240
     * points, so a normal find with f = 50 is worth 12,000 metal whatever the top score.
     *
     * @return void
     */
    public function testExpeditionWithGainResourcesResultSmallFleet(): void
    {
        $this->basicSetup();

        // Enable only the "gain resources" expedition outcome.
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainResources]);

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 4);
        $missionId = $this->sendExpeditionAndGetMissionId($units);

        $this->bindForcedExpeditionFindVariant('normal', 50, 100000000);

        $this->processExpedition();

        $this->assertResourceFind(12000, $this->getFoundResources($missionId));
    }

    /**
     * With a top score below 10,000 the cap is 200 expedition points: 1000 large cargos then find
     * at most 200 × f, i.e. 10,000 metal for a normal find with f = 50.
     *
     * @return void
     */
    public function testExpeditionWithGainResourcesResultLowPoints(): void
    {
        $this->basicSetup();

        // Enable only the "gain resources" expedition outcome.
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainResources]);

        // Set all existing highscores to 0 for this test.
        Highscore::query()->update(['general' => 0]);

        // Create a highscore record with only 1 point.
        $highscore = Highscore::create([
            'player_id' => $this->planetPlayer()->getId(),
            'general' => 1,
        ]);
        $highscore->save();

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1000);
        $missionId = $this->sendExpeditionAndGetMissionId($units);

        $this->bindForcedExpeditionFindVariant('normal', 50);

        $this->processExpedition();

        // Delete the highscore record to not interfere with other tests.
        $highscore->delete();

        $this->assertResourceFind(10000, $this->getFoundResources($missionId));
    }

    /**
     * Without a forced roll, a resource find stays within the bounds of the find formula:
     * 1000 large cargos at the 25,000 point cap find between 10 × 25,000 / 3 deuterium (smallest
     * normal find) and 200 × 25,000 metal (largest huge find).
     */
    public function testExpeditionGainResourcesWithinFormulaBounds(): void
    {
        $this->basicSetup();
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainResources]);

        Highscore::query()->update(['general' => 0]);
        $highscore = Highscore::create([
            'player_id' => $this->planetPlayer()->getId(),
            'general' => 100000000,
        ]);

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1000);
        $missionId = $this->sendExpeditionAndGetMissionId($units);

        $this->processExpedition();
        $highscore->delete();

        $found = $this->getFoundResources($missionId);
        $total = $found['metal'] + $found['crystal'] + $found['deuterium'];
        $this->assertGreaterThanOrEqual(83333, $total);
        $this->assertLessThanOrEqual(5000000, $total);
        // The metal value of the find is a whole multiple of the 25,000 capped points.
        $metalValue = $found['metal'] + 2 * $found['crystal'] + 3 * $found['deuterium'];
        $this->assertGreaterThanOrEqual(249998, $metalValue);
        $this->assertLessThanOrEqual(5000000, $metalValue);
    }

    /**
     * A Pathfinder in the fleet doubles the find: 1000 large cargos and 1 Pathfinder at the 25,000
     * point cap find 2 × 10 × 25,000 = 500,000 metal on a normal find with f = 10.
     */
    public function testExpeditionGainResourcesPathfinderDoublesFind(): void
    {
        $this->basicSetup();
        $this->planetAddUnit('pathfinder', 1);
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainResources]);

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1000);
        $units->addUnit(ObjectService::getUnitObjectByMachineName('pathfinder'), 1);
        $missionId = $this->sendExpeditionAndGetMissionId($units);

        $this->bindForcedExpeditionFindVariant('normal', 10, 100000000);

        $this->processExpedition();

        $this->assertResourceFind(500000, $this->getFoundResources($missionId));
    }

    /**
     * Every class gets the economy speed on finds (since OGame 13.1.0): a General at economy
     * speed 4 with 1000 large cargos at the 25,000 point cap finds 10 × 25,000 × 4 = 1,000,000
     * metal on a normal find with f = 10.
     */
    public function testExpeditionGainResourcesEconomySpeedForEveryClass(): void
    {
        $this->basicSetup();
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainResources]);
        $user = $this->planetPlayer()->getUser();
        $user->character_class = CharacterClass::GENERAL->value;
        $user->save();

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1000);
        $missionId = $this->sendExpeditionAndGetMissionId($units);

        resolve(SettingsService::class)->set('economy_speed', 4);
        $this->bindForcedExpeditionFindVariant('normal', 10, 100000000);
        try {
            $this->processExpedition();
        } finally {
            resolve(SettingsService::class)->set('economy_speed', 1);
        }

        $this->assertResourceFind(1000000, $this->getFoundResources($missionId));
    }

    /**
     * The Discoverer gets (1 + explorer bonus) × economy speed: 10 × 25,000 × 1.5 × 4 = 1,500,000
     * metal by default, and 10 × 25,000 × 2 × 4 = 2,000,000 with the bonus set to 1.0.
     */
    public function testExpeditionGainResourcesDiscovererFactor(): void
    {
        $this->basicSetup();
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainResources]);
        $user = $this->planetPlayer()->getUser();
        $user->character_class = CharacterClass::DISCOVERER->value;
        $user->save();

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 500);
        $firstMissionId = $this->sendExpeditionAndGetMissionId($units);

        resolve(SettingsService::class)->set('economy_speed', 4);
        $this->bindForcedExpeditionFindVariant('normal', 10, 100000000);
        try {
            $this->processExpedition();
        } finally {
            resolve(SettingsService::class)->set('economy_speed', 1);
        }

        $this->assertResourceFind(1500000, $this->getFoundResources($firstMissionId));

        // Second expedition with the Discoverer bonus raised to 100%.
        $this->travel(10)->hours();
        $this->get('/overview');
        $settings = resolve(SettingsService::class);
        $settings->set('economy_speed', 1);
        $this->sendMissionToPosition16($units, new Resources(1, 1, 0, 0), true);
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $secondMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->where('mission_type', 15)->where('parent_id', null)->first();
        if ($secondMission === null) {
            $this->fail('No second expedition mission found.');
        }

        $settings = resolve(SettingsService::class);
        $settings->set('economy_speed', 4);
        $settings->set('explorer_bonus_increased_expedition_outcome', '1.0');
        $this->bindForcedExpeditionFindVariant('normal', 10, 100000000);
        try {
            $this->processExpedition();
        } finally {
            $settings = resolve(SettingsService::class);
            $settings->set('explorer_bonus_increased_expedition_outcome', '0.5');
            $settings->set('economy_speed', 1);
        }

        $this->assertResourceFind(2000000, $this->getFoundResources($secondMission->id));
    }

    /**
     * Lifeform research raises resource finds (per level live; the multiplicative structure 3rd-party): Enhanced
     * Sensor Technology 50 and Sixth Sense 25 (Kaelesh, XP 0) are +10% + 5%. A General with 1000 large cargos at the
     * 25,000 point cap finds 10 × 25,000 × 1.15 = 287,500 metal on a normal find with f = 10.
     */
    public function testExpeditionGainResourcesLifeformBonus(): void
    {
        $this->basicSetup();
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainResources]);
        $user = $this->planetPlayer()->getUser();
        $user->character_class = CharacterClass::GENERAL->value;
        $user->save();
        $this->planetService->setLifeformSpecies(LifeformSpecies::Kaelesh);
        $this->planetService->setLifeformLevel(14205, 50);
        $this->planetService->setLifeformLevel(14211, 25);

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1000);
        $missionId = $this->sendExpeditionAndGetMissionId($units);

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->bindForcedExpeditionFindVariant('normal', 10, 100000000);
        $this->processExpedition();

        $this->assertResourceFind(287500, $this->getFoundResources($missionId));
    }

    /**
     * Telekinetic Tractor Beam 50 (Kaelesh, XP 0): ship finds +10% (3rd-party structure). 1000 large cargos at the
     * cap, f = 10: ships worth 10 × 25,000 / 2 × 1.1 = 137,500.
     */
    public function testExpeditionShipFindValueLifeformBonus(): void
    {
        $this->basicSetup();
        $user = $this->planetPlayer()->getUser();
        $user->character_class = CharacterClass::GENERAL->value;
        $user->save();
        $this->planetService->setLifeformSpecies(LifeformSpecies::Kaelesh);
        $this->planetService->setLifeformLevel(14204, 50);

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1000);
        $missionId = $this->sendExpeditionAndGetMissionId($units);

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->bindForcedExpeditionFindVariant('normal', 10, 100000000);
        $mission = app(ExpeditionMission::class);
        $value = (new ReflectionMethod(ExpeditionMission::class, 'determineShipFindValue'))
            ->invoke($mission, FleetMission::findOrFail($missionId), 10);

        $this->assertSame(137500, $value);
    }

    /**
     * Gravitation Sensors 100 (Kaelesh, XP 0): dark matter finds +10% (assumed structure). A 350 Dark Matter package
     * becomes 385.
     */
    public function testExpeditionGainDarkMatterLifeformBonus(): void
    {
        $this->basicSetup();
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainDarkMatter]);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Kaelesh);
        $this->planetService->setLifeformLevel(14215, 100);

        $initialUser = User::find($this->planetPlayer()->getId());
        if ($initialUser === null) {
            $this->fail('User not found.');
        }
        $initialDarkMatter = $initialUser->dark_matter;

        $this->sendTestExpedition(true);

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->bindForcedExpeditionFindVariant('normal', 10);
        $this->app->bind(DarkMatterService::class, function ($app) {
            return new class ($app->make(DarkMatterTransactionService::class), $app->make(SettingsService::class)) extends DarkMatterService {
                public function calculateExpeditionReward(string $findSize): int
                {
                    return 350;
                }
            };
        });
        $this->processExpedition();

        $user = User::find($this->planetPlayer()->getId());
        if ($user === null) {
            $this->fail('User not found.');
        }
        $this->assertSame(385, $user->dark_matter - $initialDarkMatter);
    }

    /**
     * Telekinetic Drive 100 (Kaelesh, XP 0): expedition fleets fly with +10% of each ship's base speed (live per
     * level). 100 large cargos: speed + 750, and the flight time follows from that speed; the fleet page gets the
     * same expedition speed from the check-target call.
     */
    public function testExpeditionFlightSpeedTelekineticDrive(): void
    {
        $this->basicSetup();
        $this->planetService->setLifeformSpecies(LifeformSpecies::Kaelesh);
        $this->planetService->setLifeformLevel(14210, 100);

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 100);
        $missionId = $this->sendExpeditionAndGetMissionId($units);
        $mission = FleetMission::findOrFail($missionId);

        $player = $this->planetPlayer();
        $speed = ObjectService::getUnitObjectByMachineName('large_cargo')->properties->speed->calculate($player);
        $expeditionSpeed = $speed->totalValue + intdiv($speed->rawValue, 10);
        // No drive research: 7,500 and 7,500 + 750.
        $this->assertSame(7500, $speed->totalValue);
        $this->assertSame(8250, $expeditionSpeed);
        $coordinates = $this->planetService->getPlanetCoordinates();
        $target = new Coordinate($coordinates->galaxy, $coordinates->system, 16);
        $distance = resolve(FleetMissionService::class, ['player' => $player])->calculateFleetMissionDistance($this->planetService, $target);
        $expected = (int)max(round(35000 / 10 * sqrt($distance * 10 / $expeditionSpeed) + 10), 1);
        $withoutBonus = (int)max(round(35000 / 10 * sqrt($distance * 10 / $speed->totalValue) + 10), 1);

        $this->assertSame($expected, $mission->time_arrival - $mission->time_departure);
        $this->assertLessThan($withoutBonus, $expected);

        $response = $this->post('/ajax/fleet/dispatch/check-target', [
            '_token' => csrf_token(),
            'galaxy' => $target->galaxy,
            'system' => $target->system,
            'position' => 16,
            'type' => PlanetType::Planet->value,
        ]);
        $response->assertStatus(200);
        $this->assertSame($expeditionSpeed, $response->json('shipsData.203.expeditionSpeed'));
        $this->assertSame($speed->totalValue, $response->json('shipsData.203.speed'));
    }

    /**
     * Send an expedition mission expecting failed mission result.
     *
     * @return void
     */
    public function testExpeditionWithGainShipsResult(): void
    {
        $this->basicSetup();

        // Get the number of ships before the expedition.
        $initialShipCount = $this->planetService->getShipUnits()->getAmount();

        // Enable only the "gain ships" expedition outcome.
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainShips]);

        // Send the expedition mission.
        $this->sendTestExpedition(true);

        // Wait for the mission to complete.
        $this->travel(10)->hours();

        // Load the planet again to get the latest state.
        $this->get('/overview');
        $this->planetService->reloadPlanet();

        // Assert that we now have more ships on the planet than before we started the expedition.
        $this->assertGreaterThan($initialShipCount, $this->planetService->getShipUnits()->getAmount());

        // Assert that the expedition message contains the correct information.
        $this->assertMessageReceivedAndContains('fleets', 'expeditions', [
            'Expedition Result',
            'The following ships are now part of the fleet',
        ]);
    }

    /**
     * Send an expedition mission expecting failed mission result.
     *
     * @return void
     */
    public function testExpeditionWithLossOfFleetResult(): void
    {
        $this->basicSetup();

        // Get the number of ships before the expedition.
        $initialShipCount = $this->planetService->getShipUnits()->getAmount();

        // Enable only the "loss of fleet" expedition outcome.
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::LossOfFleet]);

        // Send the expedition mission.
        $this->sendTestExpedition(true);

        // Wait for the mission to complete.
        $this->travel(10)->hours();

        // Load the planet again to get the latest state.
        $this->get('/overview');
        $this->planetService->reloadPlanet();

        // Assert that we now have less ships on the planet than before we started the expedition.
        $this->assertLessThan($initialShipCount, $this->planetService->getShipUnits()->getAmount());

        // Assert that the expedition message contains the correct information.
        $this->assertMessageReceivedAndContains('fleets', 'expeditions', [
            'Expedition Result',
        ]);
    }

    /**
     * Send an expedition mission expecting failed and delay result.
     *
     * @return void
     */
    public function testExpeditionWithFailedAndDelayResult(): void
    {
        $this->basicSetup();

        // Enable only the "failed and delay" expedition outcome.
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::FailedAndDelay]);

        // Send the expedition mission.
        $this->sendTestExpedition(true);

        // Get the mission ID.
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $originalMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($originalMission === null) {
            $this->fail('No active fleet mission found.');
        }

        // Wait for the mission to complete.
        $this->travel(10)->hours();

        // Load the planet again to get the latest state.
        $this->get('/overview');
        $this->planetService->reloadPlanet();

        // Get the return trip mission for the original mission
        // and assert that the return trip took longer than the original mission.
        $returnTripMission = $fleetMissionService->getFleetMissionByParentId($originalMission->id, false);
        $this->assertGreaterThan(($originalMission->time_arrival - $originalMission->time_departure), $returnTripMission->time_arrival - $returnTripMission->time_departure);

        // Assert that the expedition message contains the correct information.
        $this->assertMessageReceivedAndContains('fleets', 'expeditions', [
            'Expedition Result',
        ]);
    }

    /**
     * Send an expedition mission expecting failed and speedup result.
     *
     * @return void
     */
    public function testExpeditionWithFailedAndSpeedupResult(): void
    {
        $this->basicSetup();

        // Enable only the "failed and speedup" expedition outcome.
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::FailedAndSpeedup]);

        // Send the expedition mission.
        $this->sendTestExpedition(true);

        // Get the mission ID.
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $originalMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($originalMission === null) {
            $this->fail('No active fleet mission found.');
        }

        // Wait for the mission to complete.
        $this->travel(10)->hours();

        // Load the planet again to get the latest state.
        $this->get('/overview');
        $this->planetService->reloadPlanet();

        // Get the return trip mission for the original mission
        // and assert that the return trip took less time than the original mission.
        $returnTripMission = $fleetMissionService->getFleetMissionByParentId($originalMission->id, false);
        $this->assertLessThan(($originalMission->time_arrival - $originalMission->time_departure), $returnTripMission->time_arrival - $returnTripMission->time_departure);

        // Assert that the expedition message contains the correct information.
        $this->assertMessageReceivedAndContains('fleets', 'expeditions', [
            'Expedition Result',
        ]);
    }

    /**
     * Send an expedition mission to position 16.
     *
     * @param bool $assertStatus
     * @return void
     */
    protected function sendTestExpedition(bool $assertStatus = true): void
    {
        // Send fleet to position 16 for expedition
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1000);
        $this->sendMissionToPosition16($unitCollection, new Resources(1, 1, 0, 0), $assertStatus);
    }

    /**
     * Bind an ExpeditionMission subclass into the container that forces the expedition find
     * size roll (variant and whole-number factor f) and optionally the top player's score.
     *
     * IMPORTANT: this must be called before the mission is processed (via a /overview request),
     * which is when this binding takes effect.
     *
     * @param string $variant The find variant to force: 'normal', 'rare' or 'exceptional'.
     * @param int $f The whole-number find factor to force.
     * @param int|null $topScore Fixed top player score, or null to read it from the highscore table.
     */
    private function bindForcedExpeditionFindVariant(string $variant, int $f, int|null $topScore = null): void
    {
        $this->app->bind(ExpeditionMission::class, function ($app) use ($variant, $f, $topScore) {
            return new class (
                $app->make(FleetMissionService::class),
                $app->make(MessageService::class),
                $app->make(PlanetServiceFactory::class),
                $app->make(PlayerServiceFactory::class),
                $app->make(SettingsService::class),
                $variant,
                $f,
                $topScore
            ) extends ExpeditionMission {
                public function __construct(
                    FleetMissionService $fleetMissionService,
                    MessageService $messageService,
                    PlanetServiceFactory $planetServiceFactory,
                    PlayerServiceFactory $playerServiceFactory,
                    SettingsService $settings,
                    private readonly string $forcedVariant,
                    private readonly int $forcedF,
                    private readonly int|null $forcedTopScore
                ) {
                    parent::__construct($fleetMissionService, $messageService, $planetServiceFactory, $playerServiceFactory, $settings);
                }

                protected function selectExpeditionFindSize(): array
                {
                    return ['variant' => $this->forcedVariant, 'f' => $this->forcedF];
                }

                protected function getTopScore(): int
                {
                    return $this->forcedTopScore ?? parent::getTopScore();
                }
            };
        });
    }

    /**
     * Get the resources found on the return trip of the expedition, minus the 1 metal and
     * 1 crystal sent along by sendMissionToPosition16() in these tests.
     *
     * @param int $originalMissionId
     * @return array{metal: int, crystal: int, deuterium: int}
     */
    private function getFoundResources(int $originalMissionId): array
    {
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $returnTripMission = $fleetMissionService->getFleetMissionByParentId($originalMissionId, false);

        return [
            'metal' => (int)$returnTripMission->metal - 1,
            'crystal' => (int)$returnTripMission->crystal - 1,
            'deuterium' => (int)$returnTripMission->deuterium,
        ];
    }

    /**
     * Assert that exactly one resource was found and that it equals the metal value of the find
     * converted to that resource (crystal 1/2, deuterium 1/3, floored).
     *
     * @param int $metalValue
     * @param array{metal: int, crystal: int, deuterium: int} $found
     */
    private function assertResourceFind(int $metalValue, array $found): void
    {
        $expected = [
            'metal' => [$metalValue, 0, 0],
            'crystal' => [0, intdiv($metalValue, 2), 0],
            'deuterium' => [0, 0, intdiv($metalValue, 3)],
        ];
        $actual = [$found['metal'], $found['crystal'], $found['deuterium']];
        $this->assertContains($actual, array_values($expected), 'Found resources ' . json_encode($found) . ' do not match a find worth ' . $metalValue . ' metal');
    }

    /**
     * Send an expedition and return the id of the outbound mission.
     *
     * @param UnitCollection $units
     * @return int
     */
    private function sendExpeditionAndGetMissionId(UnitCollection $units): int
    {
        $this->sendMissionToPosition16($units, new Resources(1, 1, 0, 0), true);

        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $originalMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($originalMission === null) {
            $this->fail('No active fleet mission found.');
        }

        return $originalMission->id;
    }

    /**
     * Let the expedition arrive and be processed.
     */
    private function processExpedition(): void
    {
        $this->travel(10)->hours();
        $this->get('/overview');
        $this->planetService->reloadPlanet();
    }

    /**
     * Get the message_variation_id of the last message with the given key received by the
     * current player, failing the test if no such message exists.
     */
    private function getLastMessageVariationId(string $messageKey): int
    {
        $message = Message::where('user_id', $this->planetPlayer()->getId())
            ->where('key', $messageKey)
            ->orderByDesc('id')
            ->first();

        if ($message === null) {
            $this->fail("No message with key '{$messageKey}' received by player.");
        }

        return (int)$message->params['message_variation_id'];
    }

    /**
     * Test that resources sent with expedition are preserved when nothing is found.
     */
    public function testExpeditionPreservesOriginalResources(): void
    {
        $this->basicSetup();

        // Add resources to the planet
        $this->planetAddResources(new Resources(500000, 300000, 200000, 0));

        // Record initial resources
        $initialMetal = $this->planetService->metal()->get();
        $initialCrystal = $this->planetService->crystal()->get();
        $initialDeuterium = $this->planetService->deuterium()->get();

        // Resources to send with the expedition (fleetsave scenario)
        $resourcesToSend = new Resources(100000, 50000, 10000, 0);

        // Send expedition with resources
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 100);

        // Enable only the "nothing found" outcome to ensure no additional resources are gained
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::Failed]);

        $this->sendMissionToPosition16($unitCollection, $resourcesToSend, true);

        // Get the mission ID
        $fleetMissionService = resolve(FleetMissionService::class);
        $activeMissions = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer();
        $this->assertCount(1, $activeMissions, 'Expedition mission not created');
        $firstMission = $activeMissions->first();
        if ($firstMission === null) {
            $this->fail('Expedition mission not created.');
        }
        $fleetMissionId = $firstMission->id;

        // Verify resources were deducted from planet (including fuel)
        $this->get('/overview');
        $this->planetService->reloadPlanet();
        $afterDispatchMetal = $this->planetService->metal()->get();
        $afterDispatchCrystal = $this->planetService->crystal()->get();
        $afterDispatchDeuterium = $this->planetService->deuterium()->get();

        $this->assertLessThan($initialMetal, $afterDispatchMetal, 'Metal should be deducted after dispatch');
        $this->assertLessThan($initialCrystal, $afterDispatchCrystal, 'Crystal should be deducted after dispatch');
        $this->assertLessThan($initialDeuterium, $afterDispatchDeuterium, 'Deuterium should be deducted after dispatch');

        // Advance time to expedition arrival (1 hour holding time + travel time)
        $fleetMission = $fleetMissionService->getFleetMissionById($fleetMissionId, false);
        if ($fleetMission === null) {
            $this->fail('Fleet mission not found.');
        }
        $travelTime = $fleetMission->time_arrival - $fleetMission->time_departure;
        $holdingTime = $fleetMission->time_holding ?? 0;
        $this->travel($travelTime + $holdingTime + 1)->seconds();

        // Trigger update to process the expedition arrival
        $this->get('/overview');

        // Verify return mission was created
        $activeMissions = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer();
        $this->assertCount(1, $activeMissions, 'Return mission should be created');
        $returnMission = $activeMissions->first();
        if ($returnMission === null) {
            $this->fail('Return mission should be created.');
        }

        // Verify return mission has original resources
        $this->assertEquals(100000, $returnMission->metal);
        $this->assertEquals(50000, $returnMission->crystal);
        $this->assertEquals(10000, $returnMission->deuterium);

        // Advance time to return mission arrival
        $this->travel($travelTime + 1)->seconds();

        // Trigger update to process the return
        $this->get('/overview');
        $this->planetService->reloadPlanet();

        // Verify resources were returned to the planet
        $finalMetal = $this->planetService->metal()->get();
        $finalCrystal = $this->planetService->crystal()->get();
        $finalDeuterium = $this->planetService->deuterium()->get();

        // The final resources should be approximately equal to initial resources minus fuel consumption
        // We allow some tolerance for fuel consumption
        $this->assertGreaterThan($afterDispatchMetal, $finalMetal, 'Metal should be returned to planet');
        $this->assertGreaterThan($afterDispatchCrystal, $finalCrystal, 'Crystal should be returned to planet');
        $this->assertGreaterThan($afterDispatchDeuterium, $finalDeuterium, 'Deuterium should be returned to planet (minus fuel)');

        // Verify the exact amounts returned match what was sent
        $metalReturned = $finalMetal - $afterDispatchMetal;
        $crystalReturned = $finalCrystal - $afterDispatchCrystal;

        $this->assertEquals(100000, $metalReturned, 'Exact metal amount should be returned');
        $this->assertEquals(50000, $crystalReturned, 'Exact crystal amount should be returned');
    }

    /**
     * Test that expedition preserves original resources and adds found resources.
     */
    public function testExpeditionPreservesOriginalResourcesAndAddsFound(): void
    {
        $this->basicSetup();

        // Add resources to the planet
        $this->planetAddResources(new Resources(500000, 300000, 200000, 0));

        // Resources to send with the expedition
        $resourcesToSend = new Resources(50000, 25000, 5000, 0);

        // Send expedition with resources
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 100);

        // Enable only the "gain resources" outcome
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainResources]);

        $this->sendMissionToPosition16($unitCollection, $resourcesToSend, true);

        // Get the mission ID
        $fleetMissionService = resolve(FleetMissionService::class);
        $activeMissions = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer();
        $firstMission = $activeMissions->first();
        if ($firstMission === null) {
            $this->fail('Expedition mission not created.');
        }
        $fleetMissionId = $firstMission->id;

        // Advance time to expedition arrival
        $fleetMission = $fleetMissionService->getFleetMissionById($fleetMissionId, false);
        if ($fleetMission === null) {
            $this->fail('Fleet mission not found.');
        }
        $travelTime = $fleetMission->time_arrival - $fleetMission->time_departure;
        $holdingTime = $fleetMission->time_holding ?? 0;
        $this->travel($travelTime + $holdingTime + 1)->seconds();

        // Trigger update to process the expedition arrival
        $this->get('/overview');

        // Verify return mission was created
        $activeMissions = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer();
        $this->assertCount(1, $activeMissions, 'Return mission should be created');
        $returnMission = $activeMissions->first();
        if ($returnMission === null) {
            $this->fail('Return mission should be created.');
        }

        // Verify return mission has at least original resources (should have more from found resources)
        $this->assertGreaterThanOrEqual(50000, $returnMission->metal);
        $this->assertGreaterThanOrEqual(25000, $returnMission->crystal);
        $this->assertGreaterThanOrEqual(5000, $returnMission->deuterium);

        $hasFoundResources = ($returnMission->metal > 50000) ||
                            ($returnMission->crystal > 25000) ||
                            ($returnMission->deuterium > 5000);
        $this->assertTrue($hasFoundResources);
    }

    /**
     * Set the expedition outcomes in the settings service using the weight system.
     * This method ensures only the specified outcomes can occur by setting their weights high
     * and disabling all others.
     * Send an expedition mission expecting merchant found result.
     * Verifies that finding a merchant on expedition:
     * - Calls a random resource trader (metal/crystal/deuterium)
     * - Sends the correct expedition message
     * - Makes the merchant available for trading
     *
     * @return void
     */
    public function testExpeditionWithGainMerchantResult(): void
    {
        $this->basicSetup();

        // Enable only the "merchant trade" expedition outcome
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainMerchantTrade]);

        // Verify no merchant is active initially
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Planet has no player.');
        }
        $this->assertNull(cache()->get('active_merchant_' . $player->getId()));

        // Send the expedition mission
        $this->sendTestExpedition(true);

        // Wait for the mission to complete
        $this->travel(10)->hours();

        // Load the planet again to trigger mission processing
        $this->get('/overview');
        $this->planetService->reloadPlanet();

        // Verify that a merchant was called and is now active (stored in cache for persistence)
        $activeMerchant = cache()->get('active_merchant_' . $player->getId());
        // @phpstan-ignore-next-line - PHPStan doesn't understand cache()->get() can return non-null values
        $this->assertNotNull($activeMerchant, 'Merchant should be active after expedition');
        $this->assertContains(
            $activeMerchant['type'],
            ['metal', 'crystal', 'deuterium'],
            'Expedition should call a resource trader (metal/crystal/deuterium)'
        );
        $this->assertArrayHasKey(
            'trade_rates',
            $activeMerchant,
            'Active merchant should have trade rates'
        );

        // Assert that the expedition message was sent
        // Check that we have at least one expedition merchant message
        $messages = Message::where('user_id', $player->getId())
            ->where('key', 'expedition_merchant_found')
            ->get();

        $this->assertGreaterThan(
            0,
            $messages->count(),
            'Expected at least one expedition merchant found message to be sent.'
        );

        // Verify the merchant actually appears in the UI on the resource market page
        $response = $this->get('/merchant/resource-market');
        $response->assertStatus(200);

        // Should show "Already paid" section (not "Call merchant")
        $response->assertSee('Already paid', false);
        $response->assertSee('trade', false);

        // Should have the active merchant highlighted with 'active' class
        $merchantType = $activeMerchant['type'];
        $response->assertSee('data-resource-type="' . $merchantType . '"', false);
    }

    /**
     * Set the expedition outcomes in the settings service.
     *
     * @param array<ExpeditionOutcomeType> $outcomes
     * @return void
     */
    private function settingsEnableExpeditionOutcomes(array $outcomes): void
    {
        $settingsService = resolve(SettingsService::class);

        // Ensure default expedition settings are initialized (bonus slots and multipliers)
        if (!$settingsService->get('bonus_expedition_slots')) {
            $settingsService->set('bonus_expedition_slots', 0);
        }
        if (!$settingsService->get('expedition_reward_multiplier_resources')) {
            $settingsService->set('expedition_reward_multiplier_resources', '1.0');
            $settingsService->set('expedition_reward_multiplier_ships', '1.0');
            $settingsService->set('expedition_reward_multiplier_dark_matter', '1.0');
            $settingsService->set('expedition_reward_multiplier_items', '1.0');
        }

        // Map outcome types to their weight setting keys using enum values as strings
        $weightMapping = [
            ExpeditionOutcomeType::GainDarkMatter->value => 'expedition_weight_dark_matter',
            ExpeditionOutcomeType::GainShips->value => 'expedition_weight_ships',
            ExpeditionOutcomeType::GainResources->value => 'expedition_weight_resources',
            ExpeditionOutcomeType::FailedAndDelay->value => 'expedition_weight_delay',
            ExpeditionOutcomeType::FailedAndSpeedup->value => 'expedition_weight_speedup',
            ExpeditionOutcomeType::Failed->value => 'expedition_weight_nothing',
            ExpeditionOutcomeType::LossOfFleet->value => 'expedition_weight_black_hole',
            ExpeditionOutcomeType::GainMerchantTrade->value => 'expedition_weight_merchant',
            ExpeditionOutcomeType::GainItems->value => 'expedition_weight_merchant', // Items use merchant weight for now
            ExpeditionOutcomeType::BattlePirates->value => 'expedition_weight_pirates',
            ExpeditionOutcomeType::BattleAliens->value => 'expedition_weight_aliens',
        ];

        // Ensure all weights are initialized with their defaults if not already set
        $defaultWeights = [
            'expedition_weight_ships' => '17',
            'expedition_weight_resources' => '35',
            'expedition_weight_delay' => '7.5',
            'expedition_weight_speedup' => '2.75',
            'expedition_weight_nothing' => '25',
            'expedition_weight_black_hole' => '0.2',
            'expedition_weight_dark_matter' => '7.5',
            'expedition_weight_merchant' => '0.4',
            'expedition_weight_pirates' => '3',
            'expedition_weight_aliens' => '1.5',
        ];

        foreach ($defaultWeights as $key => $defaultValue) {
            if (!$settingsService->get($key)) {
                $settingsService->set($key, $defaultValue);
            }
        }

        // Set all weights to 0 (disabled) to isolate the test
        foreach ($defaultWeights as $key => $value) {
            $settingsService->set($key, 0);
        }

        // Set weight to 100 for specified outcomes (enabled with high probability)
        foreach ($outcomes as $outcome) {
            if (isset($weightMapping[$outcome->value])) {
                $settingsService->set($weightMapping[$outcome->value], 100);
            }
        }
    }

    /**
     * Test expedition with pirate battle outcome.
     *
     * @return void
     */
    public function testExpeditionWithPirateBattleResult(): void
    {
        $this->basicSetup();

        // Add combat ships for the expedition
        $this->planetAddUnit('battlecruiser', 50);
        $this->planetAddUnit('cruiser', 100);

        // Set some combat tech levels
        $this->playerSetResearchLevel('weapon_technology', 10);
        $this->playerSetResearchLevel('shielding_technology', 10);
        $this->playerSetResearchLevel('armor_technology', 10);

        // Get the number of ships before the expedition
        $initialShipCount = $this->planetService->getShipUnits()->getAmount();

        // Enable only the pirate battle outcome
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::BattlePirates]);

        // Send the expedition mission
        $this->sendTestExpedition(true);

        // Wait for the mission to complete
        $this->travel(10)->hours();

        // Load the planet again to get the latest state
        $this->get('/overview');
        $this->planetService->reloadPlanet();

        // Assert that the expedition message contains battle information
        $this->assertMessageReceivedAndContains('fleets', 'expeditions', [
            'Expedition Result',
        ]);

        // Check that a battle report was created
        $battleReports = BattleReport::where('planet_user_id', $this->planetPlayer()->getId())->get();
        $this->assertGreaterThan(0, $battleReports->count(), 'Battle report should be created');

        // Verify the battle report has expedition battle markers
        $report = $battleReports->first();
        $this->assertTrue($report->general['expedition_battle'] ?? false, 'Report should be marked as expedition battle');
        $this->assertEquals('pirate', $report->general['npc_type'] ?? '', 'NPC type should be pirate');

        // Verify NPC appears as attacker with correct ID
        $this->assertEquals(-1, ($report->attacker['player_id'] ?? null), 'Pirate player ID should be -1');

        // Verify player appears as defender
        $this->assertEquals($this->planetPlayer()->getId(), ($report->defender['player_id'] ?? null));

        // Verify NPC has lower tech (player tech - 3)
        $this->assertEquals(7, ($report->attacker['weapon_technology'] ?? null), 'Pirates should have player tech - 3');
        $this->assertEquals(7, ($report->attacker['shielding_technology'] ?? null), 'Pirates should have player tech - 3');
        $this->assertEquals(7, ($report->attacker['armor_technology'] ?? null), 'Pirates should have player tech - 3');
    }

    /**
     * An expedition fight gives honour for the destroyed pirate ships, but only when the player wins.
     */
    public function testExpeditionPirateBattleHonourOnlyForAWin(): void
    {
        $this->basicSetup();
        $this->planetAddUnit('battlecruiser', 50);
        $this->planetAddUnit('cruiser', 100);
        $this->playerSetResearchLevel('weapon_technology', 10);
        $this->playerSetResearchLevel('shielding_technology', 10);
        $this->playerSetResearchLevel('armor_technology', 10);

        $honourBefore = (int)User::findOrFail($this->currentUserId)->honour_points;

        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::BattlePirates]);
        $this->sendTestExpedition(true);
        $this->travel(10)->hours();
        $this->get('/overview');

        $report = BattleReport::where('planet_user_id', $this->planetPlayer()->getId())->orderByDesc('id')->first();
        $this->assertNotNull($report, 'Battle report should be created');

        // In the expedition report the pirates are the attacker and the player is the defender.
        $rounds = $report->rounds ?? [];
        $lastRound = end($rounds);
        $pirateStart = $report->attacker['units'] ?? [];
        $piratesLeft = is_array($lastRound) ? array_sum($lastRound['attacker_ships']) : array_sum($pirateStart);
        $playerLeft = is_array($lastRound) ? array_sum($lastRound['defender_ships']) : array_sum($report->defender['units'] ?? []);

        $expected = 0;
        if ($piratesLeft === 0 && $playerLeft > 0) {
            $excluded = ['small_cargo', 'large_cargo', 'colony_ship', 'recycler', 'espionage_probe', 'solar_satellite', 'crawler'];
            $value = 0;
            foreach ($pirateStart as $machineName => $amount) {
                if (!in_array($machineName, $excluded, true)) {
                    $value += ObjectService::getUnitObjectByMachineName($machineName)->price->resources->sum() * $amount;
                }
            }
            $expected = $value > 0 ? (int)floor(($value ** 0.9) / 1000) : 0;
        }

        $this->assertSame($honourBefore + $expected, (int)User::findOrFail($this->currentUserId)->honour_points);
    }

    /**
     * Test expedition with alien battle outcome.
     *
     * @return void
     */
    public function testExpeditionWithAlienBattleResult(): void
    {
        $this->basicSetup();

        // Add combat ships for the expedition
        $this->planetAddUnit('battlecruiser', 50);
        $this->planetAddUnit('cruiser', 100);

        // Set some combat tech levels
        $this->playerSetResearchLevel('weapon_technology', 10);
        $this->playerSetResearchLevel('shielding_technology', 10);
        $this->playerSetResearchLevel('armor_technology', 10);

        // Get the number of ships before the expedition
        $initialShipCount = $this->planetService->getShipUnits()->getAmount();

        // Enable only the alien battle outcome
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::BattleAliens]);

        // Send the expedition mission
        $this->sendTestExpedition(true);

        // Wait for the mission to complete
        $this->travel(10)->hours();

        // Load the planet again to get the latest state
        $this->get('/overview');
        $this->planetService->reloadPlanet();

        // Assert that the expedition message contains battle information
        $this->assertMessageReceivedAndContains('fleets', 'expeditions', [
            'Expedition Result',
        ]);

        // Check that a battle report was created
        $battleReports = BattleReport::where('planet_user_id', $this->planetPlayer()->getId())->get();
        $this->assertGreaterThan(0, $battleReports->count(), 'Battle report should be created');

        // Verify the battle report has expedition battle markers
        $report = $battleReports->first();
        $this->assertTrue($report->general['expedition_battle'] ?? false, 'Report should be marked as expedition battle');
        $this->assertEquals('alien', $report->general['npc_type'] ?? '', 'NPC type should be alien');

        // Verify NPC appears as attacker with correct ID
        $this->assertEquals(-2, ($report->attacker['player_id'] ?? null), 'Alien player ID should be -2');

        // Verify player appears as defender
        $this->assertEquals($this->planetPlayer()->getId(), ($report->defender['player_id'] ?? null));

        // Verify NPC has higher tech (player tech + 3)
        $this->assertEquals(13, ($report->attacker['weapon_technology'] ?? null), 'Aliens should have player tech + 3');
        $this->assertEquals(13, ($report->attacker['shielding_technology'] ?? null), 'Aliens should have player tech + 3');
        $this->assertEquals(13, ($report->attacker['armor_technology'] ?? null), 'Aliens should have player tech + 3');
    }

    /**
     * Test that surviving ships return from battle.
     *
     * @return void
     */
    public function testExpeditionBattleSurvivingShipsReturn(): void
    {
        $this->basicSetup();

        // Add many ships to ensure some survive
        $this->planetAddUnit('battlecruiser', 200);

        // Set high tech to ensure player wins
        $this->playerSetResearchLevel('weapon_technology', 20);
        $this->playerSetResearchLevel('shielding_technology', 20);
        $this->playerSetResearchLevel('armor_technology', 20);

        // Get initial ship count
        $initialBattlecruisers = $this->planetService->getObjectAmount('battlecruiser');

        // Enable only pirate battles (weaker opponent)
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::BattlePirates]);

        // Send the expedition mission
        $this->sendTestExpedition(true);

        // Wait for the mission to complete and return
        $this->travel(20)->hours();

        // Load the planet again
        $this->get('/overview');
        $this->planetService->reloadPlanet();

        // Verify ships returned (might be fewer due to losses)
        $finalBattlecruisers = $this->planetService->getObjectAmount('battlecruiser');
        $this->assertGreaterThan(0, $finalBattlecruisers, 'Some ships should return from battle');
    }

    /**
     * Test that expedition loss of fleet tracks military statistics.
     *
     * @return void
     */
    public function testExpeditionLossOfFleetTracksMilitaryStatistics(): void
    {
        $this->basicSetup();

        // Add known units to the fleet
        $this->planetAddUnit('light_fighter', 100);  // Military ship (100%)
        $this->planetAddUnit('small_cargo', 50);     // Civil ship (50%)

        // Get user and record initial lost points
        $user = $this->planetPlayer()->getUser();
        $initialLostPoints = $user->military_units_lost_points;

        // Enable only the "loss of fleet" expedition outcome
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::LossOfFleet]);

        // Send the expedition mission with all ships
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 100);
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 50);
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 5000);
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('espionage_probe'), 1);
        $this->sendMissionToPosition16($unitCollection, new Resources(0, 0, 0, 0), true);

        // Wait for the mission to complete
        $this->travel(10)->hours();

        // Load the planet again
        $this->get('/overview');
        $this->planetService->reloadPlanet();

        // Verify ships were lost
        $this->assertEquals(0, $this->planetService->getObjectAmount('light_fighter'), 'All light fighters should be lost');
        $this->assertEquals(0, $this->planetService->getObjectAmount('small_cargo'), 'All small cargo should be lost');

        // Calculate expected military points
        // Light fighter: 3000 metal + 1000 crystal = 4000 * 100 * 100% / 1000 = 400 points
        // Small cargo: 2000 metal + 2000 crystal = 4000 * 50 * 50% / 1000 = 100 points
        // Large cargo (from basicSetup): 6000 metal + 6000 crystal = 12000 * 5000 * 50% / 1000 = 30,000 points
        // Espionage probe (from basicSetup): 1000 crystal * 1 * 50% / 1000 = 0.5 = 0 points (rounds down)
        // Total expected: 400 + 100 + 30,000 = 30,500 points
        $expectedMinPoints = 30000; // At least the large cargo

        // Verify military statistics were updated
        $user->refresh();
        $actualGainedPoints = $user->military_units_lost_points - $initialLostPoints;
        $this->assertGreaterThanOrEqual($expectedMinPoints, $actualGainedPoints, 'Loss of fleet should track military lost points');
    }

    /**
     * Test that expedition battle losses track military statistics.
     *
     * @return void
     */
    public function testExpeditionBattleLossesTrackMilitaryStatistics(): void
    {
        $this->basicSetup();

        // Add combat ships for the expedition
        $this->planetAddUnit('battlecruiser', 10);

        // Set moderate tech levels
        $this->playerSetResearchLevel('weapon_technology', 5);
        $this->playerSetResearchLevel('shielding_technology', 5);
        $this->playerSetResearchLevel('armor_technology', 5);

        // Get user and record initial lost points
        $user = $this->planetPlayer()->getUser();
        $initialLostPoints = $user->military_units_lost_points;
        $initialShipCount = $this->planetService->getShipUnits()->getAmount();

        // Enable only the pirate battle outcome (weaker than aliens, guaranteed losses)
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::BattlePirates]);

        // Send the expedition mission
        $this->sendTestExpedition(true);

        // Wait for the mission to complete and return
        $this->travel(20)->hours();

        // Load the planet again
        $this->get('/overview');
        $this->planetService->reloadPlanet();

        $finalShipCount = $this->planetService->getShipUnits()->getAmount();

        // If there were ship losses in battle, verify statistics were tracked
        if ($finalShipCount < $initialShipCount) {
            $user->refresh();
            $actualGainedPoints = $user->military_units_lost_points - $initialLostPoints;
            $this->assertGreaterThan(0, $actualGainedPoints, 'Expedition battle losses should track military lost points');
        } else {
            // If no losses (very rare but possible), just verify stats didn't decrease
            $user->refresh();
            $this->assertGreaterThanOrEqual($initialLostPoints, $user->military_units_lost_points);
        }
    }

    /**
     * Test that player's planet defense units are NOT included in the NPC fleet during expedition battles.
     *
     * Regression test for bug where NPCPlanetService did not override getObjectAmount(), causing the
     * player's own defense structures to be incorrectly added to the NPC defending fleet.
     *
     * @return void
     */
    public function testExpeditionBattleNPCFleetExcludesPlayerDefenses(): void
    {
        $this->basicSetup();

        // Add defense units to the player's planet - these should NOT appear in the NPC fleet.
        // Defense unit IDs: 401=rocket_launcher, 402=light_laser, 403=heavy_laser,
        //                   404=gauss_cannon, 405=ion_cannon, 406=plasma_turret,
        //                   407=small_shield_dome, 408=large_shield_dome
        $this->planetAddUnit('rocket_launcher', 500);
        $this->planetAddUnit('light_laser', 200);
        $this->planetAddUnit('gauss_cannon', 50);

        // Add combat ships for the expedition
        $this->planetAddUnit('battlecruiser', 100);
        $this->playerSetResearchLevel('weapon_technology', 10);
        $this->playerSetResearchLevel('shielding_technology', 10);
        $this->playerSetResearchLevel('armor_technology', 10);

        // Enable only pirate battles
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::BattlePirates]);

        // Send the expedition mission
        $this->sendTestExpedition(true);

        // Wait for the mission to complete
        $this->travel(10)->hours();
        $this->get('/overview');
        $this->planetService->reloadPlanet();

        // Get the battle report
        $battleReports = BattleReport::where('planet_user_id', $this->planetPlayer()->getId())->get();
        $this->assertGreaterThan(0, $battleReports->count(), 'Battle report should be created');

        $report = $battleReports->first();

        // The NPC fleet is shown as the attacker in expedition reports.
        // attacker['units'] is stored as ['machine_name' => amount, ...] via UnitCollection::toArray().
        // Verify no defense unit machine names appear in the NPC fleet.
        $defenseUnitNames = [
            'rocket_launcher', 'light_laser', 'heavy_laser',
            'gauss_cannon', 'ion_cannon', 'plasma_turret',
            'small_shield_dome', 'large_shield_dome',
        ];
        $npcUnits = $report->attacker['units'] ?? [];

        foreach ($defenseUnitNames as $machineName) {
            $this->assertArrayNotHasKey(
                $machineName,
                $npcUnits,
                "Defense unit '{$machineName}' should NOT be in the NPC fleet (player's own defenses must not be added to NPC)"
            );
        }
    }

    /**
     * Test that expedition battles produce sensible hit counts for various fleet compositions.
     *
     * Regression test for a bug where certain fleet combinations caused the NPC to report an
     * impossible number of shots (e.g. 547,575) while the player fired only 1 shot.
     *
     * @return void
     */
    public function testExpeditionBattleHitCountsSensible(): void
    {
        $this->basicSetup();

        // Ensure we have enough deuterium for the large fleet
        $this->planetAddResources(new Resources(0, 0, 10000000, 0));

        // Fleet composition that originally triggered the bug: Reaper + many LC + Pathfinder
        $this->planetAddUnit('reaper', 1);
        $this->planetAddUnit('large_cargo', 12870);
        $this->planetAddUnit('pathfinder', 1);

        // Also add defense units to the planet to verify they are not included in NPC fleet
        $this->planetAddUnit('rocket_launcher', 1000);
        $this->planetAddUnit('large_shield_dome', 1);

        $this->playerSetResearchLevel('weapon_technology', 5);
        $this->playerSetResearchLevel('shielding_technology', 5);
        $this->playerSetResearchLevel('armor_technology', 5);

        // Enable only pirate battles
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::BattlePirates]);

        // Send the expedition with the specific fleet (override sendTestExpedition)
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('reaper'), 1);
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 12870);
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('pathfinder'), 1);
        $this->sendMissionToPosition16($unitCollection, new Resources(1, 1, 0, 0), true);

        // Wait for the mission to complete
        $this->travel(10)->hours();
        $this->get('/overview');
        $this->planetService->reloadPlanet();

        // Get the battle report
        $battleReports = BattleReport::where('planet_user_id', $this->planetPlayer()->getId())->get();
        $this->assertGreaterThan(0, $battleReports->count(), 'Battle report should be created');

        $report = $battleReports->first();
        $this->assertTrue($report->general['expedition_battle'] ?? false, 'Should be an expedition battle report');

        // Verify that hit counts in each round are within reasonable bounds.
        // The NPC fleet is at most a few thousand ships, so it cannot fire hundreds of thousands of shots.
        // A ship with RF=5 fires on average 5 shots, so: max_shots ≈ fleet_size * max_rf_value
        // NPC fleet is at most ~20,000 ships. With max RF of 5: expected max ≈ 100,000.
        // The original bug reported 547,575 NPC shots from a ~3,704 ship fleet (impossible: 3704 * 5 = 18,520 max).
        $maxReasonableHitsPerRound = 500000; // Very generous upper bound to catch the original bug

        // The NPC is the "attacker" in expedition reports (roles are swapped)
        foreach (($report->rounds ?? []) as $i => $round) {
            $npcHits = $round['hits_attacker'] ?? 0; // NPC shots (attacker in swapped report)
            $playerHits = $round['hits_defender'] ?? 0; // Player shots (defender in swapped report)

            $this->assertLessThan(
                $maxReasonableHitsPerRound,
                $npcHits,
                "Round " . ($i + 1) . ": NPC hits ({$npcHits}) exceeded reasonable maximum. Possible defense unit contamination in NPC fleet."
            );

            // Player fired at least 1 shot if they had any ships (basic sanity check)
            // (Only check if there were ships alive at start of round)
        }
    }

    /**
     * Test that getRandomMessageVariationIdForVariant() returns IDs within the correct tier
     * id lists for resources, ships, and dark matter expedition message classes.
     */
    public function testExpeditionFindVariantMessageVariationIds(): void
    {
        $iterations = 50;

        // ExpeditionGainResources: normal [1,2,4,7], rare [3,5,8,9], exceptional [6]
        for ($i = 0; $i < $iterations; $i++) {
            $id = ExpeditionGainResources::getRandomMessageVariationIdForVariant('normal');
            $this->assertContains($id, [1, 2, 4, 7], 'Resources normal variant ID must be one of [1, 2, 4, 7]');

            $id = ExpeditionGainResources::getRandomMessageVariationIdForVariant('rare');
            $this->assertContains($id, [3, 5, 8, 9], 'Resources rare variant ID must be one of [3, 5, 8, 9]');

            $id = ExpeditionGainResources::getRandomMessageVariationIdForVariant('exceptional');
            $this->assertEquals(6, $id, 'Resources exceptional variant ID must be 6');
        }

        // ExpeditionGainShips: normal [1-5], rare [6,7], exceptional [8]
        for ($i = 0; $i < $iterations; $i++) {
            $id = ExpeditionGainShips::getRandomMessageVariationIdForVariant('normal');
            $this->assertContains($id, [1, 2, 3, 4, 5], 'Ships normal variant ID must be one of [1, 2, 3, 4, 5]');

            $id = ExpeditionGainShips::getRandomMessageVariationIdForVariant('rare');
            $this->assertContains($id, [6, 7], 'Ships rare variant ID must be one of [6, 7]');

            $id = ExpeditionGainShips::getRandomMessageVariationIdForVariant('exceptional');
            $this->assertEquals(8, $id, 'Ships exceptional variant ID must be 8');
        }

        // ExpeditionGainDarkMatter: normal [1-6,8], rare [7,9], exceptional [10]
        for ($i = 0; $i < $iterations; $i++) {
            $id = ExpeditionGainDarkMatter::getRandomMessageVariationIdForVariant('normal');
            $this->assertContains($id, [1, 2, 3, 4, 5, 6, 8], 'DarkMatter normal variant ID must be one of [1, 2, 3, 4, 5, 6, 8]');

            $id = ExpeditionGainDarkMatter::getRandomMessageVariationIdForVariant('rare');
            $this->assertContains($id, [7, 9], 'DarkMatter rare variant ID must be one of [7, 9]');

            $id = ExpeditionGainDarkMatter::getRandomMessageVariationIdForVariant('exceptional');
            $this->assertEquals(10, $id, 'DarkMatter exceptional variant ID must be 10');
        }
    }

    /**
     * A large ("rare") find uses f from 50 to 100: with f = 100 and 1000 large cargos at the
     * 25,000 point cap, the find is worth 2,500,000 metal and gets a rare-tier message.
     */
    public function testExpeditionGainResourcesWithRareVariant(): void
    {
        $this->basicSetup();
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainResources]);

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1000);
        $missionId = $this->sendExpeditionAndGetMissionId($units);

        // Bind AFTER sending: dispatchFleet() calls reloadApplication() which wipes bindings.
        $this->bindForcedExpeditionFindVariant('rare', 100, 100000000);

        $this->processExpedition();

        $this->assertResourceFind(2500000, $this->getFoundResources($missionId));

        // The message tier must match the rolled rare variant.
        $this->assertContains(
            $this->getLastMessageVariationId('expedition_gain_resources'),
            [3, 5, 8, 9],
            'Rare find should use a rare-tier message variation'
        );
    }

    /**
     * A huge ("exceptional") find uses f from 100 to 200: with f = 200 and 1000 large cargos at the
     * 25,000 point cap, the find is worth 5,000,000 metal, the largest find of that universe.
     */
    public function testExpeditionGainResourcesWithExceptionalVariant(): void
    {
        $this->basicSetup();
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainResources]);

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1000);
        $missionId = $this->sendExpeditionAndGetMissionId($units);

        // Bind AFTER sending: dispatchFleet() calls reloadApplication() which wipes bindings.
        $this->bindForcedExpeditionFindVariant('exceptional', 200, 100000000);

        $this->processExpedition();

        $this->assertResourceFind(5000000, $this->getFoundResources($missionId));

        // The message tier must match the rolled exceptional variant.
        $this->assertEquals(
            6,
            $this->getLastMessageVariationId('expedition_gain_resources'),
            'Exceptional find should use the exceptional-tier message variation'
        );
    }

    /**
     * Test that when the cargo capacity clips the reward, the message tier still reflects the
     * rolled variant, matching the original game: the message describes the size of the
     * discovery, not the amount the fleet was able to carry home. 1000 light fighters are
     * 20,000 expedition points but hold only 50,000 resources, so an exceptional find (at least
     * 100 × 20,000 / 3 deuterium) is cargo-capped while keeping the exceptional-tier message.
     */
    public function testExpeditionGainResourcesCargoLimitedKeepsRolledTierMessage(): void
    {
        $this->basicSetup();
        $this->planetAddUnit('light_fighter', 1000);
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainResources]);

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 1000);
        $missionId = $this->sendExpeditionAndGetMissionId($units);

        $this->bindForcedExpeditionFindVariant('exceptional', 200, 100000000);

        $this->processExpedition();

        // The payout is capped at the cargo capacity (50k including the 2 resources in cargo).
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $returnTripMission = $fleetMissionService->getFleetMissionByParentId($missionId, false);
        $totalResources = $returnTripMission->metal + $returnTripMission->crystal + $returnTripMission->deuterium;
        $this->assertEquals(50000, $totalResources, 'Cargo-limited find should be capped at the cargo capacity');

        // The message must still be the exceptional-tier variation of the rolled variant.
        $this->assertEquals(
            6,
            $this->getLastMessageVariationId('expedition_gain_resources'),
            'Cargo-limited exceptional find should keep the exceptional-tier message variation'
        );
    }

    /**
     * A ship find is worth half a resource find, priced in metal + crystal: 1000 large cargos at
     * the 25,000 point cap with a huge find of f = 200 bring ships worth 200 × 25,000 / 2 =
     * 2,500,000 metal + crystal, chosen only from probe, Small Cargo, Light Fighter, Large Cargo
     * and Heavy Fighter (the step after the Large Cargo).
     */
    public function testExpeditionGainShipsWithExceptionalVariant(): void
    {
        $this->basicSetup();
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainShips]);

        // Send BEFORE binding (dispatchFleet calls reloadApplication which wipes bindings).
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1000);
        $missionId = $this->sendExpeditionAndGetMissionId($units);

        $this->bindForcedExpeditionFindVariant('exceptional', 200, 100000000);

        $this->processExpedition();

        // Sum the metal + crystal value of the found ships (return mission fleet minus the 1000
        // large cargos that were sent).
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $returnTripMission = $fleetMissionService->getFleetMissionByParentId($missionId, false);
        $returnUnits = $fleetMissionService->getFleetUnits($returnTripMission);
        $foundShipsValue = 0;
        foreach ($returnUnits->units as $unit) {
            $amount = $unit->amount;
            if ($unit->unitObject->machine_name === 'large_cargo') {
                $amount -= 1000;
            }
            if ($amount > 0) {
                $this->assertContains($unit->unitObject->machine_name, ['espionage_probe', 'small_cargo', 'light_fighter', 'large_cargo', 'heavy_fighter']);
            }
            $foundShipsValue += ($unit->unitObject->price->resources->metal->get() + $unit->unitObject->price->resources->crystal->get()) * $amount;
        }

        // The value is fully distributed except for per-ship-type rounding losses, each less than
        // one ship's price (at most 6 types, the dearest being the Heavy Fighter at 10,000).
        $this->assertGreaterThan(2500000 - 6 * 10000, $foundShipsValue);
        $this->assertLessThanOrEqual(2500000, $foundShipsValue);

        // The message tier must match the rolled exceptional variant.
        $this->assertEquals(
            8,
            $this->getLastMessageVariationId('expedition_gain_ships'),
            'Exceptional ship find should use the exceptional-tier message variation'
        );
    }

    /**
     * Test that an exceptional find gives the large Dark Matter package (1,000–1,800), whatever
     * the fleet: class, Pathfinder and fleet size have no effect.
     */
    public function testExpeditionGainDarkMatterWithExceptionalVariant(): void
    {
        $this->basicSetup();
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainDarkMatter]);

        $initialUser = User::find($this->planetPlayer()->getId());
        if ($initialUser === null) {
            $this->fail('User not found.');
        }
        $initialDarkMatter = $initialUser->dark_matter;

        // Send the expedition.
        $this->sendTestExpedition(true);

        // Forces an exceptional find. Dark matter is not cargo-constrained.
        $this->bindForcedExpeditionFindVariant('exceptional', 200);

        $this->travel(10)->hours();
        $this->get('/overview');

        $user = User::find($this->planetPlayer()->getId());
        if ($user === null) {
            $this->fail('User not found.');
        }
        $darkMatterGained = $user->dark_matter - $initialDarkMatter;

        $this->assertGreaterThanOrEqual(1000, $darkMatterGained, 'Exceptional find should yield at least 1,000 dark matter');
        $this->assertLessThanOrEqual(1800, $darkMatterGained, 'Exceptional find should yield at most 1,800 dark matter');

        // The message tier must match the rolled exceptional variant.
        $this->assertEquals(
            10,
            $this->getLastMessageVariationId('expedition_gain_dark_matter'),
            'Exceptional dark matter find should use the exceptional-tier message variation'
        );
    }

    /**
     * A normal Dark Matter find is the small package (300–400) even with a Pathfinder in the fleet,
     * and the admin Dark Matter multipliers still scale it: × 2 × 1.5 gives 900–1,200.
     */
    public function testExpeditionGainDarkMatterIgnoresPathfinderAndKeepsAdminMultipliers(): void
    {
        $this->basicSetup();
        $this->planetAddUnit('pathfinder', 1);
        $this->settingsEnableExpeditionOutcomes([ExpeditionOutcomeType::GainDarkMatter]);

        $initialUser = User::find($this->planetPlayer()->getId());
        if ($initialUser === null) {
            $this->fail('User not found.');
        }
        $initialDarkMatter = $initialUser->dark_matter;

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1000);
        $units->addUnit(ObjectService::getUnitObjectByMachineName('pathfinder'), 1);
        $this->sendExpeditionAndGetMissionId($units);

        $settings = resolve(SettingsService::class);
        $settings->set('expedition_reward_multiplier_dark_matter', '2');
        $settings->set('expedition_dark_matter_multiplier', '1.5');
        $this->bindForcedExpeditionFindVariant('normal', 50);
        try {
            $this->processExpedition();
        } finally {
            $settings = resolve(SettingsService::class);
            $settings->set('expedition_reward_multiplier_dark_matter', '1.0');
            $settings->set('expedition_dark_matter_multiplier', '1.0');
        }

        $user = User::find($this->planetPlayer()->getId());
        if ($user === null) {
            $this->fail('User not found.');
        }
        $darkMatterGained = $user->dark_matter - $initialDarkMatter;
        $this->assertGreaterThanOrEqual(900, $darkMatterGained);
        $this->assertLessThanOrEqual(1200, $darkMatterGained);
    }

    /**
     * Test that selectExpeditionFindSize() produces the correct tier distribution over many
     * iterations: roughly 89% normal, 10% rare, 1% exceptional.
     *
     * Uses a proxy subclass to expose the protected method. Tolerances are ±5 percentage points
     * (500 out of 10,000) — far beyond statistical noise, so the test cannot flake. Note this only
     * guards against gross breakage (a tier that can never be rolled, swapped tiers, or wildly
     * wrong weights); modest drift in the weight table (e.g. rare at 6% instead of 10%) would
     * still pass.
     */
    public function testExpeditionFindVariantDistribution(): void
    {
        $mission = new class (
            $this->app->make(FleetMissionService::class),
            $this->app->make(MessageService::class),
            $this->app->make(PlanetServiceFactory::class),
            $this->app->make(PlayerServiceFactory::class),
            $this->app->make(SettingsService::class)
        ) extends ExpeditionMission {
            public function callSelectVariant(): array
            {
                return $this->selectExpeditionFindSize();
            }
        };

        $n = 10000;
        $counts = ['normal' => 0, 'rare' => 0, 'exceptional' => 0];

        for ($i = 0; $i < $n; $i++) {
            $result = $mission->callSelectVariant();
            $counts[$result['variant']]++;
            $fRange = ['normal' => [10, 50], 'rare' => [50, 100], 'exceptional' => [100, 200]][$result['variant']];
            $this->assertGreaterThanOrEqual($fRange[0], $result['f']);
            $this->assertLessThanOrEqual($fRange[1], $result['f']);
        }

        // Expected: normal=8900 (89%), rare=1000 (10%), exceptional=100 (1%).
        // Tolerance: ±500 (±5 pp) — well beyond 3 standard deviations for N=10000.
        $this->assertGreaterThanOrEqual(8400, $counts['normal'], 'Normal tier should be roughly 89%');
        $this->assertLessThanOrEqual(9400, $counts['normal'], 'Normal tier should be roughly 89%');

        $this->assertGreaterThanOrEqual(500, $counts['rare'], 'Rare tier should be roughly 10%');
        $this->assertLessThanOrEqual(1500, $counts['rare'], 'Rare tier should be roughly 10%');

        $this->assertGreaterThanOrEqual(30, $counts['exceptional'], 'Exceptional tier should be roughly 1%');
        $this->assertLessThanOrEqual(170, $counts['exceptional'], 'Exceptional tier should be roughly 1%');
    }

    /**
     * An expedition another request sent in the meantime counts: the slot is checked again with the player locked.
     */
    public function testExpeditionSlotIsCheckedAgainWithThePlayerLocked(): void
    {
        $this->basicSetup();
        $this->playerSetResearchLevel('astrophysics', 4);
        $this->sendTestExpedition();
        $other = FleetMission::where('user_id', $this->currentUserId)->latest('id')->firstOrFail();
        $this->planetService->reloadPlanet();

        $sent = false;
        DB::listen(function (QueryExecuted $query) use (&$sent, $other): void {
            if (!$sent && str_contains($query->sql, 'from `users`') && str_contains($query->sql, 'for update')) {
                $sent = true;
                $other->replicate()->save();
            }
        });

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1);
        $coordinates = $this->planetService->getPlanetCoordinates();
        $this->expectExceptionMessage('You are conducting too many expeditions at the same time.');
        resolve(FleetMissionService::class, ['player' => $this->planetPlayer()])
            ->createNewFromPlanet($this->planetService, new Coordinate($coordinates->galaxy, $coordinates->system, 16), PlanetType::DeepSpace, 15, $units, new Resources(0, 0, 0, 0), 10, 1);
    }
}
