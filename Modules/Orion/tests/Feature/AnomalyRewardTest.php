<?php

namespace Modules\Orion\Tests\Feature;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyOffer;
use Modules\Orion\Models\AnomalyWave;
use Modules\Orion\Services\AnomalyRewardService;
use Modules\Orion\Services\AnomalyService;
use Modules\Orion\Services\AnomalyWaveService;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\FleetMission;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\FleetMissionService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * Collecting anomaly rewards and the Anomaly Reward Delivery (mission 20).
 */
class AnomalyRewardTest extends IsolatedAccountTestCase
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

    private AnomalyRewardService $rewardService;

    protected function setUp(): void
    {
        parent::setUp();
        $settings = resolve(SettingsService::class);
        $settings->set('economy_speed', 1);
        $this->travelTo(Date::createFromTimestamp(self::START));
        $this->rewardService = resolve(AnomalyRewardService::class);
    }

    protected function tearDown(): void
    {
        $this->travelTo(null);
        parent::tearDown();
    }

    /**
     * The transport is ceil(resources / 25,000) Large Cargos (live: 4,541,092 crystal in 182).
     */
    public function testTransportLargeCargosMatchLive(): void
    {
        $this->assertSame(182, $this->rewardService->getTransportLargeCargos(new Resources(0, 4541092, 0, 0)));
        $this->assertSame(1, $this->rewardService->getTransportLargeCargos(new Resources(1, 0, 0, 0)));
        $this->assertSame(1, $this->rewardService->getTransportLargeCargos(new Resources(25000, 0, 0, 0)));
        $this->assertSame(2, $this->rewardService->getTransportLargeCargos(new Resources(25000, 1, 0, 0)));
    }

    /**
     * Collecting a wave costs the claim cost ÷ waves (live: 839,699 per wave of 1,679,398) and sends
     * its rewards home as mission 20 from [g:s:16] of the receiving system, about 20 minutes, which takes
     * no fleet slot and cannot be recalled. On arrival the rewards are credited with "Anomaly reward
     * arrived".
     */
    public function testCollectOneWaveAndDeliver(): void
    {
        $anomaly = $this->createEarnedAnomaly();
        User::where('id', $this->currentUserId)->update(['lithium' => 2_000_000]);
        $this->assertSame(839699, $this->rewardService->getCollectCost($anomaly, 1));

        $transport = $this->rewardService->collect($this->player(), $anomaly->id, 1);

        $this->assertSame(2_000_000 - 839699, (int)User::where('id', $this->currentUserId)->value('lithium'));
        $waves = AnomalyWave::where('anomaly_id', $anomaly->id)->orderBy('wave')->get()->all();
        $this->assertTrue($waves[0]->collected);
        $this->assertFalse($waves[1]->collected);

        $coordinate = $this->planetService->getPlanetCoordinates();
        $this->assertSame(OrionConstants::MISSION_ANOMALY_REWARD_DELIVERY, $transport->mission_type);
        $this->assertSame(4, $transport->type_from);
        $this->assertSame($coordinate->galaxy, $transport->galaxy_from);
        $this->assertSame($coordinate->system, $transport->system_from);
        $this->assertSame(16, $transport->position_from);
        $this->assertSame($this->planetService->getPlanetId(), $transport->planet_id_to);
        $this->assertSame(self::START + 7000 + 1200, $transport->time_arrival);
        // 2,270,546 crystal: 91 Large Cargos.
        $this->assertSame(91, $transport->large_cargo);
        $this->assertSame(2270546.0, (float)$transport->crystal);

        $player = $this->player();
        $this->assertSame(0, $player->getFleetSlotsInUse());
        resolve(FleetMissionService::class, ['player' => $player])->cancelMission($transport);
        $transport->refresh();
        $this->assertSame(0, $transport->canceled);

        // It shows as a foreign friendly fleet, not as the player's own.
        $this->get('/ajax/fleet/eventlist/fetch')->assertStatus(200)->assertSee('Anomaly Reward Delivery')
            ->assertSee('class="neutral textBeefy"', false)
            ->assertSee('Friendly fleet | Anomaly Reward Delivery')
            ->assertDontSee('Own fleet | Anomaly Reward Delivery');

        // Arrival: the crystal is credited exactly, the Large Cargos stay NPC ships.
        $crystalBefore = (float)Planet::where('id', $this->planetService->getPlanetId())->value('crystal');
        $cargosBefore = (int)Planet::where('id', $this->planetService->getPlanetId())->value('large_cargo');
        $this->travelTo(Date::createFromTimestamp($transport->time_arrival + 1));
        resolve(FleetMissionService::class, ['player' => $player])->updateMission($transport);

        $this->assertSame($crystalBefore + 2270546, (float)Planet::where('id', $this->planetService->getPlanetId())->value('crystal'));
        $this->assertSame($cargosBefore, (int)Planet::where('id', $this->planetService->getPlanetId())->value('large_cargo'));
        $transport->refresh();
        $this->assertSame(1, $transport->processed);

        $message = Message::where('user_id', $this->currentUserId)->where('key', 'anomaly_reward_arrived')->firstOrFail();
        $this->assertSame('2270546', $message->params['crystal']);
        $this->assertSame('[coordinates]' . $anomaly->getCoordinate()->asString() . '[/coordinates]', $message->params['anomaly']);
    }

    /**
     * Waves are collected in order; nothing is collected twice; without enough Lithium nothing happens.
     */
    public function testCollectInOrderOnceAndPaysLithium(): void
    {
        $anomaly = $this->createEarnedAnomaly();
        User::where('id', $this->currentUserId)->update(['lithium' => 839699 * 2 - 1]);

        try {
            $this->rewardService->collect($this->player(), $anomaly->id, 2);
            $this->fail('Collected without enough Lithium.');
        } catch (Exception) {
        }
        $this->assertSame(0, AnomalyWave::where('anomaly_id', $anomaly->id)->where('collected', true)->count());
        $this->assertSame(0, FleetMission::where('mission_type', 20)->where('user_id', $this->currentUserId)->count());

        User::where('id', $this->currentUserId)->update(['lithium' => 839699 * 2]);
        $first = $this->rewardService->collect($this->player(), $anomaly->id, 1);
        $second = $this->rewardService->collect($this->player(), $anomaly->id, 1);
        $this->assertSame(2, AnomalyWave::where('anomaly_id', $anomaly->id)->where('collected', true)->count());
        $this->assertSame(0, (int)User::where('id', $this->currentUserId)->value('lithium'));
        $this->assertSame(2270546.0, (float)$first->crystal);
        $this->assertSame(2270546.0, (float)$second->crystal);

        try {
            $this->rewardService->collect($this->player(), $anomaly->id, 1);
            $this->fail('Collected a wave twice.');
        } catch (Exception) {
        }
        $this->assertSame(2, FleetMission::where('mission_type', 20)->where('user_id', $this->currentUserId)->count());
    }

    /**
     * Uncollected rewards disappear one hour after the last wave (live).
     */
    public function testRewardsExpireAnHourAfterTheLastWave(): void
    {
        $anomaly = $this->createEarnedAnomaly();
        User::where('id', $this->currentUserId)->update(['lithium' => 10_000_000]);

        $this->travelTo(Date::createFromTimestamp($anomaly->last_wave_at + 3599));
        $this->rewardService->collect($this->player(), $anomaly->id, 1);

        $this->travelTo(Date::createFromTimestamp($anomaly->last_wave_at + 3600));
        $this->expectException(Exception::class);
        $this->rewardService->collect($this->player(), $anomaly->id, 1);
    }

    /**
     * Both waves of the Delivery: Crystal live offer earned by 100 Large Cargos.
     */
    private function createEarnedAnomaly(): Anomaly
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
            'wave_offsets' => [1 => 3600, 2 => 6000],
            'claim_cost' => 1679398,
            'reward_metal' => 0,
            'reward_crystal' => 4541092,
            'reward_deuterium' => 0,
        ]);
        $anomaly = resolve(AnomalyService::class)->investigate($this->player(), $offer->id);

        $mission = new FleetMission();
        $mission->user_id = $this->currentUserId;
        $mission->planet_id_from = $this->planetService->getPlanetId();
        $mission->galaxy_from = $coordinate->galaxy;
        $mission->system_from = $coordinate->system;
        $mission->position_from = $coordinate->position;
        $mission->type_from = 1;
        $mission->type_to = 4;
        $mission->galaxy_to = $anomaly->galaxy;
        $mission->system_to = $anomaly->system;
        $mission->position_to = $anomaly->position;
        $mission->mission_type = OrionConstants::MISSION_ANOMALY_ENCOUNTER;
        $mission->anomaly_id = $anomaly->id;
        $mission->time_departure = self::START;
        $mission->time_holding = $anomaly->last_wave_at - (self::START + 1800);
        $mission->time_arrival = $anomaly->last_wave_at;
        $mission->large_cargo = 100;
        $mission->save();

        $this->travelTo(Date::createFromTimestamp(self::START + 7000));
        resolve(AnomalyWaveService::class)->processDueWaves($anomaly->id);
        $this->assertSame(2, AnomalyWave::where('anomaly_id', $anomaly->id)->where('paid', true)->count());

        // The fleet is back home: only its waves matter from here on.
        $mission->processed = 1;
        $mission->save();

        return $anomaly;
    }

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        $this->assertInstanceOf(PlayerService::class, $player);
        $player->getUser()->refresh();

        return $player;
    }

    /**
     * The fleet's planet was abandoned before the rewards are collected: they go to a planet the player still has.
     */
    public function testRewardsDoNotGoToAnAbandonedPlanet(): void
    {
        $anomaly = $this->createEarnedAnomaly();
        User::where('id', $this->currentUserId)->update(['lithium' => 2_000_000]);
        $this->planetService->markAsDestroyed();

        $player = $this->freshPlayer();
        $home = $player->planets->first();
        $this->assertNotNull($home);
        $transport = $this->rewardService->collect($player, $anomaly->id, 1);

        $this->assertNotSame($this->planetService->getPlanetId(), $home->getPlanetId());
        $this->assertSame($home->getPlanetId(), $transport->planet_id_to);
    }

    /**
     * The planet is abandoned while the rewards fly to it, or it is already deleted: they fly on to the main planet
     * and arrive on time.
     */
    #[DataProvider('lostPlanetProvider')]
    public function testDeliveryToAnAbandonedPlanetGoesToTheMainPlanet(bool $deleted): void
    {
        $anomaly = $this->createEarnedAnomaly();
        User::where('id', $this->currentUserId)->update(['lithium' => 2_000_000]);
        $transport = $this->rewardService->collect($this->player(), $anomaly->id, 1);
        $this->assertSame($this->planetService->getPlanetId(), $transport->planet_id_to);
        $this->planetService->markAsDestroyed();
        if ($deleted) {
            FleetMission::where('id', $transport->id)->update(['planet_id_to' => null]);
        }
        $home = $this->freshPlayer()->planets->first();
        $this->assertNotNull($home);

        $this->get('/overview')->assertStatus(200);
        $transport->refresh();
        $this->assertSame($home->getPlanetId(), $transport->planet_id_to);
        $this->assertSame($home->getPlanetCoordinates()->position, $transport->position_to);
        $this->assertSame(0, (int)$transport->processed);

        $before = (float)Planet::where('id', $home->getPlanetId())->value('crystal');
        $this->travelTo(Date::createFromTimestamp($transport->time_arrival + 1));
        $this->get('/overview')->assertStatus(200);
        $this->assertSame(1, (int)$transport->refresh()->processed);
        $this->assertGreaterThanOrEqual($before + 2270546, (float)Planet::where('id', $home->getPlanetId())->value('crystal'));
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function lostPlanetProvider(): array
    {
        return ['abandoned' => [false], 'deleted' => [true]];
    }

    /**
     * A delivery to a moon that is gone when it lands does not turn around, it has no way back.
     */
    #[DataProvider('bodyTypeProvider')]
    public function testDeliveryLandsOnTheMainPlanetWhenItsTargetIsGone(int $type): void
    {
        $anomaly = $this->createEarnedAnomaly();
        User::where('id', $this->currentUserId)->update(['lithium' => 2_000_000]);
        $transport = $this->rewardService->collect($this->player(), $anomaly->id, 1);
        FleetMission::where('id', $transport->id)->update(['type_to' => $type]);
        Planet::where('id', $this->planetService->getPlanetId())->update(['destroyed' => self::START + 7100, 'planet_type' => $type]);
        $player = $this->freshPlayer();
        $home = $player->planets->first();
        $this->assertNotNull($home);
        $before = (float)Planet::where('id', $home->getPlanetId())->value('crystal');

        $this->travelTo(Date::createFromTimestamp($transport->time_arrival + 1));
        resolve(FleetMissionService::class, ['player' => $player])->updateMission($transport);

        $this->assertSame(1, (int)$transport->refresh()->processed);
        $this->assertSame($before + 2270546, (float)Planet::where('id', $home->getPlanetId())->value('crystal'));
        $this->assertFalse(FleetMission::where('parent_id', $transport->id)->exists());
        $this->assertSame(1, Message::where('user_id', $this->currentUserId)->where('key', 'anomaly_reward_arrived')->count());
    }

    /**
     * @return array<string, array{int}>
     */
    public static function bodyTypeProvider(): array
    {
        return ['planet' => [1], 'moon' => [3]];
    }

    private function freshPlayer(): PlayerService
    {
        return resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
    }

    /**
     * Collecting locks the receiving planet before the player, as every other request does.
     */
    public function testCollectLocksThePlanetBeforeThePlayer(): void
    {
        $anomaly = $this->createEarnedAnomaly();
        User::where('id', $this->currentUserId)->update(['lithium' => 2_000_000]);
        $player = $this->player();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->rewardService->collect($player, $anomaly->id, 1);
        $locks = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $query): bool => str_contains($query, 'for update')));
        DB::disableQueryLog();

        $user = array_find_key($locks, fn (string $query): bool => str_contains($query, 'from `users`'));
        $this->assertNotNull($user);
        $this->assertStringContainsString('from `planets`', $locks[$user - 1]);
        $this->assertStringContainsString('from `anomalies`', $locks[$user - 2]);
    }
}
