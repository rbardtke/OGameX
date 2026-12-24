<?php

namespace Modules\Orion\Tests\Feature;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyOffer;
use Modules\Orion\Models\AnomalyWave;
use Modules\Orion\Services\AnomalyPvpService;
use Modules\Orion\Services\AnomalyRewardService;
use Modules\Orion\Services\AnomalyService;
use Modules\Orion\Services\AnomalyWaveService;
use Modules\Orion\Services\OrionBridge;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\BattleReport;
use OGame\Models\DebrisField;
use OGame\Models\FleetMission;
use OGame\Models\FleetUnion;
use OGame\Models\Message;
use OGame\Services\FleetMissionService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * PvP anomalies: other players attack the fleets holding them; wiping them out takes the remaining waves over.
 */
class AnomalyPvpTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    /**
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['Orion' => true];
    }

    private const int START = 1_800_000_000;

    private PlanetService $ownerPlanet;

    protected function setUp(): void
    {
        parent::setUp();
        $settings = resolve(SettingsService::class);
        $settings->set('economy_speed', 1);
        $this->travelTo(Date::createFromTimestamp(self::START));
        $this->ownerPlanet = $this->createForeignPlanet();
        $this->planetAddResources(new \OGame\Models\Resources(0, 0, 10_000_000, 0));
    }

    protected function tearDown(): void
    {
        $this->travelTo(null);
        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function engineProvider(): array
    {
        return ['php' => ['php'], 'rust' => ['rust']];
    }

    /**
     * Only a PvP anomaly held by someone else can be attacked; the galaxy offers the attack to everyone but the
     * holder.
     */
    public function testOnlyPvpAnomaliesOfOthersCanBeAttacked(): void
    {
        $pvp = $this->createOwnerAnomaly(true);
        $this->assertTrue(resolve(\OGame\Contracts\Orion::class)->canAttackAnomalyAt($this->planetService, $pvp->getCoordinate()));
        $this->assertFalse(resolve(\OGame\Contracts\Orion::class)->canAttackAnomalyAt($this->ownerPlanet, $pvp->getCoordinate()));

        $rows = $this->post('/ajax/galaxy', ['_token' => csrf_token(), 'galaxy' => $pvp->galaxy, 'system' => $pvp->system])
            ->assertStatus(200)->json('orionAnomalies');
        $this->assertCount(1, $rows);
        $this->assertNull($rows[0]['sendFleetLink']);
        $this->assertStringContainsString('mission=1', (string)$rows[0]['attackLink']);

        // PvE: no attack.
        $pvp->pvp = false;
        $pvp->save();
        $this->assertFalse(resolve(\OGame\Contracts\Orion::class)->canAttackAnomalyAt($this->planetService, $pvp->getCoordinate()));
        $rows = $this->post('/ajax/galaxy', ['_token' => csrf_token(), 'galaxy' => $pvp->galaxy, 'system' => $pvp->system])->json('orionAnomalies');
        $this->assertNull($rows[0]['attackLink']);
        $this->dispatchTo($pvp, OrionConstants::MISSION_ATTACK, ['am207' => 10], false);
    }

    /**
     * The fleet page names the anomaly as the target and lists only the missions possible there (live): for a
     * player who does not hold it, Attack; Anomaly Encounter is for the holder.
     */
    public function testFleetPageTargetIsTheAnomaly(): void
    {
        $anomaly = $this->createOwnerAnomaly(true);
        $this->planetAddUnit('battle_ship', 1);
        $response = $this->post('/ajax/fleet/dispatch/check-target', [
            '_token' => csrf_token(),
            'galaxy' => $anomaly->galaxy,
            'system' => $anomaly->system,
            'position' => $anomaly->position,
            'type' => 4,
            'am207' => 1,
        ])->assertStatus(200);
        $this->assertTrue($response->json('anomalyTarget'));
        $this->assertSame('Fighter Patrol', $response->json('targetPlanet.name'));
        $this->assertTrue($response->json('orders.1'));
        $this->assertFalse($response->json('orders.14'));

        // Plain deep space is no anomaly target.
        $response = $this->post('/ajax/fleet/dispatch/check-target', [
            '_token' => csrf_token(),
            'galaxy' => $anomaly->galaxy,
            'system' => $anomaly->system,
            'position' => 16,
            'type' => 4,
            'am207' => 1,
        ])->assertStatus(200);
        $this->assertFalse($response->json('anomalyTarget'));
    }

    /**
     * The attack lands between the waves: the owner's fleet wins wave 1, the attack wipes it out, and the attacker
     * holds the anomaly. Settled by the scheduler alone, in arrival order. The attacker's fleet then wins wave 2;
     * each player collects only the wave they won.
     */
    #[DataProvider('engineProvider')]
    public function testWipingOutTheHoldersTakesTheRemainingWavesOver(string $engine): void
    {
        resolve(SettingsService::class)->set('battle_engine', $engine);
        $anomaly = $this->createOwnerAnomaly(true);
        $attack = $this->dispatchTo($anomaly, OrionConstants::MISSION_ATTACK, ['am207' => 300]);
        $this->assertSame($anomaly->id, $attack->anomaly_id);
        $arrival = $attack->time_arrival;
        $flight = $arrival - self::START;

        // Wave 1 just before the attack, wave 2 after the attacker could send a fleet of its own.
        $this->scheduleWaves($anomaly, $arrival - 100, $arrival + $flight + 600);
        $holder = $this->hold($anomaly, ['cruiser' => 3]);

        // Nobody loads a page: the scheduler settles wave 1, then the attack.
        $this->travelTo(Date::createFromTimestamp($arrival + 1));
        resolve(AnomalyWaveService::class)->processAllDue();

        $wave1 = AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 1)->firstOrFail();
        $this->assertTrue($wave1->paid);
        $this->assertNull($wave1->earned_by_user_id);

        $anomaly->refresh();
        $this->assertSame($this->currentUserId, $anomaly->holder_user_id);
        $this->assertSame(1, (int)$holder->refresh()->processed);
        $this->assertSame(0, (int)$holder->cruiser);
        $attack->refresh();
        $this->assertSame(1, (int)$attack->processed);
        $return = FleetMission::where('parent_id', $attack->id)->firstOrFail();
        $this->assertGreaterThan(0, (int)$return->battle_ship);

        // The report: the attacker against the holder, sent to both; the cruisers left debris at the anomaly.
        $report = BattleReport::where('planet_galaxy', $anomaly->galaxy)->where('planet_system', $anomaly->system)
            ->where('planet_position', $anomaly->position)->get()
            ->first(fn (BattleReport $each) => ($each->attacker['player_id'] ?? null) === $this->currentUserId);
        $this->assertNotNull($report);
        $this->assertSame($anomaly->user_id, $report->defender['player_id'] ?? null);
        $this->assertSame(1, Message::where('user_id', $this->currentUserId)->where('key', 'battle_report')->count());
        $this->assertSame(2, Message::where('user_id', $anomaly->user_id)->where('key', 'battle_report')->count());
        $this->assertTrue(DebrisField::where('galaxy', $anomaly->galaxy)->where('system', $anomaly->system)->where('planet', $anomaly->position)->exists());

        // The owner can no longer send fleets there or remove it; the attacker can send one.
        $this->assertFalse(resolve(\OGame\Contracts\Orion::class)->canAttackAnomalyAt($this->planetService, $anomaly->getCoordinate()));
        $this->assertTrue(resolve(\OGame\Contracts\Orion::class)->canAttackAnomalyAt($this->ownerPlanet, $anomaly->getCoordinate()));
        $this->get('/orion?tab=missions')->assertStatus(200)->assertSee('Reinforce Mission');
        $this->dispatchTo($anomaly, OrionConstants::MISSION_ANOMALY_ENCOUNTER, ['am207' => 50]);

        $this->travelTo(Date::createFromTimestamp($anomaly->last_wave_at + 1));
        resolve(AnomalyWaveService::class)->processAllDue();
        $wave2 = AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 2)->firstOrFail();
        $this->assertTrue($wave2->paid);
        $this->assertSame($this->currentUserId, $wave2->earned_by_user_id);

        $rewards = resolve(AnomalyRewardService::class);
        $this->assertSame([1], $rewards->getCollectableWaves($anomaly, $anomaly->user_id)->pluck('wave')->all());
        $this->assertSame([2], $rewards->getCollectableWaves($anomaly, $this->currentUserId)->pluck('wave')->all());
    }

    /**
     * An attack the holders survive changes nothing: the attacker's fleet is lost, the owner keeps the anomaly.
     */
    public function testHoldersThatSurviveKeepTheAnomaly(): void
    {
        $anomaly = $this->createOwnerAnomaly(true);
        $attack = $this->dispatchTo($anomaly, OrionConstants::MISSION_ATTACK, ['am204' => 1]);
        $this->scheduleWaves($anomaly, $attack->time_arrival + 300, $attack->time_arrival + 600);
        $holder = $this->hold($anomaly, ['battle_ship' => 100]);

        $this->travelTo(Date::createFromTimestamp($attack->time_arrival + 1));
        resolve(AnomalyWaveService::class)->processAllDue();

        $this->assertSame(1, (int)$attack->refresh()->processed);
        $this->assertFalse(FleetMission::where('parent_id', $attack->id)->exists());
        $this->assertNull($anomaly->refresh()->holder_user_id);
        $this->assertSame(100, (int)$holder->refresh()->battle_ship);
        $this->assertSame(0, (int)$holder->processed);
    }

    /**
     * An attack that finds no fleet holding the anomaly fights nothing and flies home (assumed).
     */
    public function testAttackOnAnUnheldAnomalyFliesHome(): void
    {
        $anomaly = $this->createOwnerAnomaly(true);
        $attack = $this->dispatchTo($anomaly, OrionConstants::MISSION_ATTACK, ['am207' => 5]);
        $this->scheduleWaves($anomaly, $attack->time_arrival + 300, $attack->time_arrival + 600);

        $this->travelTo(Date::createFromTimestamp($attack->time_arrival + 1));
        resolve(AnomalyWaveService::class)->processAllDue();

        $this->assertSame(1, (int)$attack->refresh()->processed);
        $this->assertSame(5, (int)FleetMission::where('parent_id', $attack->id)->firstOrFail()->battle_ship);
        $this->assertNull($anomaly->refresh()->holder_user_id);
    }

    /**
     * A PvP Fighter Patrol of the foreign player, two systems from the current player.
     */
    private function createOwnerAnomaly(bool $pvp): Anomaly
    {
        // A free position nearby (deleting a planet there could fail on its fleets in a full run).
        $empty = $this->getNearbyEmptyCoordinate();
        Anomaly::where('galaxy', $empty->galaxy)->where('system', $empty->system)->where('position', $empty->position)->delete();

        $fleet = ['units' => ['light_fighter' => 1], 'weapon' => 0, 'shield' => 0, 'armor' => 0];
        $offer = AnomalyOffer::create([
            'user_id' => $this->ownerId(),
            'planet_id' => $this->ownerPlanet->getPlanetId(),
            'galaxy' => $empty->galaxy,
            'system' => $empty->system,
            'position' => $empty->position,
            'level' => 100,
            'highest_level' => 100,
            'type' => 'fighter_patrol',
            'pvp' => $pvp,
            'stars' => 3,
            'waves' => 2,
            'wave_offsets' => [1 => 1800, 2 => 2700],
            'wave_fleets' => [1 => $fleet, 2 => $fleet],
            'claim_cost' => 1_000_000,
            'reward_metal' => 0,
            'reward_crystal' => 0,
            'reward_deuterium' => 0,
            'ship_share' => 1.0,
        ]);

        return resolve(AnomalyService::class)->investigate($this->owner(), $offer->id);
    }

    /**
     * Move the anomaly's two waves (and its end) to the given times.
     */
    private function scheduleWaves(Anomaly $anomaly, int $wave1, int $wave2): void
    {
        AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 1)->update(['arrives_at' => $wave1]);
        AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 2)->update(['arrives_at' => $wave2]);
        $anomaly->last_wave_at = $wave2;
        $anomaly->expires_at = $wave2 + 3600;
        $anomaly->save();
    }

    /**
     * The owner's fleet holding the anomaly from START + 10 until its last wave.
     *
     * @param array<string, int> $ships
     */
    private function hold(Anomaly $anomaly, array $ships): FleetMission
    {
        $coordinate = $this->ownerPlanet->getPlanetCoordinates();
        $mission = new FleetMission();
        $mission->user_id = $this->ownerId();
        $mission->planet_id_from = $this->ownerPlanet->getPlanetId();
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
        $mission->time_holding = $anomaly->last_wave_at - (self::START + 10);
        $mission->time_arrival = $anomaly->last_wave_at;
        foreach ($ships as $machineName => $amount) {
            $mission->{$machineName} = $amount;
        }
        $mission->save();

        return $mission;
    }

    /**
     * Send a fleet from the current planet to the anomaly; returns the new mission.
     *
     * @param array<string, int> $ships Ship field names (am + id) and amounts.
     */
    private function dispatchTo(Anomaly $anomaly, int $mission, array $ships, bool $possible = true): FleetMission
    {
        foreach ($ships as $field => $amount) {
            $machineName = \OGame\Services\ObjectService::getUnitObjectById((int)substr($field, 2))->machine_name;
            $this->planetAddUnit($machineName, $amount);
        }
        $before = (int)FleetMission::max('id');
        $response = $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $anomaly->galaxy,
            'system' => $anomaly->system,
            'position' => $anomaly->position,
            'type' => 4,
            'mission' => $mission,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            '_token' => csrf_token(),
            'holdingtime' => 0,
            'speed' => 10,
            ...$ships,
        ]);
        if (!$possible) {
            $this->assertFalse((bool)$response->json('success'));
            $this->assertSame($before, (int)FleetMission::max('id'));

            return new FleetMission();
        }
        $response->assertStatus(200)->assertJson(['success' => true]);

        return FleetMission::where('id', '>', $before)->where('user_id', $this->currentUserId)->latest('id')->firstOrFail();
    }

    private function ownerId(): int
    {
        $owner = $this->ownerPlanet->getPlayer();
        $this->assertInstanceOf(PlayerService::class, $owner);

        return $owner->getId();
    }

    private function owner(): PlayerService
    {
        return resolve(PlayerServiceFactory::class)->make($this->ownerId(), true);
    }

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        $this->assertInstanceOf(PlayerService::class, $player);

        return $player;
    }

    /**
     * An attack on an anomaly is fought alone: it can neither start nor join a fleet union, and the movement page
     * does not offer it.
     */
    public function testAttackOnAnAnomalyCannotFormAUnion(): void
    {
        $anomaly = $this->createOwnerAnomaly(true);
        $attack = $this->dispatchTo($anomaly, OrionConstants::MISSION_ATTACK, ['am207' => 5]);

        $this->get('/fleet/movement')->assertStatus(200)->assertSee('fleet' . $attack->id, false)->assertDontSee('id="federation_', false);
        $this->get('/overlay/fleet/federation?fleet=' . $attack->id)->assertStatus(404);
        $this->post('/ajax/fleet/union/create', ['fleetID' => $attack->id, '_token' => csrf_token()])->assertStatus(400);

        $union = $this->unionAt($anomaly, $attack->time_arrival + 100);
        $this->post('/ajax/fleet/union/join', ['fleet_mission_id' => $attack->id, 'union_id' => $union->id, '_token' => csrf_token()])->assertStatus(400);

        $attack->refresh();
        $this->assertSame(1, $attack->mission_type);
        $this->assertNull($attack->union_id);

        // From the fleet page: refused before a fleet starts.
        $this->planetAddUnit('battle_ship', 5);
        $before = (int)FleetMission::max('id');
        $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $anomaly->galaxy, 'system' => $anomaly->system, 'position' => $anomaly->position, 'type' => 4,
            'mission' => 1, 'union' => $union->id, 'speed' => 10, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0,
            'holdingtime' => 0, 'am207' => 5, '_token' => csrf_token(),
        ])->assertJson(['success' => false]);
        $this->assertSame($before, (int)FleetMission::max('id'));
        $union->delete();
    }

    /**
     * Fleets of a union that is already flying to an anomaly are settled like any attack, each on its own: before the
     * holder's fleet starts home, and none stays there.
     */
    public function testUnionFleetsAlreadyUnderwayAreSettled(): void
    {
        $anomaly = $this->createOwnerAnomaly(true);
        $this->playerSetResearchLevel('computer_technology', 5);
        $first = $this->dispatchTo($anomaly, OrionConstants::MISSION_ATTACK, ['am207' => 200]);
        $second = $this->dispatchTo($anomaly, OrionConstants::MISSION_ATTACK, ['am207' => 200]);
        $arrival = $first->time_arrival;
        $union = $this->unionAt($anomaly, $arrival);
        FleetMission::where('id', $first->id)->update(['mission_type' => 2, 'union_id' => $union->id, 'union_slot' => 1, 'time_arrival' => $arrival]);
        FleetMission::where('id', $second->id)->update(['mission_type' => 2, 'union_id' => $union->id, 'union_slot' => 2, 'time_arrival' => $arrival]);
        $this->scheduleWaves($anomaly, self::START + 20, $arrival + 60);
        $holder = $this->hold($anomaly, ['cruiser' => 3]);

        // Only the holder comes back online, after the hold ended.
        $this->travelTo(Date::createFromTimestamp($arrival + 120));
        $this->assertSame(2, resolve(AnomalyWaveService::class)->pendingAttacks($anomaly->id)->count());
        resolve(FleetMissionService::class, ['player' => $this->owner()])->updateMission($holder);
        $this->assertSame(0, (int)$holder->refresh()->processed, 'The holder left before the attacks were fought.');

        resolve(AnomalyWaveService::class)->processAllDue();

        $this->assertSame([1, 1], [(int)$first->refresh()->processed, (int)$second->refresh()->processed]);
        $this->assertSame(2, FleetMission::whereIn('parent_id', [$first->id, $second->id])->count());
        $this->assertSame(0, (int)$holder->refresh()->cruiser);
        $this->assertFalse(FleetMission::where('parent_id', $holder->id)->exists());
        $this->assertSame($this->currentUserId, $anomaly->refresh()->holder_user_id);
    }

    /**
     * A fleet that already started home keeps its ship counts on the finished flight, but holds nothing any more.
     */
    public function testFleetThatStartedHomeHoldsNoLonger(): void
    {
        $anomaly = $this->createOwnerAnomaly(true);
        $holder = $this->hold($anomaly, ['cruiser' => 3]);
        $service = resolve(AnomalyWaveService::class);
        $this->assertCount(1, $service->getHoldingFleets($anomaly, self::START + 20));

        $holder->processed = 1;
        $holder->save();

        $this->assertCount(0, $service->getHoldingFleets($anomaly, self::START + 20));
    }

    private function unionAt(Anomaly $anomaly, int $arrival): FleetUnion
    {
        return FleetUnion::create([
            'user_id' => $this->currentUserId,
            'name' => 'Anomaly',
            'galaxy_to' => $anomaly->galaxy,
            'system_to' => $anomaly->system,
            'position_to' => $anomaly->position,
            'planet_type_to' => 4,
            'time_arrival' => $arrival,
            'max_fleets' => 16,
            'max_players' => 5,
        ]);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function earlierByProvider(): array
    {
        return ['seconds earlier' => [35], 'the same second, sent first' => [0]];
    }

    /**
     * The attack that arrived first fights first, also when the later one is processed before it and no wave lies
     * between them.
     */
    #[DataProvider('earlierByProvider')]
    public function testEarlierAttackOfAnotherPlayerIsFoughtFirst(int $earlier): void
    {
        $anomaly = $this->createOwnerAnomaly(true);
        $arrival = self::START + 1000;
        $rival = $this->createForeignPlanet();
        $first = $this->attackFrom($rival, $anomaly, $arrival - $earlier, ['battle_ship' => 200]);
        $second = $this->attackFrom($this->planetService, $anomaly, $arrival, ['battle_ship' => 200]);
        $this->scheduleWaves($anomaly, $arrival + 600, $arrival + 1200);
        $holder = $this->hold($anomaly, ['cruiser' => 3]);

        $this->travelTo(Date::createFromTimestamp($arrival + 1));
        $outcome = resolve(AnomalyPvpService::class)->resolveAttack($second);

        $this->assertSame(1, (int)$first->refresh()->processed);
        $this->assertSame(1, (int)$holder->refresh()->processed);
        $this->assertSame($rival->getPlayer()?->getId(), $anomaly->refresh()->holder_user_id);
        $this->assertSame(200, $outcome['units']->getAmountByMachineName('battle_ship'));
    }

    /**
     * What decides a fight is read with a lock: a plain read can still see the anomaly, its waves and the holding
     * fleets as they were before the wait for the anomaly.
     */
    public function testAnomalyWavesAndHoldersAreReadWithALock(): void
    {
        $anomaly = $this->createOwnerAnomaly(true);
        $arrival = self::START + 1000;
        $attack = $this->attackFrom($this->planetService, $anomaly, $arrival, ['battle_ship' => 200]);
        $this->scheduleWaves($anomaly, $arrival - 100, $arrival + 600);
        $this->hold($anomaly, ['cruiser' => 3]);
        $this->travelTo(Date::createFromTimestamp($arrival + 1));

        $queries = $this->queriesOf(fn () => resolve(AnomalyPvpService::class)->resolveAttack($attack));

        $this->assertSame($this->currentUserId, $anomaly->refresh()->holder_user_id);
        $locked = $this->positionOf($queries, '/^select .* from `anomalies` .* for update$/');
        $reads = array_filter(array_slice($queries, $locked), fn (string $sql): bool => preg_match('/^select \* from `anomalies` /', $sql) === 1
            || preg_match('/^select \* from `anomaly_waves` .*`processed` = /', $sql) === 1
            || preg_match('/^select \* from `fleet_missions` .*(COALESCE|`id` = )/', $sql) === 1);
        $this->assertGreaterThan(4, count($reads));
        foreach ($reads as $sql) {
            $this->assertStringEndsWith('for update', $sql);
        }
    }

    /**
     * Everyone locks in one order: the anomaly, the planets of the attackers, then the fleets. A page load of the
     * attacker settles the attack that way too, before the fleets of the attacker's planets are processed.
     */
    #[DataProvider('settlerProvider')]
    public function testAttackLocksAnomalyThenPlanetsThenFleets(string $settler): void
    {
        $anomaly = $this->createOwnerAnomaly(true);
        $arrival = self::START + 1000;
        $attack = $this->attackFrom($this->planetService, $anomaly, $arrival, ['battle_ship' => 200]);
        $this->scheduleWaves($anomaly, $arrival + 600, $arrival + 1200);
        $holder = $this->hold($anomaly, ['cruiser' => 3]);
        $this->travelTo(Date::createFromTimestamp($arrival + 1));

        $queries = $this->queriesOf(fn () => match ($settler) {
            'scheduler' => resolve(AnomalyWaveService::class)->processDueWaves($anomaly->id),
            'holder' => resolve(OrionBridge::class)->processDueWavesForUser($this->ownerId()),
            default => $this->get('/overview')->assertStatus(200),
        });

        $this->assertSame(1, (int)$attack->refresh()->processed);
        $this->assertSame(1, (int)$holder->refresh()->processed);
        $this->assertSame($this->currentUserId, $anomaly->refresh()->holder_user_id);

        $fleets = $this->positionOf($queries, '/^select .* from `fleet_missions` .* for update$/');
        $before = array_slice($queries, 0, $fleets);
        $anomalyLock = $this->positionOf($before, '/^select .* from `anomalies` .* for update$/');
        $planets = count(preg_grep('/^select .* from `planets` where `id` = .* for update$/', array_slice($before, $anomalyLock)) ?: []);
        $this->assertSame($this->player()->planets->allCount(), $planets);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function settlerProvider(): array
    {
        return ['scheduler' => ['scheduler'], 'holder' => ['holder'], 'attacker' => ['attacker']];
    }

    /**
     * An attack settled long after it came home: the page shows, and the request works with, the ships that landed.
     */
    public function testAttackerSeesTheFleetThatIsAlreadyBack(): void
    {
        $anomaly = $this->createOwnerAnomaly(true);
        $arrival = self::START + 1000;
        $attack = $this->attackFrom($this->planetService, $anomaly, $arrival, ['battle_ship' => 200]);
        $this->scheduleWaves($anomaly, $arrival + 6000, $arrival + 9000);
        $this->travelTo(Date::createFromTimestamp($arrival + 2000));

        $this->get('/overview')->assertStatus(200);

        $this->assertSame(1, (int)FleetMission::where('parent_id', $attack->id)->firstOrFail()->processed);
        $this->assertSame(200, resolve(PlayerService::class)->planets->getById($this->planetService->getPlanetId())->getObjectAmount('battle_ship'));
    }

    /**
     * The anomaly was removed before the attack was settled: the attacker's fleet flies home unharmed, also when only
     * the scheduler runs, and the holder's fleet does not wait for the attacker.
     */
    public function testAttackOnARemovedAnomalyFliesHome(): void
    {
        $anomaly = $this->createOwnerAnomaly(true);
        $arrival = self::START + 1000;
        $attack = $this->attackFrom($this->planetService, $anomaly, $arrival, ['battle_ship' => 5]);
        $this->scheduleWaves($anomaly, $arrival + 600, $arrival + 1200);
        $holder = $this->hold($anomaly, ['cruiser' => 3]);
        // The owner's fleet is still on its way when the owner removes the anomaly, and arrives after the attack.
        $holder->time_holding = 100;
        $holder->save();
        resolve(AnomalyService::class)->remove($this->owner(), $anomaly->id);
        $this->assertSame($arrival + 1100, $holder->refresh()->time_arrival);

        $this->travelTo(Date::createFromTimestamp($arrival + 1101));
        resolve(FleetMissionService::class, ['player' => $this->owner()])->updateMission($holder);
        $this->assertSame(1, (int)$holder->refresh()->processed);
        $this->assertSame(3, (int)FleetMission::where('parent_id', $holder->id)->firstOrFail()->cruiser);

        resolve(AnomalyWaveService::class)->processAllDue();
        $this->assertSame(1, (int)$attack->refresh()->processed);
        $this->assertSame(5, (int)FleetMission::where('parent_id', $attack->id)->firstOrFail()->battle_ship);
    }

    /**
     * Fleets wait for an anomaly only while it can still be settled. Once it is removed, deleted or ended more than a
     * day ago (when the scheduler would have deleted it), they fly home with their owner's other fleets.
     */
    public function testFleetsDoNotWaitForAnAnomalyThatIsNotSettledAnyMore(): void
    {
        $anomaly = $this->createOwnerAnomaly(true);
        $arrival = self::START + 1000;
        $attack = $this->attackFrom($this->planetService, $anomaly, $arrival, ['battle_ship' => 200]);
        $this->scheduleWaves($anomaly, $arrival + 600, $arrival + 1200);
        $holder = $this->hold($anomaly, ['cruiser' => 3]);
        $bridge = resolve(OrionBridge::class);

        $this->travelTo(Date::createFromTimestamp($arrival + 1));
        $this->assertTrue($bridge->settlesAnomalyAttackLater($attack));
        Anomaly::where('id', $anomaly->id)->update(['removed_at' => $arrival]);
        $this->assertFalse($bridge->settlesAnomalyAttackLater($attack));
        Anomaly::where('id', $anomaly->id)->update(['removed_at' => null]);

        $this->travelTo(Date::createFromTimestamp($anomaly->expires_at + AnomalyService::DELETE_AFTER_SECONDS));
        $this->assertTrue($bridge->settlesAnomalyAttackLater($attack));
        $this->travel(1)->seconds();
        $this->assertFalse($bridge->settlesAnomalyAttackLater($attack));

        // Nothing settled the anomaly: both fleets still come home.
        resolve(FleetMissionService::class, ['player' => $this->player()])->updateMission($attack);
        resolve(FleetMissionService::class, ['player' => $this->owner()])->updateMission($holder);
        $this->assertSame([1, 1], [(int)$attack->refresh()->processed, (int)$holder->refresh()->processed]);
        $this->assertSame(200, (int)FleetMission::where('parent_id', $attack->id)->firstOrFail()->battle_ship);
        $this->assertSame(3, (int)FleetMission::where('parent_id', $holder->id)->firstOrFail()->cruiser);

        $attack->anomaly_id = null;
        $this->assertFalse($bridge->settlesAnomalyAttackLater($attack));
    }

    /**
     * With the attacker's other fleets the attack is left alone: Orion settles it, in the order things happened at the
     * anomaly.
     */
    public function testAttackWaitsUntilTheAnomalyIsSettled(): void
    {
        $anomaly = $this->createOwnerAnomaly(true);
        $arrival = self::START + 1000;
        $attack = $this->attackFrom($this->planetService, $anomaly, $arrival, ['battle_ship' => 200]);
        $this->scheduleWaves($anomaly, $arrival + 600, $arrival + 1200);
        $this->hold($anomaly, ['cruiser' => 3]);
        $this->travelTo(Date::createFromTimestamp($arrival + 1));

        $this->player()->updateFleetMissions();
        $this->assertSame(0, (int)$attack->refresh()->processed);
        $this->assertNull($anomaly->refresh()->holder_user_id);

        $this->get('/overview')->assertStatus(200);
        $this->assertSame(1, (int)$attack->refresh()->processed);
        $this->assertSame($this->currentUserId, $anomaly->refresh()->holder_user_id);
    }

    /**
     * An Attack from a planet on the anomaly, under way since START.
     *
     * @param array<string, int> $ships
     */
    private function attackFrom(PlanetService $planet, Anomaly $anomaly, int $arrival, array $ships): FleetMission
    {
        $coordinate = $planet->getPlanetCoordinates();
        $mission = new FleetMission();
        $mission->user_id = (int)$planet->getPlayer()?->getId();
        $mission->planet_id_from = $planet->getPlanetId();
        $mission->galaxy_from = $coordinate->galaxy;
        $mission->system_from = $coordinate->system;
        $mission->position_from = $coordinate->position;
        $mission->type_from = 1;
        $mission->type_to = 4;
        $mission->galaxy_to = $anomaly->galaxy;
        $mission->system_to = $anomaly->system;
        $mission->position_to = $anomaly->position;
        $mission->mission_type = OrionConstants::MISSION_ATTACK;
        $mission->anomaly_id = $anomaly->id;
        $mission->time_departure = self::START;
        $mission->time_arrival = $arrival;
        foreach ($ships as $machineName => $amount) {
            $mission->{$machineName} = $amount;
        }
        $mission->save();

        return $mission->refresh();
    }

    /**
     * @return array<int, string> The statements $action runs.
     */
    private function queriesOf(callable $action): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $action();
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    }

    /**
     * @param array<int, string> $queries
     */
    private function positionOf(array $queries, string $pattern): int
    {
        $found = preg_grep($pattern, $queries) ?: [];
        $this->assertNotEmpty($found, 'No statement like ' . $pattern);

        return (int)array_key_first($found);
    }
}
