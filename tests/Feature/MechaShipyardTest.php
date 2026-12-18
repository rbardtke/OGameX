<?php

namespace Tests\Feature;

use OGame\Enums\LifeformSpecies;
use OGame\Models\Resources;
use OGame\Models\UnitQueue;
use OGame\Services\LifeformService;
use OGame\Services\SettingsService;
use OGame\Services\UnitQueueService;
use Tests\IsolatedAccountTestCase;

/**
 * The Mecha Shipyard: a second shipyard queue on Mecha planets from Automatised Assembly Centre level 20 (one order),
 * one more order every two levels; it builds in parallel with the planet's Shipyard.
 */
class MechaShipyardTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->planetSetObjectLevel('shipyard', 4);
        $this->playerSetResearchLevel('combustion_drive', 1);
        $this->planetAddResources(new Resources(10000000, 10000000, 10000000, 0));
    }

    private function order(int $shipyard, int $amount = 10): void
    {
        $this->post('/shipyard/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 204, 'amount' => $amount, 'selectedShipyard' => $shipyard]);
    }

    public function testSlotsComeFromTheAssemblyCentre(): void
    {
        $queue = resolve(UnitQueueService::class);
        $this->assertSame(0, $queue->mechaShipyardSlots($this->planetService));

        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->planetService->setLifeformLevel(UnitQueueService::ASSEMBLY_CENTRE, 19);
        $this->assertSame(0, $queue->mechaShipyardSlots($this->planetService));
        $this->planetService->setLifeformLevel(UnitQueueService::ASSEMBLY_CENTRE, 20);
        $this->assertSame(1, $queue->mechaShipyardSlots($this->planetService));
        $this->planetService->setLifeformLevel(UnitQueueService::ASSEMBLY_CENTRE, 23);
        $this->assertSame(2, $queue->mechaShipyardSlots($this->planetService));

        // Not on other species' planets.
        $this->planetService->setLifeformSpecies(LifeformSpecies::Humans);
        $this->assertSame(0, $queue->mechaShipyardSlots($this->planetService));
    }

    public function testBuildsInParallelWithItsOwnSlots(): void
    {
        // Without the Assembly Centre an order for the Mecha Shipyard is refused.
        $this->order(UnitQueueService::MECHA_SHIPYARD);
        $this->assertSame(0, UnitQueue::where('planet_id', $this->planetService->getPlanetId())->count());

        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->planetService->setLifeformLevel(UnitQueueService::ASSEMBLY_CENTRE, 20);
        $this->get('/ajax/shipyard?technology=204')->assertStatus(200)
            ->assertSee('radioShipyardSelection', false)->assertSee('Mecha Shipyard');

        $this->order(UnitQueueService::SHIPYARD, 50);
        $this->order(UnitQueueService::MECHA_SHIPYARD, 50);
        $this->order(UnitQueueService::MECHA_SHIPYARD, 50);

        $normal = UnitQueue::where('planet_id', $this->planetService->getPlanetId())->where('shipyard', UnitQueueService::SHIPYARD)->firstOrFail();
        $mecha = UnitQueue::where('planet_id', $this->planetService->getPlanetId())->where('shipyard', UnitQueueService::MECHA_SHIPYARD)->get();
        // One slot: the second Mecha order is refused; the Mecha order starts now, beside the Shipyard order.
        $this->assertCount(1, $mecha);
        $this->assertSame($normal->time_start, ($mecha->first() ?? $this->fail())->time_start);

        // The lifeform cannot be changed while the Mecha Shipyard builds.
        resolve(SettingsService::class)->set('lifeforms_enabled', 1);
        $this->expectExceptionMessage('Mecha Shipyard');
        resolve(LifeformService::class)->switchSpecies($this->planetService, LifeformSpecies::Humans);
    }
}
