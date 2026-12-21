<?php

namespace Modules\Orion\Tests\Feature;

use Illuminate\Support\Facades\Date;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyOffer;
use Modules\Orion\Models\AnomalyWave;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * The Scanner and Missions tabs of the Interstellar Anomaly Scanner page, and anomalies in the galaxy.
 */
class OrionAnomalyPageTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    /**
     * The Orion module's tests run with the module enabled (it is off by default).
     *
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['Orion' => true];
    }

    private const int START = 1_800_000_000;

    protected function setUp(): void
    {
        parent::setUp();
        $settings = resolve(SettingsService::class);
        $settings->set('economy_speed', 1);
        $this->travelTo(Date::createFromTimestamp(self::START));
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
    }

    protected function tearDown(): void
    {
        $this->travelTo(null);
        parent::tearDown();
    }

    /**
     * MSU per Lithium on offers and missions: hidden by default, shown with the admin setting (OGameX only).
     */
    public function testMsuPerLithiumToggle(): void
    {
        User::where('id', $this->currentUserId)->update(['lithium' => 1000]);
        $this->post('/orion/scan', ['_token' => csrf_token(), 'level' => 10, 'range' => 10]);
        $offer = AnomalyOffer::where('user_id', $this->currentUserId)->firstOrFail();

        $this->get('/orion?tab=scanner')->assertStatus(200)->assertDontSee('js_msu_per_lithium', false);

        resolve(SettingsService::class)->set('orion_show_msu_per_lithium', 1);
        $scanner = resolve(\Modules\Orion\Services\AnomalyScannerService::class);
        $player = resolve(\OGame\Factories\PlayerServiceFactory::class)->make($this->currentUserId);
        $rewards = $scanner->getShownRewards($player, new Resources($offer->reward_metal, $offer->reward_crystal, $offer->reward_deuterium, 0), (bool)$offer->pvp);
        $expected = $scanner->getMsuPerLithium($this->currentUserId, $rewards, $offer->wave_fleets ?? [], (float)$offer->ship_share, (int)$offer->claim_cost);
        $this->assertGreaterThan(0, $expected);
        $this->assertEqualsWithDelta(
            ($rewards->metal->get() + 1.5 * $rewards->crystal->get() + 3 * $rewards->deuterium->get()
                + $scanner->getShipRewardMsu($this->currentUserId, $offer->wave_fleets ?? [], (float)$offer->ship_share)) / $offer->claim_cost,
            $expected,
            0.0001
        );

        $this->get('/orion?tab=scanner')->assertStatus(200)
            ->assertSee('js_msu_per_lithium', false)
            ->assertSee('MSU/Lithium ' . number_format($expected, 2));

        $this->post('/orion/investigate', ['_token' => csrf_token(), 'offer_id' => $offer->id]);
        $this->get('/orion?tab=missions')->assertStatus(200)->assertSee('js_msu_per_lithium', false);
    }

    /**
     * Scanner tab: scan, the offers with "Investigate", then the mission in the Missions tab.
     */
    public function testScanAndInvestigateFromThePage(): void
    {
        User::where('id', $this->currentUserId)->update(['lithium' => 1000]);

        $response = $this->get('/orion?tab=scanner');
        $response->assertStatus(200);
        $response->assertSeeText('Lithium: 1,000 / 66,864');
        // Highest level 10, scan cost 398 ÷ 2 = 199.
        $response->assertSee('Anomaly Level (max. 10)');
        $response->assertSee('<td class="textRight" id="orion_scan_cost">199</td>', false);
        $response->assertSee('0 / 2');

        $this->post('/orion/scan', ['_token' => csrf_token(), 'level' => 10, 'range' => 10])
            ->assertRedirect(route('orion.index', ['tab' => 'scanner']));
        $this->assertSame(801, (int)User::where('id', $this->currentUserId)->value('lithium'));

        $offer = AnomalyOffer::where('user_id', $this->currentUserId)->firstOrFail();
        $this->get('/orion?tab=scanner')->assertStatus(200)
            ->assertSee('data-offer-id="' . $offer->id . '"', false)
            ->assertSee($offer->getTypeName())
            ->assertSee('Investigate');

        $this->post('/orion/investigate', ['_token' => csrf_token(), 'offer_id' => $offer->id])
            ->assertRedirect(route('orion.index', ['tab' => 'missions']));
        $anomaly = Anomaly::where('user_id', $this->currentUserId)->firstOrFail();

        $this->planetAddUnit('small_cargo', 1);
        $this->get('/orion?tab=missions')->assertStatus(200)
            ->assertSee('data-anomaly-id="' . $anomaly->id . '"', false)
            ->assertSee('Next Wave')
            // Reinforce Mission (to the fleet page), no send form on the page.
            ->assertSee('Reinforce Mission')
            ->assertDontSee('name="holding_hours"', false)
            ->assertSee('Remove')
            ->assertSee('1 / 2');
    }

    /**
     * Missions tab: send a cargo fleet, collect the earned waves, remove the mission.
     */
    public function testSendFleetCollectAndRemoveFromThePage(): void
    {
        $anomaly = $this->createAnomaly();
        $this->planetAddUnit('large_cargo', 100);
        $this->planetAddResources(new Resources(0, 0, 500000, 0));

        // Fleets go out from the fleet page (no send form on the Orion page, as live).
        $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $anomaly->galaxy,
            'system' => $anomaly->system,
            'position' => $anomaly->position,
            'type' => 4,
            'mission' => 14,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            '_token' => csrf_token(),
            'holdingtime' => 32,
            'speed' => 10,
            'am203' => 100,
        ])->assertStatus(200)->assertJson(['success' => true]);
        $this->get('/orion?tab=missions')->assertStatus(200)->assertDontSee('name="holding_hours"', false);
        $mission = FleetMission::where('user_id', $this->currentUserId)->where('mission_type', 14)->firstOrFail();
        $this->assertSame($anomaly->id, $mission->anomaly_id);
        $this->assertSame(100, $mission->large_cargo);

        // Reinforce Mission opens the fleet page on the anomaly with Anomaly Encounter, which has its button there.
        $fleetUrl = route('fleet.index', ['galaxy' => $anomaly->galaxy, 'system' => $anomaly->system, 'position' => $anomaly->position, 'type' => 4, 'mission' => 14]);
        $this->get('/orion?tab=missions')->assertStatus(200)->assertSee('href="' . e($fleetUrl) . '"', false)
            // Hovering the fleet arrow shows its ships; the wave arrow the next wave's.
            ->assertSee('rel="orion_' . $anomaly->id . '_fleetTip"', false)
            ->assertSee('id="orion_' . $anomaly->id . '_fleetTip"', false)
            ->assertSee('id="orion_' . $anomaly->id . '_waveTip"', false);
        $this->get($fleetUrl)->assertStatus(200)
            ->assertSee('id="missionButton14"', false)
            ->assertSee('"MISSION_ANOMALY": 14', false)
            ->assertSee('var mission = 14;', false)
            // No holding time to choose: the page knows the last wave, until which the fleet holds.
            ->assertSee('var anomalyLastWaveAt = ' . ($anomaly->last_wave_at * 1000) . ';', false);

        // Both waves paid once the last one has passed.
        $this->travelTo(Date::createFromTimestamp($anomaly->last_wave_at + 60));
        User::where('id', $this->currentUserId)->update(['lithium' => 2_000_000]);
        $this->get('/orion?tab=missions')->assertStatus(200)
            ->assertSee('Collect Rewards')
            ->assertSee('They will disappear in:')
            // The rewards button opens the collect dialog, which shows what the waves bring and their Lithium.
            ->assertSee('class="btn_blue js_orion_collect" data-anomaly-id="' . $anomaly->id . '"', false)
            ->assertSee('"cost_per_wave":839699', false)
            ->assertSee('"crystal":2270546', false);
        $this->assertSame(2, AnomalyWave::where('anomaly_id', $anomaly->id)->where('paid', true)->count());

        $this->post('/orion/anomaly/collect', ['_token' => csrf_token(), 'anomaly_id' => $anomaly->id, 'waves' => 2])
            ->assertRedirect(route('orion.index', ['tab' => 'missions']));
        // 2 × 839,699.
        $this->assertSame(2_000_000 - 1_679_398, (int)User::where('id', $this->currentUserId)->value('lithium'));
        $transport = FleetMission::where('user_id', $this->currentUserId)->where('mission_type', 20)->firstOrFail();
        // The reward transport is not one of the mission's fleets.
        $this->get('/orion?tab=missions')->assertStatus(200)->assertDontSee('data-fleet-id="' . $transport->id . '"', false);
        $this->assertSame(4541092.0, (float)$transport->crystal);
        $this->assertSame(182, $transport->large_cargo);

        $this->post('/orion/anomaly/remove', ['_token' => csrf_token(), 'anomaly_id' => $anomaly->id])
            ->assertRedirect(route('orion.index', ['tab' => 'missions']));
        $this->assertNotNull(Anomaly::findOrFail($anomaly->id)->removed_at);
        $this->get('/orion?tab=missions')->assertStatus(200)->assertDontSee('data-anomaly-id="' . $anomaly->id . '"', false);
    }

    /**
     * A mission slot is bought with resources of the current planet.
     */
    public function testBuyMissionSlotFromThePage(): void
    {
        $this->planetAddResources(new Resources(3_000_000, 1_500_000, 750_000, 0));
        $this->post('/orion/buy-slot', ['_token' => csrf_token(), 'kind' => 'mission_slot'])
            ->assertRedirect(route('orion.index', ['tab' => 'scanner']));
        $this->assertSame(1, (int)User::where('id', $this->currentUserId)->value('orion_extra_mission_slots'));
        $this->get('/orion?tab=scanner')->assertSee('0 / 3');
    }

    /**
     * Everyone sees an anomaly at its position in the galaxy; only the owner gets the Send fleet link.
     */
    public function testGalaxyShowsAnomalies(): void
    {
        $own = $this->createAnomaly();
        $other = Anomaly::create([
            'user_id' => (int) $this->createForeignPlanet()->getPlayer()?->getId(),
            'planet_id' => null,
            'galaxy' => $own->galaxy,
            'system' => $own->system,
            'position' => $own->position === 15 ? 14 : $own->position + 1,
            'level' => 50,
            'type' => 'delivery_metal',
            'pvp' => false,
            'stars' => 1,
            'waves' => 1,
            'claim_cost' => 100,
            'reward_metal' => 1000,
            'reward_crystal' => 0,
            'reward_deuterium' => 0,
            'started_at' => self::START,
            'last_wave_at' => self::START + 3600,
            'expires_at' => self::START + 7200,
            'removed_at' => null,
            'dissipated' => false,
        ]);

        $response = $this->post('/ajax/galaxy', ['_token' => csrf_token(), 'galaxy' => $own->galaxy, 'system' => $own->system]);
        $response->assertStatus(200);
        /** @var array<int, array<string, mixed>> $rows */
        $rows = $response->json('orionAnomalies');
        $mine = $rows[array_search($own->position, array_column($rows, 'position'), true)] ?? [];
        $theirs = $rows[array_search($other->position, array_column($rows, 'position'), true)] ?? [];
        $this->assertTrue($mine['own'] ?? null);
        $this->assertSame(417, $mine['level'] ?? null);
        $this->assertSame('Delivery: Crystal', $mine['title'] ?? null);
        $this->assertNotNull($mine['sendFleetLink'] ?? null);
        $this->assertFalse($theirs['own'] ?? null);
        $this->assertNull($theirs['sendFleetLink'] ?? null);
        // Details for the AM column's tooltip.
        $this->assertArrayHasKey('pvp', $mine);
        $this->assertArrayHasKey('stars', $mine);
        $this->assertArrayHasKey('wavesLeft', $mine);
        $this->assertArrayHasKey('owner', $mine);
        $this->get('/galaxy')->assertStatus(200)->assertSee('cellAnomaly', false)->assertSee('>AM<', false);

        // After its last wave an anomaly is no longer in space.
        $this->travelTo(Date::createFromTimestamp(self::START + 3601));
        $response = $this->post('/ajax/galaxy', ['_token' => csrf_token(), 'galaxy' => $own->galaxy, 'system' => $own->system]);
        /** @var array<int, array<string, mixed>> $rows */
        $rows = $response->json('orionAnomalies');
        $this->assertSame([$own->position], array_column($rows, 'position'));
    }

    /**
     * The live Delivery: Crystal offer (level 417, 4 stars, 2 waves, 4,541,092 crystal) as an anomaly.
     */
    private function createAnomaly(): Anomaly
    {
        $coordinate = $this->planetService->getPlanetCoordinates();
        $system = $coordinate->system >= 490 ? $coordinate->system - 3 : $coordinate->system + 3;
        Planet::where('galaxy', $coordinate->galaxy)->where('system', $system)->whereIn('planet', [8, 9])->delete();

        $offer = AnomalyOffer::create([
            'user_id' => $this->currentUserId,
            'planet_id' => $this->planetService->getPlanetId(),
            'galaxy' => $coordinate->galaxy,
            'system' => $system,
            'position' => 8,
            'level' => 417,
            'highest_level' => 405,
            'type' => 'delivery_crystal',
            'pvp' => false,
            'stars' => 4,
            'waves' => 2,
            'wave_offsets' => [1 => 30000, 2 => 32500],
            'claim_cost' => 1679398,
            'reward_metal' => 0,
            'reward_crystal' => 4541092,
            'reward_deuterium' => 0,
        ]);

        $this->post('/orion/investigate', ['_token' => csrf_token(), 'offer_id' => $offer->id]);

        return Anomaly::where('user_id', $this->currentUserId)->firstOrFail();
    }
}
