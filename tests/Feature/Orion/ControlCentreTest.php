<?php

namespace Tests\Feature\Orion;

use OGame\Models\BuildingQueue;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\ControlCentreService;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * The Orion Control Centre buildings (4001–4007).
 */
class ControlCentreTest extends IsolatedAccountTestCase
{
    /**
     * Ids, names and level-1 costs.
     */
    public function testDefinitions(): void
    {
        $expected = [
            4001 => ['intergalactic_recovery_centre', 'Intergalactic Recovery Centre', 75000, 52500, 22500],
            4002 => ['lithium_electrolysis_lab', 'Lithium Electrolysis Lab', 52500, 37500, 37500],
            4003 => ['metal_recycling_unit', 'Metal Recycling Unit', 112500, 37500, 18000],
            4004 => ['crystal_finishing_station', 'Crystal Finishing Station', 37500, 67500, 27000],
            4005 => ['anomaly_analysis_centre', 'Anomaly Analysis Centre', 67500, 37500, 22500],
            4006 => ['high_pressure_deuterium_tanks', 'High-Pressure Deuterium Tanks', 30000, 37500, 45000],
            4007 => ['catalytic_convertor', 'Catalytic Convertor', 127500, 112500, 52500],
        ];

        foreach ($expected as $id => [$machineName, $title, $metal, $crystal, $deuterium]) {
            $object = ObjectService::getObjectById($id);
            $this->assertSame($machineName, $object->machine_name);
            $this->assertSame($title, $object->title);
            $this->assertFalse($object->consumesPlanetField, $title . ' must not take a field.');

            $price = ObjectService::getObjectRawPrice($machineName, 1);
            $this->assertSame((float)$metal, $price->metal->get());
            $this->assertSame((float)$crystal, $price->crystal->get());
            $this->assertSame((float)$deuterium, $price->deuterium->get());
        }
    }

    /**
     * Costs grow ×1.5 per level, floored.
     */
    public function testCostGrowth(): void
    {
        $level2 = ObjectService::getObjectRawPrice('intergalactic_recovery_centre', 2);
        $this->assertSame(112500.0, $level2->metal->get());
        $this->assertSame(78750.0, $level2->crystal->get());
        $this->assertSame(33750.0, $level2->deuterium->get());

        // 75,000 × 1.5^9 = 2,883,251.95…
        $level10 = ObjectService::getObjectRawPrice('intergalactic_recovery_centre', 10);
        $this->assertSame(2883251.0, $level10->metal->get());
        $this->assertSame(2018276.0, $level10->crystal->get());
        $this->assertSame(864975.0, $level10->deuterium->get());

        // 18,000 × 1.5^3 = 60,750
        $this->assertSame(60750.0, ObjectService::getObjectRawPrice('metal_recycling_unit', 4)->deuterium->get());
    }

    /**
     * Every level builds in 1 second (live).
     */
    public function testBuildTimeIsOneSecond(): void
    {
        $this->planetSetObjectLevel('catalytic_convertor', 20);
        $this->assertSame(1, $this->planetService->getBuildingConstructionTime('catalytic_convertor'));
        $this->assertSame(1, $this->planetService->getBuildingConstructionTime('intergalactic_recovery_centre'));
    }

    /**
     * Control Centre levels take no field.
     */
    public function testTakesNoField(): void
    {
        $before = $this->planetService->getBuildingCount();
        $this->planetSetObjectLevel('high_pressure_deuterium_tanks', 12);
        $this->assertSame($before, $this->planetService->getBuildingCount());
    }

    /**
     * Each building unlocks after completing an anomaly mission of level 50, 100, … 350, in id order.
     */
    public function testUnlockByCompletedMissionLevel(): void
    {
        resolve(SettingsService::class)->set('orion_enabled', 1);
        $order = [
            'intergalactic_recovery_centre',
            'lithium_electrolysis_lab',
            'metal_recycling_unit',
            'crystal_finishing_station',
            'anomaly_analysis_centre',
            'high_pressure_deuterium_tanks',
            'catalytic_convertor',
        ];

        foreach ($order as $index => $machineName) {
            $unlockLevel = 50 * ($index + 1);

            $this->setMissionLevel($unlockLevel - 1);
            $this->assertFalse(ObjectService::objectRequirementsMet($machineName, $this->planetService), $machineName . ' unlocked too early.');

            $this->setMissionLevel($unlockLevel);
            $this->assertTrue(ObjectService::objectRequirementsMet($machineName, $this->planetService), $machineName . ' not unlocked at ' . $unlockLevel . '.');
        }
    }

