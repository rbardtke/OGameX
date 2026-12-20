<?php

namespace Modules\Lifeform\Tests\Feature;

use Exception;
use Modules\Lifeform\Services\LifeformQueueService;
use Modules\Lifeform\Services\LifeformService;
use OGame\Contracts\Lifeforms;
use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\Factories\PlanetServiceFactory;
use OGame\Models\Resources;
use OGame\Services\NullLifeforms;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Species switch (sandbox rules): instant and free, keeps every species' levels and slot sets, cancels running
 * lifeform queues with a refund.
 */
class LifeformSpeciesSwitchTest extends IsolatedAccountTestCase
{
    private LifeformService $lifeformService;

    protected function setUp(): void
    {
        parent::setUp();

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->lifeformService = resolve(LifeformService::class);
    }

    public function testPickingTheFirstSpecies(): void
    {
        $this->lifeformService->switchSpecies($this->planetService, LifeformSpecies::Rocktal);

        $this->planetService->reloadPlanet();
        $this->assertSame(LifeformSpecies::Rocktal, $this->planetService->getLifeformSpecies());
    }

    public function testSwitchKeepsLevelsAndSlotSets(): void
    {
        $this->lifeformService->switchSpecies($this->planetService, LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12106, 12);
        $this->planetService->setLifeformLevel(12207, 8);
        $this->lifeformService->placeResearch($this->planetService, 2, 13202);

        $this->lifeformService->switchSpecies($this->planetService, LifeformSpecies::Mechas);

        // Rock'tal levels are kept but inactive.
        $this->assertSame(12, $this->planetService->getLifeformLevel(12106));
        $this->assertSame(0, $this->lifeformService->getBuildingLevel($this->planetService, 12106));
        $this->assertSame(0, $this->lifeformService->getResearchLevel($this->planetService, 12207));
        // The Mecha slot set is its own: slot 2 holds the Mecha research by default.
        $this->assertSame(13202, $this->lifeformService->getSlotPick($this->planetService, LifeformSpecies::Mechas, 2));
        $this->lifeformService->placeResearch($this->planetService, 2, 11202);

        // Switching back restores the Rock'tal set and makes its levels count again.
        $this->lifeformService->switchSpecies($this->planetService, LifeformSpecies::Rocktal);
        $this->assertSame(12, $this->lifeformService->getBuildingLevel($this->planetService, 12106));
        $this->assertSame(8, $this->lifeformService->getResearchLevel($this->planetService, 12207));
        $this->assertSame(13202, $this->lifeformService->getSlotPick($this->planetService, LifeformSpecies::Rocktal, 2));
        $this->assertSame(11202, $this->lifeformService->getSlotPick($this->planetService, LifeformSpecies::Mechas, 2));
    }

    public function testSwitchCancelsLifeformQueuesWithRefund(): void
    {
        $this->lifeformService->switchSpecies($this->planetService, LifeformSpecies::Rocktal);
        $this->planetAddResources(new Resources(10000000, 10000000, 10000000, 0));
        $before = $this->planetService->getResources();

        $queue = resolve(LifeformQueueService::class);
        $queue->add($this->planetService, 12106);
        $queue->add($this->planetService, 12106);
        $queue->add($this->planetService, 12201);
        $this->assertNotEquals($before, $this->planetService->getResources());

        $this->lifeformService->switchSpecies($this->planetService, LifeformSpecies::Kaelesh);

        $this->assertEquals($before, $this->planetService->getResources());
        $this->assertCount(0, $queue->retrieveQueueItems($this->planetService, LifeformQueueKind::Building));
        $this->assertCount(0, $queue->retrieveQueueItems($this->planetService, LifeformQueueKind::Research));
        $this->assertSame(LifeformSpecies::Kaelesh, $this->planetService->getLifeformSpecies());
    }

    public function testSwitchingToTheSameSpeciesKeepsQueues(): void
    {
        $this->lifeformService->switchSpecies($this->planetService, LifeformSpecies::Rocktal);
        $this->planetAddResources(new Resources(10000000, 10000000, 10000000, 0));
        $queue = resolve(LifeformQueueService::class);
        $queue->add($this->planetService, 12106);

        $this->lifeformService->switchSpecies($this->planetService, LifeformSpecies::Rocktal);

        $this->assertNotNull($queue->getCurrentItem($this->planetService, LifeformQueueKind::Building));
    }

    public function testSwitchNeedsLifeformsEnabled(): void
    {
        // The Lifeform module disabled: core's NullLifeforms.
        $this->app->bind(Lifeforms::class, NullLifeforms::class);

        $this->expectException(Exception::class);
        $this->lifeformService->switchSpecies($this->planetService, LifeformSpecies::Rocktal);
    }

    public function testMoonsCannotHaveALifeform(): void
    {
        $moon = resolve(PlanetServiceFactory::class)->createMoonForPlanet($this->planetService, 2000000, 20);
        $this->assertSame(LifeformSpecies::None, $this->lifeformService->getSpecies($moon));

        $this->expectException(Exception::class);
        $this->lifeformService->switchSpecies($moon, LifeformSpecies::Rocktal);
    }

    /**
     * Live: every lifeform page shows only "Lifeform management not possible." while a moon is selected.
     */
    public function testLifeformPagesOnAMoon(): void
    {
        $moon = resolve(PlanetServiceFactory::class)->createMoonForPlanet($this->planetService, 2000000, 20);

        foreach (['/lifeform', '/lifeform/research', '/lifeform/settings'] as $url) {
            $response = $this->get($url . '?cp=' . $moon->getPlanetId());
            $response->assertStatus(200);
            $response->assertSee('Lifeform management not possible.');
            $response->assertSee('No lifeforms');
            $response->assertDontSee('id="lifeformSpecies"', false);
            $response->assertDontSee('id="lifeformXp"', false);
        }
    }
}
