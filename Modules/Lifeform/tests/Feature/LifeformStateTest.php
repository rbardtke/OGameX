<?php

namespace Modules\Lifeform\Tests\Feature;

use Modules\Lifeform\Services\LifeformsBridge;
use Modules\Lifeform\Services\LifeformService;
use OGame\Contracts\Lifeforms;
use OGame\Enums\LifeformSpecies;
use OGame\Models\Planet;
use OGame\Models\PlanetLifeformLevel;
use OGame\Services\NullLifeforms;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Module flag, per-planet species and lifeform level storage.
 */
class LifeformStateTest extends IsolatedAccountTestCase
{
    /**
     * Lifeforms are on while the Lifeform module is enabled (it binds the bridge); core's NullLifeforms fallback
     * (the module disabled) turns them off.
     */
    public function testLifeformsAreOnWhileTheModuleIsEnabled(): void
    {
        $this->assertInstanceOf(LifeformsBridge::class, app(Lifeforms::class));
        $this->assertTrue(resolve(SettingsService::class)->lifeformsEnabled());
        $this->assertTrue(resolve(LifeformService::class)->isEnabled());

        $this->app->bind(Lifeforms::class, NullLifeforms::class);
        $this->assertFalse(resolve(SettingsService::class)->lifeformsEnabled());
        $this->assertFalse(resolve(LifeformService::class)->isEnabled());
    }

    public function testNewPlanetHasNoSpecies(): void
    {
        $this->assertSame(LifeformSpecies::None, $this->planetService->getLifeformSpecies());
        $this->assertSame(LifeformSpecies::None, resolve(LifeformService::class)->getSpecies($this->planetService));
    }

    public function testSpeciesIsStoredOnThePlanet(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->reloadPlanet();

        $this->assertSame(LifeformSpecies::Rocktal, $this->planetService->getLifeformSpecies());
        $this->assertSame(2, Planet::find($this->planetService->getPlanetId())?->lifeform_species);
    }

    public function testLevelsAreStoredPerPlanetAndObject(): void
    {
        $this->planetService->setLifeformLevel(12106, 7);
        $this->planetService->setLifeformLevel(13201, 3);
        $this->planetService->setLifeformLevel(12106, 8);

        $this->planetService->reloadPlanet();

        $this->assertSame(8, $this->planetService->getLifeformLevel(12106));
        $this->assertSame(3, $this->planetService->getLifeformLevel(13201));
        $this->assertSame(0, $this->planetService->getLifeformLevel(12101));
        $this->assertSame([12106 => 8, 13201 => 3], $this->planetService->getLifeformLevels());
        $this->assertSame(2, PlanetLifeformLevel::where('planet_id', $this->planetService->getPlanetId())->count());

        // The second planet has its own levels.
        $this->assertNotNull($this->secondPlanetService);
        $this->assertSame(0, $this->secondPlanetService->getLifeformLevel(12106));
    }

    public function testBuildingLevelCountsOnlyForTheActiveSpecies(): void
    {
        $lifeformService = resolve(LifeformService::class);
        $this->planetService->setLifeformLevel(12106, 5);

        // No species: nothing is active, but the stored level is kept.
        $this->assertSame(0, $lifeformService->getBuildingLevel($this->planetService, 12106));
        $this->assertSame(5, $lifeformService->getBuildingLevel($this->planetService, 12106, false));

        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->assertSame(5, $lifeformService->getBuildingLevel($this->planetService, 12106));

        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->assertSame(0, $lifeformService->getBuildingLevel($this->planetService, 12106));
        $this->assertSame(5, $lifeformService->getBuildingLevel($this->planetService, 12106, false));
    }

    public function testObjectIdHelpers(): void
    {
        $this->assertSame(12101, LifeformSpecies::Rocktal->buildingId(1));
        $this->assertSame(13112, LifeformSpecies::Mechas->buildingId(12));
        $this->assertSame(14218, LifeformSpecies::Kaelesh->researchId(18));
        $this->assertSame(LifeformSpecies::Humans, LifeformSpecies::fromObjectId(11205));
        $this->assertSame(LifeformSpecies::None, LifeformSpecies::fromObjectId(122));
        $this->assertSame(7, LifeformSpecies::slotOfResearchId(13207));
        $this->assertSame(1, LifeformSpecies::tierOfSlot(6));
        $this->assertSame(2, LifeformSpecies::tierOfSlot(7));
        $this->assertSame(3, LifeformSpecies::tierOfSlot(18));
    }
}
