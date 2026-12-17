<?php

namespace Tests\Feature;

use OGame\Enums\AllianceClass;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameConstants\DiscoveryConstants;
use OGame\Models\FleetMission;
use OGame\Models\PlanetLifeformLevel;
use OGame\Models\Resources;
use OGame\Services\AllianceClassService;
use OGame\Services\AllianceService;
use OGame\Services\DiscoveryService;
use OGame\Services\ObjectService;
use OGame\Services\PhalanxService;
use Tests\IsolatedAccountTestCase;

/**
 * The galaxy header's system actions: Discoveries (whole system), System Phalanx (Researchers), System Espionage
 * (Warriors).
 */
class GalaxySystemActionsTest extends IsolatedAccountTestCase
{
    private function selectAllianceClass(AllianceClass $class): void
    {
        $alliance = resolve(AllianceService::class)->createAlliance($this->currentUserId, 'T' . substr(uniqid(), -6), 'System test ' . uniqid());
        resolve(AllianceClassService::class)->selectClass($alliance->id, $this->currentUserId, $class);
    }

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

    /**
     * System espionage needs the Warriors class and sends the chosen number of probes to each target.
     */
    public function testSystemEspionage(): void
    {
        $target = $this->getNearbyForeignPlanet();
        $coordinates = $target->getPlanetCoordinates();
        $this->post('/ajax/galaxy/spy-system', ['galaxy' => $coordinates->galaxy, 'system' => $coordinates->system])
            ->assertJsonPath('response.success', false)->assertJsonPath('response.message', __('t_ingame.galaxy.system_espionage_warriors'));

        $this->selectAllianceClass(AllianceClass::WARRIOR);
        $this->planetAddUnit('espionage_probe', 50);
        $this->playerSetResearchLevel('computer_technology', 20);
        $this->playerSetResearchLevel('espionage_technology', 5);
        $this->playerSetResearchLevel('combustion_drive', 5);
        $this->planetAddResources(new Resources(0, 0, 100_000, 0));
        $this->post('/ajax/galaxy/spy-system', ['galaxy' => $coordinates->galaxy, 'system' => $coordinates->system, 'probes' => 2, 'bodies' => 'planets', 'hours' => 0, 'activity' => 'all'])
            ->assertStatus(200)->assertJsonPath('response.success', true);

        $mission = FleetMission::query()->where('user_id', $this->currentUserId)->where('mission_type', 6)
            ->where('galaxy_to', $coordinates->galaxy)->where('system_to', $coordinates->system)->where('position_to', $coordinates->position)->first();
        $this->assertNotNull($mission);
        $this->assertSame(2, (int)$mission->espionage_probe);
    }

    /**
     * System phalanx needs the Researchers class and a moon with a Sensor Phalanx; it costs 40,000 deuterium.
     */
    public function testSystemPhalanx(): void
    {
        $coordinates = $this->planetService->getPlanetCoordinates();
        $this->post('/ajax/phalanx/scan-system', ['galaxy' => $coordinates->galaxy, 'system' => $coordinates->system])
            ->assertJsonPath('is_error', true)->assertJsonPath('error_message', __('t_ingame.galaxy.system_phalanx_researchers'));

        $this->selectAllianceClass(AllianceClass::RESEARCHER);
        $this->post('/ajax/phalanx/scan-system', ['galaxy' => $coordinates->galaxy, 'system' => $coordinates->system])
            ->assertJsonPath('error_message', __('t_ingame.galaxy.system_phalanx_moon'));

        $moon = resolve(PlanetServiceFactory::class)->createMoonForPlanet($this->planetService, 2_000_000, 20);
        $moon->setObjectLevel(ObjectService::getObjectByMachineName('sensor_phalanx')->id, 5, true);
        $moon->addResources(new Resources(0, 0, 100_000, 0));
        $this->get('/overview?cp=' . $moon->getPlanetId())->assertStatus(200);

        $this->post('/ajax/phalanx/scan-system', ['galaxy' => $coordinates->galaxy, 'system' => $coordinates->system])
            ->assertStatus(200)->assertJsonPath('is_error', false);
        $moon->reloadPlanet();
        $this->assertEqualsWithDelta(100_000 - PhalanxService::SYSTEM_SCAN_COST, $moon->deuterium()->get(), 1);
    }

    /**
     * The galaxy page enables the buttons per class.
     */
    public function testButtonsFollowTheClass(): void
    {
        $this->get('/galaxy')->assertStatus(200)->assertSee(__('t_ingame.galaxy.system_espionage_warriors'), false);
        $this->selectAllianceClass(AllianceClass::WARRIOR);
        $this->get('/galaxy')->assertStatus(200)->assertSee('id="systemSpyDialog"', false)->assertDontSee(__('t_ingame.galaxy.system_espionage_warriors'), false);
    }
}
