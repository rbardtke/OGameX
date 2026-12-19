<?php

namespace Modules\Orion\Tests\Feature;

use Exception;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyOffer;
use Modules\Orion\Models\AnomalyWave;
use Modules\Orion\Services\AnomalyScannerService;
use Modules\Orion\Services\AnomalyService;
use Modules\Orion\Services\AnomalyWaveService;
use OGame\Enums\CharacterClass;
use OGame\Models\FleetMission;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use ReflectionMethod;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * Anomalies in space: investigate, waves, dissipation and removal.
 */
class AnomalyLifecycleTest extends IsolatedAccountTestCase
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

    private AnomalyService $anomalyService;
    private AnomalyWaveService $waveService;

    protected function setUp(): void
    {
        parent::setUp();
        $settings = resolve(SettingsService::class);
        $settings->set('economy_speed', 1);
        $this->anomalyService = resolve(AnomalyService::class);
        $this->waveService = resolve(AnomalyWaveService::class);
        $this->travelTo(Date::createFromTimestamp(1_800_000_000));
    }

    protected function tearDown(): void
    {
        $this->travelTo(null);
        parent::tearDown();
    }

    /**
     * Each wave pays an equal share of the value (live): Delivery: Crystal, 4,541,092 crystal in two
     * waves, paid 2 × 2,270,546.
     */
    public function testWaveShareOfDeliveryCrystalMatchesLive(): void
    {
        $possible = new Resources(0, 4541092, 0, 0);
        $this->assertSame(2270546.0, $this->waveService->getWaveShare($possible, 2, 1)->crystal->get());
        $this->assertSame(2270546.0, $this->waveService->getWaveShare($possible, 2, 2)->crystal->get());
    }

    /**
     * Valuable Delivery, possible 5,893,873 / 3,483,933 / 1,532,406 in four waves (live): every wave is
     * worth a quarter of 15,716,990.5 metal standard units, metal is paid first (live wave 1: 3,929,249
     * metal), and the waves add up to the possible rewards exactly.
     */
    public function testWaveSharesOfValuableDelivery(): void
    {
        $possible = new Resources(5893873, 3483933, 1532406, 0);
        $sum = new Resources(0, 0, 0, 0);
        for ($wave = 1; $wave <= 4; $wave++) {
            $share = $this->waveService->getWaveShare($possible, 4, $wave);
            $worth = $share->metal->get() + 1.5 * $share->crystal->get() + 3 * $share->deuterium->get();
            $this->assertEqualsWithDelta(3929247.6, $worth, 3.5);
            $sum->add($share);
        }

        $first = $this->waveService->getWaveShare($possible, 4, 1);
        $this->assertSame(3929247.0, $first->metal->get());
        $this->assertEqualsWithDelta(3929249, $first->metal->get(), 2);
        $this->assertSame(0.0, $first->crystal->get());

        $this->assertSame(5893873.0, $sum->metal->get());
        $this->assertSame(3483933.0, $sum->crystal->get());
        $this->assertSame(1532406.0, $sum->deuterium->get());
    }

    /**
     * High-Pressure Deuterium Tanks 10: +2% deuterium when the wave pays (live: 1,309,749 → 1,335,944).
     */
    public function testControlCentreBonusAppliesAtPayTime(): void
    {
        $this->planetSetObjectLevel('high_pressure_deuterium_tanks', 10);
        $payout = $this->waveService->getWavePayout(new Resources(0, 0, 1309749, 0), $this->currentUserId);
        $this->assertSame(1335944.0, $payout->deuterium->get());
    }

    /**
     * Investigating an offer makes the anomaly appear with its waves; the offer is used up. Two
     * missions at a time (live).
     */
    public function testInvestigateSpawnsAnomalyWithinSlots(): void
    {
        $first = $this->anomalyService->investigate($this->player(), $this->createOffer(4)->id);
        $this->assertSame(1_800_000_000, $first->started_at);
        $this->assertSame(1_800_000_000 + 6000, $first->last_wave_at);
        $this->assertSame(1_800_000_000 + 6000 + 3600, $first->expires_at);
        $this->assertSame(0, AnomalyOffer::where('user_id', $this->currentUserId)->count());

        $waves = AnomalyWave::where('anomaly_id', $first->id)->orderBy('wave')->get()->all();
        $this->assertCount(2, $waves);
        $this->assertSame(1_800_000_000 + 3600, $waves[0]->arrives_at);
        $this->assertSame(1_800_000_000 + 6000, $waves[1]->arrives_at);
        // 2,270,546 crystal per wave: 91 Large Cargos of 25,000.
        $this->assertSame(91, $waves[0]->convoy_large_cargo);
        $this->assertSame(2_275_000, $waves[0]->convoy_capacity);

        $this->assertSame($first->id, $this->anomalyService->findInSpaceAt($first->getCoordinate())?->id);

        $this->anomalyService->investigate($this->player(), $this->createOffer(5)->id);
        $third = $this->createOffer(6);
        try {
            $this->anomalyService->investigate($this->player(), $third->id);
            $this->fail('A third mission was accepted with two slots.');
        } catch (Exception) {
        }
        $this->assertTrue(AnomalyOffer::where('id', $third->id)->exists());
    }

    /**
     * A position with a planet cannot host an anomaly.
     */
    public function testInvestigateRejectsTakenPosition(): void
    {
        $offer = $this->createOffer(4);
        $planet = Planet::where('user_id', '!=', $this->currentUserId)->first();
        $this->assertNotNull($planet);
        $offer->update(['galaxy' => $planet->galaxy, 'system' => $planet->system, 'position' => $planet->planet]);

        $this->expectException(Exception::class);
        $this->anomalyService->investigate($this->player(), $offer->id);
    }

    /**
     * A cargo-only fleet with enough capacity earns each wave's share; settling is idempotent. After the
     * last wave the anomaly dissipates and the mission level counts as completed.
     */
    public function testCargoFleetEarnsWaves(): void
    {
        $anomaly = $this->anomalyService->investigate($this->player(), $this->createOffer(4)->id);
        // Holds from 30 minutes in until the last wave, with 100 Large Cargos (2,500,000 ≥ 2,275,000).
        $this->createHoldingFleet($anomaly, 1_800_000_000 + 1800, $anomaly->last_wave_at, ['large_cargo' => 100]);

        $this->travelTo(Date::createFromTimestamp(1_800_000_000 + 3600));
        $this->waveService->processDueWaves($anomaly->id);
        $this->waveService->processDueWaves($anomaly->id);

        $wave1 = AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 1)->firstOrFail();
        $this->assertTrue($wave1->processed);
        $this->assertTrue($wave1->paid);
        $this->assertSame(2270546, $wave1->crystal);
        $this->assertSame(0, $wave1->metal);
        $this->assertFalse(AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 2)->firstOrFail()->processed);
        $anomaly->refresh();
        $this->assertFalse($anomaly->dissipated);

        $this->travelTo(Date::createFromTimestamp(1_800_000_000 + 7000));
        $this->waveService->processDueWaves($anomaly->id);
        $wave2 = AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 2)->firstOrFail();
        $this->assertTrue($wave2->paid);
        $this->assertSame(2270546, $wave2->crystal);

        $anomaly->refresh();
        $this->assertTrue($anomaly->dissipated);
        $this->assertSame(417, (int)User::where('id', $this->currentUserId)->value('orion_max_completed_mission_level'));
        $this->assertSame(1, Message::where('user_id', $this->currentUserId)->where('key', 'anomaly_dissipating')->count());

        // Settling again changes nothing and sends no second message.
        $this->waveService->processDueWaves($anomaly->id);
        $this->assertSame(1, Message::where('user_id', $this->currentUserId)->where('key', 'anomaly_dissipating')->count());
    }

    /**
     * The General's bonus is applied when a wave pays, as the owner's class is then: +100% on PvE (live)
     * (2,270,546 crystal a wave becomes 4,541,092), so a class change after the scan counts.
     */
    public function testGeneralBonusAppliesAtPayTime(): void
    {
        $anomaly = $this->anomalyService->investigate($this->player(), $this->createOffer(4)->id);
        $this->createHoldingFleet($anomaly, 1_800_000_000 + 1800, $anomaly->last_wave_at, ['large_cargo' => 100]);
        User::where('id', $this->currentUserId)->update(['character_class' => CharacterClass::GENERAL->value]);

        $this->travelTo(Date::createFromTimestamp(1_800_000_000 + 3600));
        $this->waveService->processDueWaves($anomaly->id);

        $wave1 = AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 1)->firstOrFail();
        $this->assertTrue($wave1->paid);
        $this->assertSame(4541092, $wave1->crystal);
    }

    /**
     * A Mysterious Cloud Nebula that pays ships (live: level 545, PvP, 1 wave, 952,674 Lithium paid 1,478 Small
     * Cargos with the Recovery Centre at about +30%): its wave is a convoy of Small Cargos sized like a combat wave,
     * 12.5% of which it pays (1,136 without a Recovery Centre; × 1.3 gives the live 1,478). The holding fleet must
     * bring the convoy's cargo capacity.
     */
    public function testMysteriousCloudNebulaPaysSmallCargos(): void
    {
        $scanner = resolve(AnomalyScannerService::class);
        $value = $scanner->getRewardValue(952_674, 1, 'mysterious_cloud_nebula', true, false);
        $convoys = (new ReflectionMethod($scanner, 'getDeliveryShipConvoys'))->invoke($scanner, 1, $value, OrionConstants::SHIP_REWARD_VALUE_FACTOR, [1 => true]);
        $this->assertSame(['small_cargo' => 9095], $convoys[1]['units']);
        $this->assertSame(1136, $scanner->getWaveShipRewards($convoys[1]['units'], 0.125)['small_cargo']);
        $this->assertEqualsWithDelta(1478, 9095 * 0.125 * 1.3, 1.0);

        $offer = $this->createOffer(4);
        $offer->type = 'mysterious_cloud_nebula';
        $offer->waves = 2;
        $offer->ship_share = OrionConstants::MIXED_SHIP_SHARE;
        $offer->reward_crystal = 2_000_000;
        $convoys[2] = ['units' => [], 'weapon' => 0, 'shield' => 0, 'armor' => 0, 'ships' => false];
        $offer->wave_fleets = $convoys;
        $offer->save();
        $anomaly = $this->anomalyService->investigate($this->player(), $offer->id);

        $waves = AnomalyWave::where('anomaly_id', $anomaly->id)->orderBy('wave')->get()->all();
        // The ship wave's convoy: 9,095 Small Cargos at 5,000; the resource wave carries all the crystal.
        $this->assertSame(45_475_000, $waves[0]->convoy_capacity);
        $this->assertSame(80, $waves[1]->convoy_large_cargo);

        $this->createHoldingFleet($anomaly, 1_800_000_000 + 1800, $anomaly->last_wave_at, ['large_cargo' => 1819]);
        $this->travelTo(Date::createFromTimestamp($anomaly->last_wave_at + 1));
        $this->waveService->processDueWaves($anomaly->id);

        $waves = AnomalyWave::where('anomaly_id', $anomaly->id)->orderBy('wave')->get()->all();
        $this->assertTrue($waves[0]->paid);
        $this->assertSame(['small_cargo' => 1136], $waves[0]->reward_ships);
        $this->assertSame(0, $waves[0]->crystal);
        $this->assertTrue($waves[1]->paid);
        $this->assertSame(2_000_000, $waves[1]->crystal);
        $this->assertEmpty($waves[1]->reward_ships ?? []);
    }

    /**
     * Any warship forfeits the wave; too little cargo capacity or no fleet earns nothing.
     */
    public function testWarshipsAndSmallFleetsEarnNothing(): void
    {
        $anomaly = $this->anomalyService->investigate($this->player(), $this->createOffer(4)->id);
        // Wave 1: 100 Large Cargos and one Light Fighter.
        $this->createHoldingFleet($anomaly, 1_800_000_000 + 1800, 1_800_000_000 + 4000, ['large_cargo' => 100, 'light_fighter' => 1]);
        // Wave 2: 90 Large Cargos only (2,250,000 < 2,275,000).
        $this->createHoldingFleet($anomaly, 1_800_000_000 + 5000, $anomaly->last_wave_at, ['large_cargo' => 90]);

        $this->travelTo(Date::createFromTimestamp($anomaly->expires_at));
        $this->waveService->processDueWaves($anomaly->id);

        $waves = AnomalyWave::where('anomaly_id', $anomaly->id)->orderBy('wave')->get()->all();
        $this->assertTrue($waves[0]->forfeited);
        $this->assertFalse($waves[0]->paid);
        $this->assertSame(0, $waves[0]->crystal);
        $this->assertFalse($waves[1]->forfeited);
        $this->assertFalse($waves[1]->paid);
        $this->assertSame(0, (int)User::where('id', $this->currentUserId)->value('orion_max_completed_mission_level'));
    }

    /**
     * Two cargo fleets holding together add up their capacity.
     */
    public function testHoldingFleetsAddUpCapacity(): void
    {
        $anomaly = $this->anomalyService->investigate($this->player(), $this->createOffer(4)->id);
        $this->createHoldingFleet($anomaly, 1_800_000_000 + 1800, $anomaly->last_wave_at, ['large_cargo' => 60]);
        $this->createHoldingFleet($anomaly, 1_800_000_000 + 1900, $anomaly->last_wave_at, ['large_cargo' => 40]);

        $this->travelTo(Date::createFromTimestamp(1_800_000_000 + 3600));
        $this->waveService->processDueForUser($this->currentUserId);

        $this->assertTrue(AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 1)->firstOrFail()->paid);
    }

    /**
     * "Remove" settles the waves so far, the open waves pay nothing, holding fleets turn home now and
     * the "Anomaly dissipating" message is sent.
     */
    public function testRemoveEndsTheAnomaly(): void
    {
        $anomaly = $this->anomalyService->investigate($this->player(), $this->createOffer(4)->id);
        $fleet = $this->createHoldingFleet($anomaly, 1_800_000_000 + 1800, $anomaly->last_wave_at, ['large_cargo' => 100]);
        $departure = $fleet->time_departure;

        $this->travelTo(Date::createFromTimestamp(1_800_000_000 + 4000));
        $this->anomalyService->remove($this->player(), $anomaly->id);

        $anomaly->refresh();
        $this->assertSame(1_800_000_000 + 4000, $anomaly->removed_at);
        $this->assertTrue($anomaly->dissipated);
        $waves = AnomalyWave::where('anomaly_id', $anomaly->id)->orderBy('wave')->get()->all();
        $this->assertTrue($waves[0]->paid);
        $this->assertTrue($waves[1]->processed);
        $this->assertFalse($waves[1]->paid);

        $fleet->refresh();
        $this->assertSame(1_800_000_000 + 4000, $fleet->time_arrival);
        $this->assertSame(4000 - 1800, $fleet->time_holding);
        // The way back still takes as long as the way there.
        $this->assertSame(1_800_000_000 + 1800 - $departure, $fleet->time_arrival - $fleet->time_holding - $fleet->time_departure);

        // Wave 1 paid, but a removed mission does not count as completed.
        $this->assertSame(0, (int)User::where('id', $this->currentUserId)->value('orion_max_completed_mission_level'));
        $this->assertNull($this->anomalyService->findInSpaceAt($anomaly->getCoordinate()));
        $this->assertCount(0, $this->anomalyService->getActiveAnomalies($this->currentUserId));
        $this->assertSame(1, Message::where('user_id', $this->currentUserId)->where('key', 'anomaly_dissipating')->count());
    }

    /**
     * Waves are settled on the owner's next request, and by the scheduled command, which also deletes
     * anomalies that ended a day ago.
     */
    public function testRequestsAndSchedulerSettleWaves(): void
    {
        $anomaly = $this->anomalyService->investigate($this->player(), $this->createOffer(4)->id);
        $this->createHoldingFleet($anomaly, 1_800_000_000 + 1800, $anomaly->last_wave_at, ['large_cargo' => 100]);

        $this->travelTo(Date::createFromTimestamp(1_800_000_000 + 3700));
        $this->get('/overview')->assertStatus(200);
        $this->assertTrue(AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 1)->firstOrFail()->paid);

        $this->travelTo(Date::createFromTimestamp(1_800_000_000 + 6100));
        $this->assertSame(0, Artisan::call('ogamex:scheduler:process-anomalies'));
        $this->assertTrue(AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 2)->firstOrFail()->paid);
        $this->assertTrue(Anomaly::where('id', $anomaly->id)->exists());

        $this->travelTo(Date::createFromTimestamp($anomaly->expires_at + AnomalyService::DELETE_AFTER_SECONDS + 1));
        $this->assertSame(0, Artisan::call('ogamex:scheduler:process-anomalies'));
        $this->assertFalse(Anomaly::where('id', $anomaly->id)->exists());
    }

    /**
     * An offer like the live Delivery: Crystal (level 417, 4 stars, 2 waves, claim cost 1,679,398,
     * 4,541,092 crystal), with its waves at +1 h and +1 h 40 min.
     */
    private function createOffer(int $position): AnomalyOffer
    {
        $coordinate = $this->planetService->getPlanetCoordinates();
        // A free position in a nearby system.
        $system = $coordinate->system >= 490 ? $coordinate->system - 3 : $coordinate->system + 3;
        Planet::where('galaxy', $coordinate->galaxy)->where('system', $system)->where('planet', $position)->delete();

        return AnomalyOffer::create([
            'user_id' => $this->currentUserId,
            'planet_id' => $this->planetService->getPlanetId(),
            'galaxy' => $coordinate->galaxy,
            'system' => $system,
            'position' => $position,
            'level' => 417,
            'highest_level' => 405,
            'type' => 'delivery_crystal',
            'pvp' => false,
            'stars' => 4,
            'waves' => 2,
            'wave_offsets' => [1 => 3600, 2 => 6000],
            'claim_cost' => 1679398,
            'reward_metal' => 0,
            'reward_crystal' => 4541092,
            'reward_deuterium' => 0,
        ]);
    }

    /**
     * An Anomaly Encounter fleet that holds the anomaly from $arrival to $holdEnd.
     *
     * @param array<string, int> $ships
     */
    private function createHoldingFleet(Anomaly $anomaly, int $arrival, int $holdEnd, array $ships): FleetMission
    {
        $origin = $this->planetService->getPlanetCoordinates();
        $mission = new FleetMission();
        $mission->user_id = $this->currentUserId;
        $mission->planet_id_from = $this->planetService->getPlanetId();
        $mission->galaxy_from = $origin->galaxy;
        $mission->system_from = $origin->system;
        $mission->position_from = $origin->position;
        $mission->type_from = 1;
        $mission->type_to = 4;
        $mission->galaxy_to = $anomaly->galaxy;
        $mission->system_to = $anomaly->system;
        $mission->position_to = $anomaly->position;
        $mission->mission_type = OrionConstants::MISSION_ANOMALY_ENCOUNTER;
        $mission->anomaly_id = $anomaly->id;
        $mission->time_departure = $arrival - 1000;
        $mission->time_holding = $holdEnd - $arrival;
        $mission->time_arrival = $holdEnd;
        foreach ($ships as $ship => $amount) {
            $mission->{$ship} = $amount;
        }
        $mission->save();

        return $mission;
    }

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        return $player;
    }
}
