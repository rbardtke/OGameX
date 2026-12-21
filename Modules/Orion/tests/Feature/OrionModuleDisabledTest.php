<?php

namespace Modules\Orion\Tests\Feature;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Contracts\Orion;
use OGame\Factories\GameMessageFactory;
use OGame\Factories\GameMissionFactory;
use OGame\Models\BuildingQueue;
use OGame\Models\FleetMission;
use OGame\Models\Message;
use OGame\Models\User;
use OGame\Services\ItemActivationService;
use OGame\Services\ItemService;
use OGame\Services\NullOrion;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;
use RuntimeException;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * The Orion module disabled (its code still present, its data left behind): the game plays as a universe without
 * Orion. No Orion pages, menu entry, galaxy anomalies, fleet mission, objects, items or admin settings; core falls
 * back to NullOrion. Stored Orion data (anomalies, in-flight missions 14 and 20, boosters, items, Lithium, scanner
 * levels and queued scanner builds) does not break core pages and is kept for when the module is enabled again.
 */
class OrionModuleDisabledTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    private const string ORION_RESOURCE_40_1W = '41400eec82b57cc49093beb73c06d52f3d50fd5e';

    protected function moduleStatuses(): array
    {
        return ['Orion' => false];
    }

    public function testCoreFallsBackToNullOrion(): void
    {
        $this->assertInstanceOf(NullOrion::class, app(Orion::class));
        $this->assertFalse(resolve(SettingsService::class)->orionEnabled());

        // No Orion objects: not in the station list, not found by id or machine name.
        $this->assertFalse(ObjectService::hasObjectId(45));
        $this->assertFalse(ObjectService::hasObjectId(4001));
        foreach (ObjectService::getStationObjects() as $object) {
            $this->assertNotContains($object->id, [45, 4001, 4002, 4003, 4004, 4005, 4006, 4007]);
        }
        $this->assertFalse(ObjectService::isOrionObject('interstellar_anomaly_scanner'));
        $this->assertFalse(ObjectService::isControlCentreObject('intergalactic_recovery_centre'));
        try {
            ObjectService::getObjectByMachineName('interstellar_anomaly_scanner');
            $this->fail('The scanner exists without the Orion module.');
        } catch (RuntimeException) {
        }

        // No Orion items, missions or messages.
        $this->assertFalse(resolve(ItemService::class)->exists(self::ORION_RESOURCE_40_1W));
        $this->assertArrayNotHasKey('orion_resource_booster_40', ItemService::types());
        $this->assertFalse(GameMissionFactory::isRegistered(14));
        $this->assertFalse(GameMissionFactory::isRegistered(20));
        $this->assertFalse(GameMessageFactory::isRegistered('anomaly_dissipating'));
        $this->assertFalse(GameMessageFactory::isRegistered('anomaly_reward_arrived'));
    }

    public function testOrionPagesAreGone(): void
    {
        $this->get('/orion')->assertStatus(404);
        $this->get('/ajax/orion/control-centre')->assertStatus(404);
        $this->post('/orion/buy-lithium', ['_token' => csrf_token(), 'amount' => 1])->assertStatus(404);
        $this->post('/orion/scan', ['_token' => csrf_token()])->assertStatus(404);
        $this->post('/orion/investigate', ['_token' => csrf_token(), 'offer' => 1])->assertStatus(404);
    }

    public function testCorePagesShowNoOrion(): void
    {
        $this->playerSetResearchLevel('astrophysics', 5);
        $this->playerSetResearchLevel('combustion_drive', 1);
        $this->planetSetObjectLevel('shipyard', 5);

        $this->get('/overview')->assertStatus(200)->assertDontSee('href="' . url('/orion') . '"', false);
        $this->get('/facilities')->assertStatus(200)->assertDontSee('data-technology="45"', false);
        $this->get('/galaxy')->assertStatus(200)->assertDontSee('cellAnomaly', false);
        $this->get('/fleet')->assertStatus(200)
            ->assertDontSee('missionButton14', false)
            ->assertSee('"MISSION_ANOMALY": -1', false);
        $response = $this->get('/resources/settings')->assertStatus(200);
        $this->assertFalse($response->viewData('show_conversion'));
    }

    /**
     * Without Orion, planets get no extra fields for the scanner.
     */
    public function testNoExtraFields(): void
    {
        $base = (int)\OGame\Models\Planet::where('id', $this->planetService->getPlanetId())->value('field_max');
        $this->assertSame($base, $this->planetService->getPlanetFieldMax());
    }

    /**
     * Without Orion, an Attack cannot target deep space (there are no anomalies to attack).
     */
    public function testAttackCannotTargetDeepSpace(): void
    {
        $this->assertInstanceOf(NullOrion::class, resolve(Orion::class));
        $coordinate = $this->planetService->getPlanetCoordinates();
        $attack = GameMissionFactory::getMissionById(1, []);
        $units = new \OGame\GameObjects\Models\Units\UnitCollection();
        $units->addUnit(ObjectService::getShipObjectByMachineName('light_fighter'), 1);
        $possible = $attack->isMissionPossible($this->planetService, new \OGame\Models\Planet\Coordinate($coordinate->galaxy, $coordinate->system, 8), \OGame\Models\Enums\PlanetType::DeepSpace, $units);
        $this->assertFalse($possible->possible);
    }

    public function testAdminShowsNoOrionSettings(): void
    {
        $user = auth()->user();
        if ($user === null) {
            $this->fail('Not authenticated.');
        }
        $user->assignRole('admin');

        $settings = resolve(SettingsService::class);
        $settings->set('orion_lithium_per_dark_matter', 600);

        $this->get('/admin/server-settings')->assertStatus(200)
            ->assertDontSee('name="orion_lithium_per_dark_matter"', false)
            ->assertDontSee('name="orion_enabled"', false);
        $this->get('/admin/developer-shortcuts')->assertStatus(200)
            ->assertDontSee('name="add_orion_lithium"', false);

        // Saving the server settings with the module off keeps the Orion settings.
        $this->post('/admin/server-settings', ['_token' => csrf_token()]);
        $this->assertSame(600, $settings->orionLithiumPerDarkMatter());
    }

    /**
     * Orion data stored while the module was enabled does not break core pages or the game update, and is kept.
     */
    public function testResidualOrionDataIsHarmless(): void
    {
        $now = (int)Date::now()->timestamp;
        $coordinate = $this->planetService->getPlanetCoordinates();
        $planetId = $this->planetService->getPlanetId();

        // Scanner and Control Centre levels, an active Lithium conversion and a queued scanner build.
        DB::table('planets')->where('id', $planetId)->update([
            'interstellar_anomaly_scanner' => 10,
            'intergalactic_recovery_centre' => 3,
            'lithium_conversion_resource' => 'deuterium',
            'lithium_conversion_percent' => 10,
            'lithium_conversion_active' => true,
        ]);
        $queued = new BuildingQueue();
        $queued->planet_id = $planetId;
        $queued->object_id = 45;
        $queued->object_level_target = 11;
        $queued->time_duration = 60;
        $queued->time_start = $now - 120;
        $queued->time_end = $now - 60;
        $queued->building = 1;
        $queued->save();
        User::where('id', $this->currentUserId)->update(['lithium' => 1234]);

        // An anomaly with a due wave, a running booster, an Orion item and an Orion message.
        $anomalyId = DB::table('anomalies')->insertGetId([
            'user_id' => $this->currentUserId, 'planet_id' => $planetId,
            'galaxy' => $coordinate->galaxy, 'system' => $coordinate->system >= 490 ? $coordinate->system - 3 : $coordinate->system + 3, 'position' => 8,
            'level' => 100, 'type' => 'delivery_crystal', 'pvp' => false, 'stars' => 3, 'waves' => 1,
            'claim_cost' => 1, 'reward_metal' => 0, 'reward_crystal' => 1000, 'reward_deuterium' => 0,
            'started_at' => $now - 3600, 'last_wave_at' => $now + 3600, 'expires_at' => $now + 7200,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('anomaly_waves')->insert(['anomaly_id' => $anomalyId, 'wave' => 1, 'arrives_at' => $now - 60, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('orion_boosters')->insert(['user_id' => $this->currentUserId, 'item' => 'orion_resource_booster_40', 'kind' => 'resource',
            'activated_at' => $now - 60, 'expires_at' => $now + 86400, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_items')->insert(['user_id' => $this->currentUserId, 'item_ref' => self::ORION_RESOURCE_40_1W, 'amount' => 2, 'expires_at' => null,
            'created_at' => now(), 'updated_at' => now()]);
        $message = new Message();
        $message->user_id = $this->currentUserId;
        $message->key = 'anomaly_dissipating';
        $message->params = [];
        $message->save();

        // In-flight Anomaly Encounter (14) and reward delivery (20).
        $encounter = $this->mission(14, $now + 1800, $anomalyId);
        $delivery = $this->mission(20, $now - 60, null);

        foreach (['/overview', '/resources', '/resources/settings', '/facilities', '/research', '/shipyard', '/defense', '/fleet',
            '/fleet/movement', '/galaxy', '/messages', '/shop', '/highscore', '/ajax/fleet/eventlist/fetch', '/ajax/fleet/eventbox/fetch'] as $page) {
            $this->get($page)->assertStatus(200);
        }
        $this->get('/ajax/messages/' . $message->id)->assertStatus(200);

        // Nothing is converted or settled, and nothing Orion is lost.
        $this->planetService->reloadPlanet();
        $this->planetService->update();
        $this->assertSame(1234, (int)User::where('id', $this->currentUserId)->value('lithium'));
        $this->assertSame(10, (int)DB::table('planets')->where('id', $planetId)->value('interstellar_anomaly_scanner'));
        $this->assertSame(0, (int)BuildingQueue::whereKey($queued->id)->value('processed'));
        $this->assertSame(0, (int)DB::table('anomaly_waves')->where('anomaly_id', $anomalyId)->value('processed'));
        $this->assertSame(0, (int)FleetMission::whereKey($encounter->id)->value('processed'));
        $this->assertSame(0, (int)FleetMission::whereKey($delivery->id)->value('processed'));
        $this->assertSame(2, (int)DB::table('user_items')->where('user_id', $this->currentUserId)->where('item_ref', self::ORION_RESOURCE_40_1W)->sum('amount'));

        // The held missions cannot be recalled, and the Orion item cannot be activated.
        $this->post('/ajax/fleet/dispatch/recall-fleet', ['_token' => csrf_token(), 'fleet_mission_id' => $encounter->id]);
        $this->assertSame(0, (int)FleetMission::whereKey($encounter->id)->value('processed'));
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        try {
            resolve(ItemActivationService::class)->activate($player, $this->planetService, self::ORION_RESOURCE_40_1W);
            $this->fail('An Orion item was activated without the Orion module.');
        } catch (RuntimeException) {
        }
    }

    private function mission(int $type, int $arrival, int|null $anomalyId): FleetMission
    {
        $coordinate = $this->planetService->getPlanetCoordinates();
        $mission = new FleetMission();
        $mission->user_id = $this->currentUserId;
        $mission->planet_id_from = $type === 20 ? null : $this->planetService->getPlanetId();
        $mission->planet_id_to = $type === 20 ? $this->planetService->getPlanetId() : null;
        $mission->galaxy_from = $coordinate->galaxy;
        $mission->system_from = $coordinate->system;
        $mission->position_from = $type === 20 ? 16 : $coordinate->position;
        $mission->type_from = 1;
        $mission->type_to = $type === 20 ? 1 : 4;
        $mission->galaxy_to = $coordinate->galaxy;
        $mission->system_to = $coordinate->system;
        $mission->position_to = $type === 20 ? $coordinate->position : 8;
        $mission->mission_type = $type;
        $mission->anomaly_id = $anomalyId;
        $mission->time_departure = $arrival - 3600;
        $mission->time_holding = $type === 14 ? 600 : null;
        $mission->time_arrival = $arrival;
        $mission->small_cargo = 5;
        $mission->save();

        return $mission;
    }
}
