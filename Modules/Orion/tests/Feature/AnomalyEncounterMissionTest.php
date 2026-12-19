<?php

namespace Modules\Orion\Tests\Feature;

use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyOffer;
use Modules\Orion\Models\AnomalyWave;
use Modules\Orion\Services\AnomalyService;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * Mission 14 "Anomaly Encounter": flying to an anomaly, holding it, recall and return.
 */
class AnomalyEncounterMissionTest extends IsolatedAccountTestCase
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

        $this->planetAddUnit('large_cargo', 100);
        $this->planetAddUnit('light_fighter', 5);
        $this->planetAddResources(new Resources(0, 0, 500000, 0));
    }

    protected function tearDown(): void
    {
        $this->travelTo(null);
        parent::tearDown();
    }

    /**
     * The fleet dispatch target check offers mission 14 at the player's own anomaly only.
     */
    public function testTargetCheckOffersAnomalyEncounter(): void
    {
        $anomaly = $this->createAnomaly();

        $this->checkTarget($anomaly->getCoordinate(), 4)->assertJson(['orders' => [14 => true, 15 => false]]);

        $empty = new Coordinate($anomaly->galaxy, $anomaly->system, $anomaly->position === 15 ? 14 : $anomaly->position + 1);
        Planet::where('galaxy', $empty->galaxy)->where('system', $empty->system)->where('planet', $empty->position)->delete();
        $this->checkTarget($empty, 4)->assertJson(['orders' => [14 => false]]);
    }

    /**
     * A cargo fleet flies to the anomaly, holds until the last wave at most, earns both waves and comes
     * back by itself.
     */
    public function testCargoFleetHoldsAndReturnsAfterLastWave(): void
    {
        $anomaly = $this->createAnomaly();
        $this->sendFleet($anomaly, ['am203' => 100], 32);

        $mission = FleetMission::where('user_id', $this->currentUserId)->where('mission_type', 14)->firstOrFail();
        $this->assertSame($anomaly->id, $mission->anomaly_id);
        $this->assertSame(4, $mission->type_to);
        $this->assertNull($mission->planet_id_to);
        $physicalArrival = $mission->time_arrival - $mission->time_holding;
        $this->assertLessThan($anomaly->started_at + 30000, $physicalArrival);
        // The hold ends at the last wave, not after the 32 hours chosen.
        $this->assertSame($anomaly->last_wave_at, $mission->time_arrival);
        $this->planetService->reloadPlanet();
        $this->assertSame(0, $this->planetService->getObjectAmount('large_cargo'));

        $oneWay = $physicalArrival - $mission->time_departure;

        // After the last wave the waves are settled and the fleet turns home.
        $this->travelTo(Date::createFromTimestamp($anomaly->last_wave_at + 1));
        $this->get('/overview')->assertStatus(200);

        $waves = AnomalyWave::where('anomaly_id', $anomaly->id)->orderBy('wave')->get()->all();
        $this->assertTrue($waves[0]->paid);
        $this->assertTrue($waves[1]->paid);
        $this->assertSame(2270546, $waves[0]->crystal);

        $mission->refresh();
        $this->assertSame(1, $mission->processed);
        $return = FleetMission::where('parent_id', $mission->id)->firstOrFail();
        $this->assertSame($anomaly->last_wave_at, $return->time_departure);
        $this->assertSame($anomaly->last_wave_at + $oneWay, $return->time_arrival);

        $this->travelTo(Date::createFromTimestamp($return->time_arrival + 1));
        $this->get('/overview')->assertStatus(200);
        $this->planetService->reloadPlanet();
        $this->assertSame(100, $this->planetService->getObjectAmount('large_cargo'));
    }

    /**
     * There is no holding time to choose: a fleet sent with 0 (or 1) hours still holds until the last
     * wave, and the hold costs no fuel.
     */
    public function testHoldIsUntilLastWaveWhateverHoursSent(): void
    {
        $anomaly = $this->createAnomaly();
        $this->planetService->reloadPlanet();
        $deuteriumBefore = $this->planetService->deuterium()->get();
        $this->sendFleet($anomaly, ['am203' => 100], 1);

        $mission = FleetMission::where('user_id', $this->currentUserId)->where('mission_type', 14)->firstOrFail();
        $this->assertSame($anomaly->last_wave_at, $mission->time_arrival);
        $this->assertGreaterThan(3600, $mission->time_holding);

        $this->planetService->reloadPlanet();
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getShipObjectByMachineName('large_cargo'), 100);
        $flightOnly = (int)resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()])->calculateConsumption(
            $this->planetService,
            $units,
            $anomaly->getCoordinate(),
            0,
            10
        );
        $this->assertEqualsWithDelta($deuteriumBefore - $flightOnly, $this->planetService->deuterium()->get(), 1);
    }

    /**
     * A recall during the hold keeps the waves held so far and pays nothing after; the way back takes
     * as long as the way there.
     */
    public function testRecallDuringHoldSettlesWavesFirst(): void
    {
        $anomaly = $this->createAnomaly();
        $this->sendFleet($anomaly, ['am203' => 100], 32);
        $mission = FleetMission::where('user_id', $this->currentUserId)->where('mission_type', 14)->firstOrFail();
        $oneWay = $mission->time_arrival - $mission->time_holding - $mission->time_departure;

        // Between wave 1 and wave 2, without any request in between.
        $recallAt = $anomaly->started_at + 31000;
        $this->travelTo(Date::createFromTimestamp($recallAt));
        $this->post('/ajax/fleet/dispatch/recall-fleet', ['fleet_mission_id' => $mission->id, '_token' => csrf_token()])
            ->assertJson(['success' => true]);

        $waves = AnomalyWave::where('anomaly_id', $anomaly->id)->orderBy('wave')->get()->all();
        $this->assertTrue($waves[0]->paid);
        $this->assertFalse($waves[1]->processed);

        $return = FleetMission::where('parent_id', $mission->id)->firstOrFail();
        $this->assertSame($recallAt + $oneWay, $return->time_arrival);

        $this->travelTo(Date::createFromTimestamp($anomaly->last_wave_at + 1));
        $this->get('/overview')->assertStatus(200);
        $wave2 = AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 2)->firstOrFail();
        $this->assertTrue($wave2->processed);
        $this->assertFalse($wave2->paid);
    }

    /**
     * A Light Fighter in the fleet forfeits the waves (live).
     */
    public function testWarshipForfeitsWaves(): void
    {
        $anomaly = $this->createAnomaly();
        $this->sendFleet($anomaly, ['am203' => 100, 'am204' => 1], 32);

        $this->travelTo(Date::createFromTimestamp($anomaly->last_wave_at + 1));
        $this->get('/overview')->assertStatus(200);

        foreach (AnomalyWave::where('anomaly_id', $anomaly->id)->get() as $wave) {
            $this->assertTrue($wave->forfeited);
            $this->assertFalse($wave->paid);
        }
    }

    /**
     * The mission shows in the event list as "Anomaly Encounter" and the movement page loads.
     */
    public function testEventListShowsTheMission(): void
    {
        $anomaly = $this->createAnomaly();
        $this->sendFleet($anomaly, ['am203' => 100], 1);

        $this->get('/ajax/fleet/eventlist/fetch')->assertStatus(200)->assertSee('Anomaly Encounter');
        $this->get('/fleet/movement')->assertStatus(200)->assertSee('Anomaly Encounter');

        $mission = FleetMission::where('user_id', $this->currentUserId)->where('mission_type', 14)->firstOrFail();
        $this->travelTo(Date::createFromTimestamp($mission->time_arrival - $mission->time_holding + 10));
        $this->get('/ajax/fleet/eventlist/fetch')->assertStatus(200)->assertSee('Anomaly Encounter');
    }

    /**
     * An anomaly of the Delivery: Crystal live offer (level 417, 4 stars, 2 waves, 4,541,092 crystal)
     * with its waves late enough for a fleet to get there.
     */
    private function createAnomaly(): Anomaly
    {
        $coordinate = $this->planetService->getPlanetCoordinates();
        $system = $coordinate->system >= 490 ? $coordinate->system - 3 : $coordinate->system + 3;
        Planet::where('galaxy', $coordinate->galaxy)->where('system', $system)->where('planet', 8)->delete();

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

        $player = $this->planetService->getPlayer();
        $this->assertInstanceOf(PlayerService::class, $player);

        return resolve(AnomalyService::class)->investigate($player, $offer->id);
    }

    private function checkTarget(Coordinate $coordinate, int $type): TestResponse
    {
        return $this->post('/ajax/fleet/dispatch/check-target', [
            'galaxy' => $coordinate->galaxy,
            'system' => $coordinate->system,
            'position' => $coordinate->position,
            'type' => $type,
            'mission' => OrionConstants::MISSION_ANOMALY_ENCOUNTER,
            '_token' => csrf_token(),
            'am203' => 100,
        ])->assertStatus(200);
    }

    /**
     * @param array<string, int> $ships
     */
    private function sendFleet(Anomaly $anomaly, array $ships, int $holdingHours): void
    {
        $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $anomaly->galaxy,
            'system' => $anomaly->system,
            'position' => $anomaly->position,
            'type' => 4,
            'mission' => OrionConstants::MISSION_ANOMALY_ENCOUNTER,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            '_token' => csrf_token(),
            'holdingtime' => $holdingHours,
            'speed' => 10,
            ...$ships,
        ])->assertStatus(200)->assertJson(['success' => true]);
    }
}
