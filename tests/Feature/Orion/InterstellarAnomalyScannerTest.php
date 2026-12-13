<?php

namespace Tests\Feature\Orion;

use OGame\GameConstants\OrionConstants;
use OGame\Models\BuildingQueue;
use OGame\Models\Resources;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * The Interstellar Anomaly Scanner (building 45).
 */
class InterstellarAnomalyScannerTest extends IsolatedAccountTestCase
{
    /**
     * Cost floor((90, 45, 15) × 1.5^(L−1)), live: exact at levels 11 and 28.
     */
    public function testCostMatchesLiveValues(): void
    {
        $level11 = ObjectService::getObjectRawPrice(OrionConstants::IAS_MACHINE_NAME, 11);
        $this->assertSame(5189.0, $level11->metal->get());
        $this->assertSame(2594.0, $level11->crystal->get());
        $this->assertSame(864.0, $level11->deuterium->get());

        $level28 = ObjectService::getObjectRawPrice(OrionConstants::IAS_MACHINE_NAME, 28);
        $this->assertSame(5113361.0, $level28->metal->get());
        $this->assertSame(2556680.0, $level28->crystal->get());
        $this->assertSame(852226.0, $level28->deuterium->get());

        $level1 = ObjectService::getObjectRawPrice(OrionConstants::IAS_MACHINE_NAME, 1);
        $this->assertSame(90.0, $level1->metal->get());
        $this->assertSame(45.0, $level1->crystal->get());
        $this->assertSame(15.0, $level1->deuterium->get());
    }

    /**
     * The scanner is building 45, a planet-only facility that takes a field.
     */
    public function testObjectDefinition(): void
    {
        $object = ObjectService::getObjectById(45);
        $this->assertSame(OrionConstants::IAS_MACHINE_NAME, $object->machine_name);
        $this->assertSame('Interstellar Anomaly Scanner', $object->title);
        $this->assertTrue($object->consumesPlanetField);
    }

    /**
     * Requirements Astrophysics 5, Shipyard 5, Combustion Drive 1 (players) are met, but without
     * Orion enabled the scanner still cannot be built.
     */
    public function testRequiresOrionEnabled(): void
    {
        $this->meetRequirements();

        $this->assertFalse(ObjectService::objectRequirementsMet(OrionConstants::IAS_MACHINE_NAME, $this->planetService));
        $response = $this->get('/facilities');
        $response->assertStatus(200);
        $response->assertDontSee('data-technology="45"', false);

        resolve(SettingsService::class)->set('orion_enabled', 1);

        $this->assertTrue(ObjectService::objectRequirementsMet(OrionConstants::IAS_MACHINE_NAME, $this->planetService));
        $response = $this->get('/facilities');
        $response->assertStatus(200);
        $response->assertSee('data-technology="45"', false);
    }

    /**
     * Each of the three requirements is needed.
     */
    public function testRequirements(): void
    {
        resolve(SettingsService::class)->set('orion_enabled', 1);
        $this->meetRequirements();
        $this->assertTrue(ObjectService::objectRequirementsMet(OrionConstants::IAS_MACHINE_NAME, $this->planetService));

        $this->playerSetResearchLevel('astrophysics', 4);
        $this->assertFalse(ObjectService::objectRequirementsMet(OrionConstants::IAS_MACHINE_NAME, $this->planetService));
        $this->playerSetResearchLevel('astrophysics', 5);

        $this->planetSetObjectLevel('shipyard', 4);
        $this->assertFalse(ObjectService::objectRequirementsMet(OrionConstants::IAS_MACHINE_NAME, $this->planetService));
        $this->planetSetObjectLevel('shipyard', 5);

        $this->playerSetResearchLevel('combustion_drive', 0);
        $this->assertFalse(ObjectService::objectRequirementsMet(OrionConstants::IAS_MACHINE_NAME, $this->planetService));
    }

    /**
     * With Orion enabled and the requirements met, the scanner can be queued on a planet.
     */
    public function testCanBeBuiltOnPlanet(): void
    {
        resolve(SettingsService::class)->set('orion_enabled', 1);
        $this->meetRequirements();
        $this->planetAddResources(new Resources(1000, 1000, 1000, 0));

        $this->addFacilitiesBuildRequest(OrionConstants::IAS_MACHINE_NAME);

        $this->assertTrue(BuildingQueue::where('planet_id', $this->planetService->getPlanetId())
            ->where('object_id', 45)
            ->where('canceled', 0)
            ->exists());
    }

    /**
     * Without Orion the build request is refused.
     */
    public function testCannotBeBuiltWithoutOrion(): void
    {
        $this->meetRequirements();
        $this->planetAddResources(new Resources(1000, 1000, 1000, 0));

        $object = ObjectService::getObjectByMachineName(OrionConstants::IAS_MACHINE_NAME);
        $this->post('/facilities/add-buildrequest', [
            '_token' => csrf_token(),
            'technologyId' => $object->id,
        ]);

        $this->assertFalse(BuildingQueue::where('planet_id', $this->planetService->getPlanetId())
            ->where('object_id', 45)
            ->exists());
    }

    /**
     * The scanner takes a planet field.
     */
    public function testTakesAField(): void
    {
        $before = $this->planetService->getBuildingCount();
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 3);

        $this->assertSame($before + 3, $this->planetService->getBuildingCount());
    }

    /**
     * Set the scanner's requirements on the current planet.
     */
    private function meetRequirements(): void
    {
        $this->playerSetResearchLevel('energy_technology', 1);
        $this->playerSetResearchLevel('espionage_technology', 4);
        $this->playerSetResearchLevel('impulse_drive', 3);
        $this->playerSetResearchLevel('astrophysics', 5);
        $this->playerSetResearchLevel('combustion_drive', 1);
        $this->planetSetObjectLevel('robot_factory', 2);
        $this->planetSetObjectLevel('shipyard', 5);
    }
}
