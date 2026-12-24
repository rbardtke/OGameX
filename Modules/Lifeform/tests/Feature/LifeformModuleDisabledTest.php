<?php

namespace Modules\Lifeform\Tests\Feature;

use Exception;
use Illuminate\Support\Facades\Date;
use Modules\Orion\Models\AnomalyOffer;
use Modules\Orion\Services\AnomalyOfferGenerator;
use Modules\Orion\Services\AnomalyService;
use OGame\Contracts\Lifeforms;
use OGame\Factories\GameMessageFactory;
use OGame\Factories\GameMissionFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Services\EventRegistry;
use OGame\Services\NullLifeforms;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * The Lifeform module disabled (its code still present): the game plays as a universe without lifeforms. No lifeform
 * pages, menu entries, overview boxes, resource settings rows or galaxy discovery; core falls back to NullLifeforms.
 */
class LifeformModuleDisabledTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    protected function moduleStatuses(): array
    {
        return ['Lifeform' => false, 'Orion' => true];
    }

    public function testCoreFallsBackToNullLifeforms(): void
    {
        $this->assertInstanceOf(NullLifeforms::class, app(Lifeforms::class));
        $this->assertFalse(resolve(SettingsService::class)->lifeformsEnabled());
        $this->assertSame([], ObjectService::getLifeformBuildingObjects());
        $this->assertSame([], ObjectService::getLifeformResearchObjects());
        $this->assertFalse(GameMissionFactory::isRegistered(18));
        $this->assertFalse(resolve(EventRegistry::class)->has('artefact_shop'));
        $this->assertFalse(GameMessageFactory::isRegistered('lifeform_discovery'));
        $this->assertFalse(GameMessageFactory::isRegistered('lifeform_queue_canceled'));
    }

    public function testLifeformPagesAreGone(): void
    {
        $this->get('/lifeform')->assertStatus(404);
        $this->get('/lifeform/research')->assertStatus(404);
        $this->post('/lifeform/species', ['_token' => csrf_token(), 'species' => 2])->assertStatus(404);
        $this->get('/resources/lifeform-bonuses')->assertStatus(404);
        $this->get('/artefact-shop')->assertStatus(404);
        $this->post('/ajax/galaxy/discover-system', ['_token' => csrf_token(), 'galaxy' => 1, 'system' => 1])->assertStatus(404);
    }

    public function testCorePagesShowNoLifeforms(): void
    {
        $this->get('/overview')->assertStatus(200)
            ->assertDontSee('/lifeform', false)
            ->assertDontSee('id="lifeform"', false)
            ->assertDontSee('productionboxlfbuildingcomponent')
            ->assertDontSee('productionboxlfresearchcomponent')
            ->assertDontSee('resources_population', false)
            ->assertSee('"lifeformEnabled": false', false);

        $response = $this->get('/resources/settings')->assertStatus(200);
        $this->assertSame([], $response->viewData('lifeform_rows'));
        $response->assertDontSee('Lifeform Tech Bonus', false)->assertDontSee('lifeform-bonuses', false);

        $this->get('/galaxy')->assertStatus(200)
            ->assertDontSee('discoverSystemBtn', false)
            ->assertDontSee('galaxyHeaderDiscoveryCount', false)
            ->assertDontSee('discover-system', false);

        foreach (['/resources', '/facilities', '/research', '/shipyard', '/defense', '/fleet', '/highscore'] as $page) {
            $this->get($page)->assertStatus(200);
        }
    }

    public function testNoLifeformRescueOffersWithoutLifeforms(): void
    {
        $generator = resolve(AnomalyOfferGenerator::class);
        for ($i = 0; $i < 2000; $i++) {
            $this->assertNotSame('lifeform_rescue', $generator->pickTypeAndPvp()[0]);
        }

        // A Rescue offer scanned while lifeforms were on cannot be started and is removed.
        $coordinate = $this->planetService->getPlanetCoordinates();
        $fleet = ['units' => ['light_fighter' => 10], 'weapon' => 0, 'shield' => 0, 'armor' => 0];
        $offer = AnomalyOffer::create([
            'user_id' => $this->currentUserId,
            'planet_id' => $this->planetService->getPlanetId(),
            'galaxy' => $coordinate->galaxy,
            'system' => $coordinate->system >= 490 ? $coordinate->system - 3 : $coordinate->system + 3,
            'position' => 8,
            'level' => 100,
            'highest_level' => 100,
            'type' => 'lifeform_rescue',
            'pvp' => false,
            'stars' => 3,
            'waves' => 1,
            'wave_offsets' => [1 => 1800],
            'wave_fleets' => [1 => $fleet + ['ships' => false, 'artefacts' => true]],
            'claim_cost' => 1_000_000,
            'reward_metal' => 1_000_000,
            'reward_crystal' => 0,
            'reward_deuterium' => 0,
            'ship_share' => 0.0,
        ]);
        try {
            resolve(AnomalyService::class)->investigate(resolve(PlayerServiceFactory::class)->make($this->currentUserId, true), $offer->id);
            $this->fail('A Lifeform Rescue offer was started without lifeforms.');
        } catch (Exception $e) {
            $this->assertSame(__('t_orion.offer_needs_lifeforms'), $e->getMessage());
        }
        $this->assertNull(AnomalyOffer::find($offer->id));
    }

    /**
     * Discoveries underway are held until the module is back. The player cannot recall them, so they neither use fleet
     * slots nor keep the player out of vacation mode.
     */
    public function testHeldDiscoveriesDoNotBlockThePlayer(): void
    {
        $coordinate = $this->planetService->getPlanetCoordinates();
        $mission = new FleetMission();
        $mission->user_id = $this->currentUserId;
        $mission->mission_type = 18;
        $mission->planet_id_from = $this->planetService->getPlanetId();
        $mission->type_from = PlanetType::Planet->value;
        $mission->type_to = PlanetType::Planet->value;
        foreach (['from', 'to'] as $end) {
            $mission->{'galaxy_' . $end} = $coordinate->galaxy;
            $mission->{'system_' . $end} = $coordinate->system;
            $mission->{'position_' . $end} = $coordinate->position;
        }
        $mission->time_departure = (int)Date::now()->timestamp;
        $mission->time_arrival = $mission->time_departure + 60;
        $mission->save();

        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $this->assertSame(0, $player->getFleetSlotsInUse());
        $this->assertTrue($player->canActivateVacationMode());

        // Held, not lost.
        $this->travel(2)->minutes();
        $this->get('/overview')->assertStatus(200);
        $this->assertSame(0, (int)$mission->refresh()->processed);

        // A fleet of a mission the game knows counts as before.
        $mission->mission_type = 3;
        $mission->time_arrival = (int)Date::now()->timestamp + 3600;
        $mission->save();
        $this->assertSame(1, $player->getFleetSlotsInUse());
        $this->assertFalse($player->canActivateVacationMode());
    }
}
