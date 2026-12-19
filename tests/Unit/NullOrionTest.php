<?php

namespace Tests\Unit;

use OGame\Contracts\Orion;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\NullOrion;
use OGame\Services\ObjectService;
use OGame\Services\OrionBridge;
use Tests\UnitTestCase;

/**
 * NullOrion returns the neutral value of every Orion method (core without Orion).
 */
class NullOrionTest extends UnitTestCase
{
    public function testNeutralValues(): void
    {
        $orion = new NullOrion();
        $planet = $this->planetService;
        $player = $this->playerService;

        $this->assertFalse($orion->enabled());

        $this->assertFalse($orion->objectConditionsMet(ObjectService::getObjectByMachineName('interstellar_anomaly_scanner'), $planet));
        $this->assertFalse($orion->objectConditionsMet(ObjectService::getObjectByMachineName('catalytic_convertor'), $planet));
        $this->assertNull($orion->getFixedConstructionTime('catalytic_convertor'));
        $this->assertNull($orion->getFixedConstructionTime('metal_mine'));

        $add = new Resources(100, 200, 300, 0);
        $orion->settleConversion($planet, 1.0, $add);
        $this->assertSame(100.0, $add->metal->get());
        $this->assertSame(200.0, $add->crystal->get());
        $this->assertSame(300.0, $add->deuterium->get());
        $orion->creditFoodConversion($planet, 1000.0);
        $this->assertSame(0.0, $orion->getResourceDrainPerHour($planet));
        $this->assertSame(0.0, $orion->getFoodDrainPerHour($planet));
        $orion->settleAllPlanets($player);
        $orion->suspendSettling(true);
        $orion->suspendSettling(false);
        $orion->creditLithiumIgnoringCap(new User(), 1000);

        $orion->processDueWavesForUser(1);
        $orion->processDueWaves(1);
        $this->assertSame([], $orion->getGalaxyAnomalies(1, 1, $player));
        $this->assertNull($orion->getAnomalyLastWaveAt(1, 1, 16));

        $this->assertFalse($orion->activateBooster(1, 'orion_resource_booster_10', 7));
        $this->assertSame([], $orion->getRunningBoosters(1));
    }

    public function testCoreBindsTheBridgeWhileOrionLivesInCore(): void
    {
        $this->assertInstanceOf(OrionBridge::class, resolve(Orion::class));
    }
}
