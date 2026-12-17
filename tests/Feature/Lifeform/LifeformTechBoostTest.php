<?php

namespace Tests\Feature\Lifeform;

use OGame\Enums\LifeformSpecies;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Tech-boost buildings raise every lifeform research effect of their planet: factor 1 + XP + boost. Values
 * 3rd-party: Metropolis 0.5%, High-Performance Transformer 0.3%, Chip Mass Production 0.4% per level, Cloning
 * Laboratory 0.25% per level on Kaelesh research only.
 */
class LifeformTechBoostTest extends IsolatedAccountTestCase
{
    private LifeformService $lifeformService;

    protected function setUp(): void
    {
        parent::setUp();

        resolve(SettingsService::class)->set('lifeforms_enabled', 1);

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->lifeformService = resolve(LifeformService::class);
    }

    private function player(): PlayerService
    {
        return resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
    }

    private function second(): PlanetService
    {
        $this->assertNotNull($this->secondPlanetService);

        return $this->secondPlanetService;
    }

    /**
     * Mecha planet: High-Performance Transformer 10 (+3%) and Chip Mass Production 5 (+2%), Mecha XP 10 (+1%),
     * Automated Transport Lines 10: 0.0006 * 10 * 1.06 = +0.636% on every resource.
     */
    public function testMechaBoostBuildings(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->planetService->setLifeformLevel(13107, 10);
        $this->planetService->setLifeformLevel(13111, 5);
        $this->planetService->setLifeformLevel(13206, 10);
        $this->lifeformService->setXpLevel($this->player(), LifeformSpecies::Mechas, 10);

        $research = ObjectService::getLifeformResearchObjectById(13206);
        $this->assertEqualsWithDelta(0.05, $this->lifeformService->techBoost($this->planetService, $research), 1e-15);
        $this->assertEqualsWithDelta(1.06, $this->lifeformService->researchEffectFactor($this->planetService, $research), 1e-15);
        $this->assertEqualsWithDelta(0.00636, $this->lifeformService->sumResearchEffect($this->player(), LifeformEffectType::MetalProduction), 1e-15);
    }

    /**
     * Human Metropolis 4: +2% on the planet's research. A boost building of an inactive species gives nothing.
     */
    public function testMetropolisAndInactiveSpecies(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Humans);
        $this->planetService->setLifeformLevel(11111, 4);
        // High-Performance Extractors (Human slot 2, +0.06% per level) level 10.
        $this->planetService->setLifeformLevel(11202, 10);
        // A Mecha High-Performance Transformer kept from an earlier species: inactive.
        $this->planetService->setLifeformLevel(13107, 20);

        $this->assertEqualsWithDelta(0.0006 * 10 * 1.02, $this->lifeformService->sumResearchEffect($this->player(), LifeformEffectType::CrystalProduction), 1e-15);
    }

    /**
     * Kaelesh Cloning Laboratory 4 (+1%) boosts the Kaelesh research of its planet, not another species' research
     * picked into a slot: Psychoharmoniser 10 gives 0.0006 * 10 * 1.01, Automated Transport Lines 10 (Mecha, picked
     * into slot 6) 0.0006 * 10.
     */
    public function testCloningLaboratoryBoostsKaeleshResearchOnly(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Kaelesh);
        $this->planetService->setLifeformLevel(14107, 4);
        $this->planetService->setLifeformLevel(14212, 10);
        $this->planetService->setLifeformLevel(13206, 10);
        $this->lifeformService->placeResearch($this->planetService, 6, 13206);

        $this->assertEqualsWithDelta(0.00606 + 0.006, $this->lifeformService->sumResearchEffect($this->player(), LifeformEffectType::DeuteriumProduction), 1e-15);
        $this->assertSame(0.0, $this->lifeformService->techBoost($this->planetService, ObjectService::getLifeformResearchObjectById(13206)));
    }

    /**
     * The boost is per planet: a boost building on planet 1 does not raise planet 2's research.
     */
    public function testBoostIsLocalToItsPlanet(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->planetService->setLifeformLevel(13107, 10);
        $this->second()->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->second()->setLifeformLevel(13206, 10);

        $this->assertEqualsWithDelta(0.006, $this->lifeformService->sumResearchEffect($this->player(), LifeformEffectType::MetalProduction), 1e-15);
    }

    /**
     * Tech-boost buildings change production on other planets; plain production buildings act locally only.
     */
    public function testBoostBuildingsAffectEmpireProduction(): void
    {
        $this->assertTrue($this->lifeformService->affectsEmpireProduction(ObjectService::getLifeformObjectById(13107)));
        $this->assertTrue($this->lifeformService->affectsEmpireProduction(ObjectService::getLifeformObjectById(14107)));
        $this->assertFalse($this->lifeformService->affectsEmpireProduction(ObjectService::getLifeformObjectById(12106)));
        $this->assertTrue($this->lifeformService->affectsEmpireProduction(ObjectService::getLifeformObjectById(12207)));
        $this->assertFalse($this->lifeformService->affectsEmpireProduction(ObjectService::getLifeformObjectById(13208)));
    }
}
