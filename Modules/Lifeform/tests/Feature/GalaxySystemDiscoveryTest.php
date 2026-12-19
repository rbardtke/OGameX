<?php

namespace Modules\Lifeform\Tests\Feature;

use Modules\Lifeform\GameConstants\DiscoveryConstants;
use Modules\Lifeform\Services\DiscoveryService;
use OGame\Models\PlanetLifeformLevel;
use OGame\Models\Resources;
use Tests\IsolatedAccountTestCase;

/**
 * The galaxy header's Discoveries button: discovery missions to a whole system.
 */
class GalaxySystemDiscoveryTest extends IsolatedAccountTestCase
{
    /**
     * Discoveries to a whole system stop when the fleet slots are used up.
     */
    public function testSystemDiscoveryUsesFleetSlots(): void
    {
        PlanetLifeformLevel::query()->create(['planet_id' => $this->planetService->getPlanetId(), 'object_id' => DiscoveryConstants::ENVOYS_ID, 'level' => 1]);
        $this->playerSetResearchLevel('computer_technology', 2);
        $this->planetAddResources(new Resources(1_000_000, 1_000_000, 1_000_000, 0));
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $free = $player->getFleetSlotsMax() - $player->getFleetSlotsInUse();

        $coordinates = $this->planetService->getPlanetCoordinates();
        $this->post('/ajax/galaxy/discover-system', ['galaxy' => $coordinates->galaxy, 'system' => $coordinates->system])
            ->assertStatus(200)->assertJsonPath('response.shipsSent', $free);
        $this->assertSame($player->getFleetSlotsMax(), $player->getFleetSlotsInUse());
        $this->assertSame(__('t_ingame.galaxy.discovery_fleet_slots'), resolve(DiscoveryService::class)->status($player, $this->planetService, $coordinates));
    }
}
