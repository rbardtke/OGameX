<?php

namespace Modules\Lifeform\Tests\Feature;

use Modules\Lifeform\GameObjects\LifeformBuildingObjects;
use Modules\Lifeform\Services\LifeformService;
use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\Models\Resources;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\IsolatedAccountTestCase;

/**
 * Lifeform building data: cost base * factor^(L-1) * L, time L * base * factor^L / ((1 + robotics) * 2^nanite) / speed,
 * energy use floor(base * L * factor^L). Expected values computed independently with exact rational arithmetic.
 */
class LifeformBuildingDataTest extends IsolatedAccountTestCase
{
    public function testThereAreTwelveBuildingsPerSpecies(): void
    {
        $buildings = ObjectService::getLifeformBuildingObjects();
        $this->assertCount(48, $buildings);

        foreach (LifeformSpecies::playable() as $species) {
            $ids = array_map(fn ($b) => $b->id, array_values(array_filter($buildings, fn ($b) => $b->species === $species)));
            $this->assertSame(array_map(fn ($i) => $species->buildingId($i), range(1, 12)), $ids);
        }

        foreach ($buildings as $building) {
            $this->assertSame(GameObjectType::LifeformBuilding, $building->type);
            $this->assertFalse($building->consumesPlanetField);
            $this->assertNotSame('', $building->title);
        }
    }

    public function testLifeformObjectsStayOutOfTheRegularObjectList(): void
    {
        foreach (ObjectService::getObjects() as $object) {
            $this->assertNotSame(GameObjectType::LifeformBuilding, $object->type);
            $this->assertNotSame(GameObjectType::LifeformResearch, $object->type);
        }
    }

    /**
     * @return array<string, array{int, int, array{int, int, int}}>
     */
    public static function costProvider(): array
    {
        return [
            // Rock'tal Magma Forge: 10000/8000/1000, factor 1.4.
            'magma forge 1' => [12106, 1, [10000, 8000, 1000]],
            'magma forge 10' => [12106, 10, [2066104, 1652883, 206610]],
            'magma forge 20' => [12106, 20, [119526079, 95620863, 11952607]],
            // Mecha High-Performance Transformer: 35000/15000/10000, factor 1.5.
            'transformer 1' => [13107, 1, [35000, 15000, 10000]],
            'transformer 10' => [13107, 10, [13455175, 5766503, 3844335]],
            'transformer 20' => [13107, 20, [1551786474, 665051346, 443367564]],
            // Academy of Sciences level 3: 5000 * 1.7^2 * 3 = 43350 exactly (float arithmetic gives 43349.99...).
            'academy of sciences 3' => [11104, 3, [43350, 27744, 13005]],
        ];
    }

    /**
     * @param array{int, int, int} $expected
     */
    #[DataProvider('costProvider')]
    public function testCostPerLevel(int $objectId, int $level, array $expected): void
    {
        $object = ObjectService::getLifeformObjectById($objectId);
        $price = ObjectService::getObjectRawPrice($object->machine_name, $level);

        $this->assertSame((float)$expected[0], $price->metal->get());
        $this->assertSame((float)$expected[1], $price->crystal->get());
        $this->assertSame((float)$expected[2], $price->deuterium->get());
        $this->assertSame(0.0, $price->energy->get());

        $this->assertEquals($price, resolve(LifeformService::class)->getPrice($this->planetService, $objectId, $level));
    }

    public function testCumulativeCostSumsEveryLevel(): void
    {
        $cumulative = ObjectService::getObjectCumulativeCost('lf_magma_forge', 10);

        $this->assertEquals(new Resources(5486023, 4388818, 548600, 0), $cumulative);
    }

    /**
     * @return array<string, array{int, int, int, int, int, int}>
     */
    public static function timeProvider(): array
    {
        return [
            // [object id, level, robotics, nanite, economy speed, seconds]
            'magma forge 10' => [12106, 10, 10, 5, 1, 783],
            'magma forge 20' => [12106, 20, 10, 0, 5, 138217],
            'transformer 1' => [13107, 1, 0, 0, 1, 22400],
            'transformer 10' => [13107, 10, 10, 2, 8, 13147],
            'transformer 20' => [13107, 20, 15, 7, 8, 16341],
            'meditation enclave 1 (minimum 1 s)' => [12101, 1, 10, 5, 1, 1],
            // Biosphere Farm with the live time factor 1.21: about 13h 25m (ogame-go's 1.25 would give 536096 s).
            'biosphere farm 74' => [11102, 74, 15, 9, 10, 48308],
        ];
    }

    #[DataProvider('timeProvider')]
    public function testConstructionTime(int $objectId, int $level, int $robotics, int $nanite, int $speed, int $expected): void
    {
        resolve(SettingsService::class)->set('economy_speed', $speed);
        $this->planetService->setObjectLevel(ObjectService::getObjectByMachineName('robot_factory')->id, $robotics);
        $this->planetService->setObjectLevel(ObjectService::getObjectByMachineName('nano_factory')->id, $nanite);

        $this->assertSame($expected, resolve(LifeformService::class)->getBuildingConstructionTime($this->planetService, $objectId, $level));
    }

    public function testEnergyUse(): void
    {
        $this->assertSame(1037, ObjectService::getLifeformBuildingObjectById(12106)->getEnergyConsumption(10));
        $this->assertSame(2122, ObjectService::getLifeformBuildingObjectById(13107)->getEnergyConsumption(20));
        $this->assertSame(1485, ObjectService::getLifeformBuildingObjectById(12108)->getEnergyConsumption(5));
        $this->assertSame(0, ObjectService::getLifeformBuildingObjectById(12107)->getEnergyConsumption(10));
        $this->assertNull(ObjectService::getLifeformBuildingObjectById(11101)->getEnergyConsumption(10));
        $this->assertSame('live', ObjectService::getLifeformBuildingObjectById(12106)->energyUseConfidence);

        // Energy needed to build the food buildings is data only: 10 * 1.03^(L-1) * L for the Crystal Farm.
        $this->assertSame(20, ObjectService::getLifeformBuildingObjectById(12102)->getBuildEnergy(2));
    }

    public function testEffectsAreStoredAsData(): void
    {
        $magmaForge = ObjectService::getLifeformBuildingObjectById(12106);
        $effects = $magmaForge->getEffects(LifeformEffectType::MetalProduction);
        $this->assertCount(1, $effects);
        $this->assertSame(0.02, $effects[0]->perLevel);
        $this->assertSame('live', $effects[0]->confidence);
        $this->assertEqualsWithDelta(0.2, $effects[0]->valueAtLevel(10), 1e-12);

        $megalith = ObjectService::getLifeformBuildingObjectById(12108);
        $time = $megalith->getEffects(LifeformEffectType::BuildTimeReduction)[0];
        $this->assertSame(0.5, $time->max);
        $this->assertSame(range(12101, 12112), $time->targets);

        // Research building cost reduction counts from level 2 on.
        $runeTechnologium = ObjectService::getLifeformBuildingObjectById(12103);
        $cost = $runeTechnologium->getEffects(LifeformEffectType::LifeformResearchCostReduction)[0];
        $this->assertSame(0.0, $cost->valueAtLevel(1));
        $this->assertEqualsWithDelta(0.005, $cost->valueAtLevel(2), 1e-12);

        $this->assertSame(1.21, LifeformBuildingObjects::BIOSPHERE_FARM_TIME_FACTOR);
    }
}
