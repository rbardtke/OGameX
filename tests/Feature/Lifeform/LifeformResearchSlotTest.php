<?php

namespace Tests\Feature\Lifeform;

use Exception;
use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\Models\Resources;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\IsolatedAccountTestCase;

/**
 * Lifeform research data (cost base * factor^(L-1) * L) and the per-planet, per-species research slots.
 */
class LifeformResearchSlotTest extends IsolatedAccountTestCase
{
    private LifeformService $lifeformService;

    protected function setUp(): void
    {
        parent::setUp();

        resolve(SettingsService::class)->set('lifeforms_enabled', 1);

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->lifeformService = resolve(LifeformService::class);
    }

    public function testThereAreEighteenResearchPerSpeciesOnePerSlot(): void
    {
        $research = ObjectService::getLifeformResearchObjects();
        $this->assertCount(72, $research);

        foreach (LifeformSpecies::playable() as $species) {
            $ofSpecies = array_values(array_filter($research, fn ($r) => $r->species === $species));
            $this->assertSame(range(1, 18), array_map(fn ($r) => $r->getSlot(), $ofSpecies));
            $this->assertSame(array_map(fn ($slot) => $species->researchId($slot), range(1, 18)), array_map(fn ($r) => $r->id, $ofSpecies));
        }

        $this->assertSame(GameObjectType::LifeformResearch, ObjectService::getLifeformResearchObjectById(13201)->type);
        $this->assertSame(1, ObjectService::getLifeformResearchObjectById(13206)->getTier());
        $this->assertSame(2, ObjectService::getLifeformResearchObjectById(12207)->getTier());
        $this->assertSame(3, ObjectService::getLifeformResearchObjectById(12218)->getTier());
    }

    /**
     * @return array<string, array{int, int, array{int, int, int}}>
     */
    public static function costProvider(): array
    {
        return [
            // Rock'tal Depth Sounding: 70000/40000/20000, factor 1.5.
            'depth sounding 1' => [12207, 1, [70000, 40000, 20000]],
            'depth sounding 10' => [12207, 10, [26910351, 15377343, 7688671]],
            'depth sounding 20' => [12207, 20, [3103572948, 1773470256, 886735128]],
            // Mecha Catalyser Technology: 10000/6000/1000, factor 1.5.
            'catalyser 1' => [13201, 1, [10000, 6000, 1000]],
            'catalyser 10' => [13201, 10, [3844335, 2306601, 384433]],
            'catalyser 20' => [13201, 20, [443367564, 266020538, 44336756]],
            // Rock'tal Collector Enhancement: 300000/180000/120000, factor 1.7.
            'collector enhancement 10' => [12218, 10, [355763629, 213458177, 142305451]],
        ];
    }

    /**
     * @param array{int, int, int} $expected
     */
    #[DataProvider('costProvider')]
    public function testCostPerLevel(int $objectId, int $level, array $expected): void
    {
        $price = ObjectService::getObjectRawPrice(ObjectService::getLifeformObjectById($objectId)->machine_name, $level);

        $this->assertEquals(new Resources($expected[0], $expected[1], $expected[2], 0), $price);
    }

    public function testCumulativeCost(): void
    {
        $this->assertEquals(new Resources(9266404, 5559842, 926638, 0), ObjectService::getObjectCumulativeCost('lf_catalyser_technology', 10));
    }

    public function testSlotsDefaultToTheSpeciesOwnResearch(): void
    {
        $this->assertSame([], $this->lifeformService->getSlotPicks($this->planetService, LifeformSpecies::None));

        $picks = $this->lifeformService->getSlotPicks($this->planetService, LifeformSpecies::Rocktal);
        $this->assertSame(array_combine(range(1, 18), range(12201, 12218)), $picks);
    }

    public function testAnySpeciesResearchCanBePickedForItsSlot(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);

        $this->lifeformService->placeResearch($this->planetService, 1, 13201);

        $this->assertSame(13201, $this->lifeformService->getSlotPick($this->planetService, LifeformSpecies::Rocktal, 1));
        // Other species' slot sets are untouched.
        $this->assertSame(13201, $this->lifeformService->getSlotPick($this->planetService, LifeformSpecies::Mechas, 1));
        $this->assertSame(11201, $this->lifeformService->getSlotPick($this->planetService, LifeformSpecies::Humans, 1));

        // Picks persist.
        $this->planetService->reloadPlanet();
        $this->assertSame(13201, $this->lifeformService->getSlotPick($this->planetService, LifeformSpecies::Rocktal, 1));
    }

    public function testOnlyActiveSlotResearchCounts(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12201, 4);
        $this->planetService->setLifeformLevel(13201, 6);

        $this->assertSame(4, $this->lifeformService->getResearchLevel($this->planetService, 12201));
        $this->assertSame(0, $this->lifeformService->getResearchLevel($this->planetService, 13201));

        $this->lifeformService->placeResearch($this->planetService, 1, 13201);

        $this->assertSame(0, $this->lifeformService->getResearchLevel($this->planetService, 12201));
        $this->assertSame(4, $this->lifeformService->getResearchLevel($this->planetService, 12201, false));
        $this->assertSame(6, $this->lifeformService->getResearchLevel($this->planetService, 13201));
        $this->assertCount(18, $this->lifeformService->getActiveResearchLevels($this->planetService));
    }

    public function testResearchMustMatchTheSlot(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);

        $this->expectException(Exception::class);
        $this->lifeformService->pickResearch($this->planetService, 2, 13201);
    }

    public function testPickNeedsASpecies(): void
    {
        $this->expectException(Exception::class);
        $this->lifeformService->pickResearch($this->planetService, 1, 13201);
    }
}
