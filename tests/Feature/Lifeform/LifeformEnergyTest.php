<?php

namespace Tests\Feature\Lifeform;

use OGame\Enums\LifeformSpecies;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Planet;
use OGame\Services\LifeformService;
use OGame\Services\PlanetService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Lifeform energy hooks: Disruption Chamber (+1.5% production, -0.5% consumption per level), High-Performance
 * Transformer (+1% per level) and Volcanic Batteries (+0.25% per level, empire-wide research) in the energy
 * multiplier; lifeform buildings use energy per level. Confidence: live.
 */
class LifeformEnergyTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        resolve(SettingsService::class)->set('lifeforms_enabled', 1);

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
    }

    private function planet(): PlanetService
    {
        return resolve(PlayerServiceFactory::class)->make($this->currentUserId, true)->planets->getById($this->planetService->getPlanetId());
    }

    private function second(): PlanetService
    {
        $this->assertNotNull($this->secondPlanetService);

        return $this->secondPlanetService;
    }

    /**
     * Metal mine 10 (floor(10 * 10 * 1.1^10) = 259) and Magma Forge 10 (floor(40 * 10 * 1.1^10) = 1037), Disruption
     * Chamber 4: consumption (259 + 1037) * 0.98 = 1270.08, shown as 1270.
     */
    public function testLifeformBuildingConsumptionAndDisruptionChamberReduction(): void
    {
        $this->planetSetObjectLevel('metal_mine', 10);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12106, 10);
        $this->planetService->setLifeformLevel(12107, 4);
        $this->planetService->update();

        $planet = $this->planet();
        $this->assertSame(1270.0, $planet->energyConsumption()->get());
        $row = Planet::find($this->planetService->getPlanetId());
        $this->assertNotNull($row);
        $this->assertEqualsWithDelta(1270.08, $row->energy_used, 1e-9);
        $this->assertSame(1037, resolve(LifeformService::class)->getPlanetBuildingEnergyConsumption($planet));

        // Without the Disruption Chamber: 259 + 1037.
        $planet->setLifeformLevel(12107, 0);
        $planet->updateResourceProductionStats();
        $this->assertSame(1296.0, $this->planet()->energyConsumption()->get());
    }

    /**
     * Solar plant 20: floor(20 * 20 * 1.1^20) = 2690. Disruption Chamber 4: floor(2690 * 1.06) = 2851.
     */
    public function testDisruptionChamberRaisesEnergyProduction(): void
    {
        $this->planetSetObjectLevel('solar_plant', 20);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12107, 4);
        $this->planetService->update();

        $this->assertSame(2851.0, $this->planet()->energyProduction()->get());
    }

    /**
     * Mecha High-Performance Transformer 5: +5% energy, floor(2690 * 1.05) = 2824; its own use floor(40 * 5 *
     * 1.05^5) = 255.
     */
    public function testHighPerformanceTransformer(): void
    {
        $this->planetSetObjectLevel('solar_plant', 20);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->planetService->setLifeformLevel(13107, 5);
        $this->planetService->update();

        $planet = $this->planet();
        $this->assertSame(2824.0, $planet->energyProduction()->get());
        $this->assertSame(255.0, $planet->energyConsumption()->get());
    }

    /**
     * Volcanic Batteries 10 on two Rock'tal planets with Rock'tal XP 20: 2 * 0.0025 * 10 * 1.02 = +5.1% energy on
     * every planet. With Disruption Chamber 4 on the first: floor(2690 * (1 + 0.06 + 0.051)) = 2988.
     */
    public function testVolcanicBatteriesAreEmpireWide(): void
    {
        $this->planetSetObjectLevel('solar_plant', 20);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->second()->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12201, 10);
        $this->second()->setLifeformLevel(12201, 10);
        $this->planetService->setLifeformLevel(12107, 4);
        resolve(LifeformService::class)->setXpLevel(resolve(PlayerServiceFactory::class)->make($this->currentUserId), LifeformSpecies::Rocktal, 20);

        $this->planetService->update();
        $this->assertSame(2988.0, $this->planet()->energyProduction()->get());
    }
}
