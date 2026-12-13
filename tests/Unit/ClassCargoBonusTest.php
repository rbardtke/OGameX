<?php

namespace Tests\Unit;

use Exception;
use OGame\Enums\CharacterClass;
use OGame\Services\ObjectService;
use Tests\UnitTestCase;

class ClassCargoBonusTest extends UnitTestCase
{
    /**
     * General: Recycler and Pathfinder cargo +20% of the base value.
     *
     * @throws Exception
     */
    public function testGeneralRecyclerAndPathfinderCargo(): void
    {
        $this->createAndSetPlanetModel([]);
        $this->createAndSetUserTechModel([]);
        $this->playerService->getUser()->character_class = CharacterClass::GENERAL->value;

        // Recycler 20,000 × 1.2, Pathfinder 10,000 × 1.2.
        $this->assertEquals(24000, ObjectService::getShipObjectByMachineName('recycler')->properties->capacity->calculate($this->playerService)->totalValue);
        $this->assertEquals(12000, ObjectService::getShipObjectByMachineName('pathfinder')->properties->capacity->calculate($this->playerService)->totalValue);
    }

    /**
     * Collector: Small and Large Cargo cargo +25% of the base value.
     *
     * @throws Exception
     */
    public function testCollectorTradingShipCargo(): void
    {
        $this->createAndSetPlanetModel([]);
        $this->createAndSetUserTechModel(['hyperspace_technology' => 2]);
        $this->playerService->getUser()->character_class = CharacterClass::COLLECTOR->value;

        // Large Cargo 25,000 + 10% hyperspace + 25% class.
        $this->assertEquals(33750, ObjectService::getShipObjectByMachineName('large_cargo')->properties->capacity->calculate($this->playerService)->totalValue);
    }
}
