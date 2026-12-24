<?php

namespace Tests\Unit;

use OGame\Contracts\Orion;
use OGame\GameObjects\Models\StationObject;
use OGame\Models\FleetMission;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\NullOrion;
use Tests\OverridesModuleStatuses;
use Tests\UnitTestCase;

/**
 * NullOrion returns the neutral value of every Orion method (core without Orion).
 */
class NullOrionTest extends UnitTestCase
{
    use OverridesModuleStatuses;

    protected function moduleStatuses(): array
    {
        return ['Orion' => false];
    }

    public function testNeutralValues(): void
    {
        $orion = new NullOrion();
        $planet = $this->planetService;
        $player = $this->playerService;

        $this->assertFalse($orion->enabled());

        $scanner = new StationObject();
        $scanner->machine_name = 'interstellar_anomaly_scanner';
        $this->assertFalse($orion->objectConditionsMet($scanner, $planet));
        $this->assertNull($orion->getFixedConstructionTime('catalytic_convertor'));
        $this->assertNull($orion->getFixedConstructionTime('metal_mine'));
        $this->assertSame([], $orion->getFacilitiesObjects());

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
        $this->assertFalse($orion->settlesAnomalyAttackLater(new FleetMission()));
        $this->assertSame([], $orion->getGalaxyAnomalies(1, 1, $player));
        $this->assertNull($orion->getAnomalyLastWaveAt(1, 1, 16));

        $this->assertSame([], $orion->getRunningBoosters(1));
    }

    /**
     * Core binds NullOrion while the Orion module is disabled (the default).
     */
    public function testCoreBindsNullOrionWithoutTheModule(): void
    {
        $this->assertInstanceOf(NullOrion::class, resolve(Orion::class));
    }
}
