<?php

namespace Modules\Orion\Tests\Feature;

use Illuminate\Support\Facades\Date;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyOffer;
use Modules\Orion\Models\AnomalyWave;
use Modules\Orion\Services\AnomalyRewardService;
use Modules\Orion\Services\AnomalyService;
use Modules\Orion\Services\AnomalyWaveService;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\BattleReport;
use OGame\Models\DebrisField;
use OGame\Models\FleetMission;
use OGame\Models\Message;
use OGame\Models\Planet;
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
        $this->ownerPlanet = $this->getNearbyForeignPlanet();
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
        resolve(\OGame\Services\FleetMissionService::class, ['player' => $this->player()])->updateMission($attack);

        $this->assertSame(1, (int)$attack->refresh()->processed);
        $this->assertSame(5, (int)FleetMission::where('parent_id', $attack->id)->firstOrFail()->battle_ship);
        $this->assertNull($anomaly->refresh()->holder_user_id);
    }

    /**
     * A PvP Fighter Patrol of the foreign player, two systems from the current player.
     */
    private function createOwnerAnomaly(bool $pvp): Anomaly
    {
        $coordinate = $this->planetService->getPlanetCoordinates();
        $system = $coordinate->system >= 490 ? $coordinate->system - 2 : $coordinate->system + 2;
        Planet::where('galaxy', $coordinate->galaxy)->where('system', $system)->where('planet', 8)->delete();
        Anomaly::where('galaxy', $coordinate->galaxy)->where('system', $system)->where('position', 8)->delete();

        $fleet = ['units' => ['light_fighter' => 1], 'weapon' => 0, 'shield' => 0, 'armor' => 0];
        $offer = AnomalyOffer::create([
            'user_id' => $this->ownerId(),
            'planet_id' => $this->ownerPlanet->getPlanetId(),
            'galaxy' => $coordinate->galaxy,
            'system' => $system,
            'position' => 8,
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
}