    /**
     * Without Orion nothing is unlocked.
     */
    public function testLockedWithoutOrion(): void
    {
        $this->setMissionLevel(350);
        $this->assertFalse(ObjectService::objectRequirementsMet('intergalactic_recovery_centre', $this->planetService));
    }

    /**
     * An unlocked Control Centre building can be queued; a locked one cannot.
     */
    public function testBuildRequest(): void
    {
        resolve(SettingsService::class)->set('orion_enabled', 1);
        $this->planetAddResources(new Resources(500000, 500000, 500000, 0));

        $this->post('/facilities/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 4001]);
        $this->assertFalse(BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('object_id', 4001)->exists());

        $this->setMissionLevel(50);
        $this->addFacilitiesBuildRequest('intergalactic_recovery_centre');
        $this->assertTrue(BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('object_id', 4001)->exists());
    }

    /**
     * Bonuses are summed over all planets; known effects at +0.2%/level (4003, 4004, 4006) and the
     * Catalytic Convertor's fee cut (live: 151 levels take 7.55% off the fee).
     */
    public function testEffectsAreSummedOverPlanets(): void
    {
        $planetIds = Planet::where('user_id', $this->currentUserId)->pluck('id')->all();
        $this->assertGreaterThanOrEqual(2, count($planetIds));

        Planet::where('id', $planetIds[0])->update([
            'metal_recycling_unit' => 3,
            'crystal_finishing_station' => 4,
            'high_pressure_deuterium_tanks' => 6,
            'catalytic_convertor' => 100,
        ]);
        Planet::where('id', $planetIds[1])->update([
            'metal_recycling_unit' => 2,
            'crystal_finishing_station' => 1,
            'high_pressure_deuterium_tanks' => 4,
            'catalytic_convertor' => 51,
        ]);

        $service = resolve(ControlCentreService::class);
        $this->assertSame(151, $service->getSummedLevel($this->currentUserId, 'catalytic_convertor'));
        $this->assertEqualsWithDelta(1.010, $service->getMetalRewardFactor($this->currentUserId), 1e-9);
        $this->assertEqualsWithDelta(1.010, $service->getCrystalRewardFactor($this->currentUserId), 1e-9);
        $this->assertEqualsWithDelta(1.020, $service->getDeuteriumRewardFactor($this->currentUserId), 1e-9);
        $this->assertEqualsWithDelta(0.9245, $service->getConversionFeeFactor($this->currentUserId), 1e-9);
    }

    /**
     * Without any Control Centre levels every factor is neutral.
     */
    public function testNeutralFactorsWithoutBuildings(): void
    {
        $service = resolve(ControlCentreService::class);
        $this->assertSame(1.0, $service->getDeuteriumRewardFactor($this->currentUserId));
        $this->assertSame(1.0, $service->getConversionFeeFactor($this->currentUserId));
    }

    /**
     * Admins can set the completed mission level on the developer shortcuts page.
     */
    public function testDeveloperShortcutSetsMissionLevel(): void
    {
        $user = auth()->user();
        if ($user === null) {
            $this->fail('Not authenticated.');
        }
        $user->assignRole('admin');

        $this->post('/admin/developer-shortcuts', [
            '_token' => csrf_token(),
            'set_orion_mission_level' => '1',
            'orion_mission_level' => '150',
        ]);

        $this->assertSame(150, User::findOrFail($this->currentUserId)->orion_max_completed_mission_level);
    }

    private function setMissionLevel(int $level): void
    {
        $user = $this->planetService->getPlayer()?->getUser();
        if ($user === null) {
            $this->fail('User not found.');
        }
        $user->orion_max_completed_mission_level = $level;
        $user->save();
    }
}
