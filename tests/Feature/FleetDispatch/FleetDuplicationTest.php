<?php

namespace Tests\Feature\FleetDispatch;

use Exception;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\FleetDispatchTestCase;

/**
 * A fleet exists once: neither recalling it twice nor odd ship counts may create ships or resources.
 */
class FleetDuplicationTest extends FleetDispatchTestCase
{
    protected int $missionType = 3;

    protected string $missionName = 'Transport';

    protected function basicSetup(): void
    {
        $this->planetSetObjectLevel('robot_factory', 2);
        $this->planetSetObjectLevel('shipyard', 1);
        $this->planetSetObjectLevel('research_lab', 1);
        $this->playerSetResearchLevel('energy_technology', 1);
        $this->playerSetResearchLevel('combustion_drive', 1);
        $this->planetAddUnit('small_cargo', 5);
        $this->planetAddResources(new Resources(5000, 5000, 100000, 0));
    }

    private function sendTransport(): FleetMission
    {
        $this->basicSetup();
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 5);
        $this->sendMissionToSecondPlanet($units, new Resources(5000, 5000, 0, 0));

        return FleetMission::where('user_id', $this->currentUserId)->whereNull('parent_id')->orderByDesc('id')->firstOrFail();
    }

    /**
     * Two recalls that both read the fleet before either was saved start only one return trip.
     */
    public function testRecallingTheSameFleetTwiceReturnsItOnce(): void
    {
        $mission = $this->sendTransport();
        $this->travel(1)->minutes();

        $first = FleetMission::findOrFail($mission->id);
        $second = FleetMission::findOrFail($mission->id);
        $service = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $service->cancelMission($first);
        $service->cancelMission($second);

        $this->assertSame(1, FleetMission::where('parent_id', $mission->id)->count());
    }

    /**
     * Negative ship counts are refused and change nothing on the planet.
     */
    public function testNegativeShipCountsAreRefused(): void
    {
        $this->basicSetup();
        $this->assertNotNull($this->secondPlanetService);
        $target = $this->secondPlanetService->getPlanetCoordinates();
        $before = Planet::findOrFail($this->planetService->getPlanetId());

        $response = $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $target->galaxy,
            'system' => $target->system,
            'position' => $target->position,
            'type' => 1,
            'mission' => 3,
            'speed' => 10,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'am' . ObjectService::getUnitObjectByMachineName('small_cargo')->id => 5,
            'am' . ObjectService::getUnitObjectByMachineName('light_fighter')->id => -3,
            '_token' => csrf_token(),
        ]);

        $after = Planet::findOrFail($this->planetService->getPlanetId());
        $this->assertSame([5, 0], [$after->small_cargo, $after->light_fighter], 'ships changed');
        $this->assertLessThanOrEqual((float)$before->deuterium, (float)$after->deuterium, 'deuterium grew');
        $this->assertSame(0, FleetMission::where('user_id', $this->currentUserId)->count(), 'a fleet was sent');
        $response->assertJson(['success' => false]);
    }

    private function recall(FleetMission $mission): void
    {
        $this->post('/ajax/fleet/dispatch/recall-fleet', ['fleet_mission_id' => $mission->id, '_token' => csrf_token()]);
    }

    /**
     * A fleet on its way home cannot be recalled: it would land on the planet it visited.
     */
    public function testReturningFleetCannotBeRecalled(): void
    {
        $mission = $this->sendTransport();
        $this->travel(1)->minutes();
        $this->recall($mission);
        $return = FleetMission::where('parent_id', $mission->id)->sole();

        $this->recall($return);

        $this->assertSame(0, (int)$return->refresh()->canceled);
        $this->assertSame(0, FleetMission::where('parent_id', $return->id)->count());
    }

    /**
     * A holding fleet that was destroyed in a battle keeps its ship counts, but cannot be recalled to life.
     */
    public function testDestroyedHoldingFleetCannotBeRecalled(): void
    {
        $mission = $this->sendTransport();
        $now = (int)Date::now()->timestamp;
        FleetMission::where('id', $mission->id)->update([
            'mission_type' => 5,
            'time_departure' => $now - 600,
            'time_arrival' => $now + 3000,
            'time_holding' => 3600,
            'processed_hold' => 1,
            'processed' => 1,
        ]);

        $this->recall($mission);

        $this->assertSame(0, FleetMission::where('parent_id', $mission->id)->count());
    }

    /**
     * In the second a fleet arrives its mission can already be in progress: too late for a recall.
     */
    public function testFleetCannotBeRecalledInItsArrivalSecond(): void
    {
        $mission = $this->sendTransport();
        $this->travelTo(Date::createFromTimestamp($mission->time_arrival));

        resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()])->cancelMission($mission);

        $this->assertSame(0, (int)$mission->refresh()->canceled);
        $this->assertSame(0, FleetMission::where('parent_id', $mission->id)->count());
    }

    /**
     * Ships sent away while fleet missions are being processed do not reappear: inside a transaction a planet is only
     * read with a lock, which returns it as it is now and not as it was when the processing began.
     */
    public function testPlanetIsReadWithALockInsideATransaction(): void
    {
        $planetId = $this->planetService->getPlanetId();
        $reads = [];
        DB::listen(function (QueryExecuted $query) use (&$reads, $planetId): void {
            if (str_starts_with($query->sql, 'select * from `planets` where `id` = ?') && (int)$query->bindings[0] === $planetId) {
                $reads[] = str_ends_with($query->sql, 'for update');
            }
        });

        DB::transaction(function () use ($planetId): void {
            $this->planetService->update();
            resolve(PlanetServiceFactory::class)->make($planetId, true);
        });

        $this->assertNotEmpty($reads);
        $this->assertNotContains(false, $reads, 'The planet was read without a lock');
    }

    /**
     * @return array<string, array{int, array<string, int>}>
     */
    public static function fleetsWithoutShipsProvider(): array
    {
        return [
            'attack, nothing selected' => [1, []],
            'attack, zero cargo ships' => [1, ['am202' => 0]],
            'transport, zero cargo ships' => [3, ['am202' => 0]],
            'expedition, zero cargo ships' => [15, ['am202' => 0]],
            // Probes alone are no expedition; the empty entry does not change that.
            'expedition, probes and zero cargo ships' => [15, ['am202' => 0, 'am210' => 1]],
        ];
    }

    /**
     * A fleet needs at least one ship, whatever the request lists.
     *
     * @param array<string, int> $ships
     */
    #[DataProvider('fleetsWithoutShipsProvider')]
    public function testFleetWithoutShipsIsRefused(int $mission, array $ships): void
    {
        $this->basicSetup();
        $this->planetAddUnit('espionage_probe', 1);
        $this->playerSetResearchLevel('astrophysics', 1);
        $target = $this->createForeignPlanet()->getPlanetCoordinates();

        $response = $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $target->galaxy,
            'system' => $target->system,
            'position' => $mission === 15 ? 16 : $target->position,
            'type' => 1,
            'mission' => $mission,
            'speed' => 10,
            'holdingtime' => $mission === 15 ? 1 : 0,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            '_token' => csrf_token(),
            ...$ships,
        ]);

        $response->assertStatus(200)->assertJson(['success' => false]);
        $this->assertSame(0, FleetMission::where('user_id', $this->currentUserId)->count(), 'a fleet was sent');
    }

    /**
     * No other way of sending a fleet gets around it either.
     */
    public function testMissionCannotStartWithoutShips(): void
    {
        $this->basicSetup();
        $this->assertNotNull($this->secondPlanetService);
        $service = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $zero = new UnitCollection();
        $zero->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 0);

        foreach ([new UnitCollection(), $zero] as $units) {
            try {
                $service->createNewFromPlanet($this->planetService, $this->secondPlanetService->getPlanetCoordinates(), PlanetType::Planet, 3, $units, new Resources(0, 0, 0, 0), 10);
                $this->fail('A fleet without ships was sent.');
            } catch (Exception $e) {
                $this->assertSame(__('t_ingame.fleet.err_no_ships'), $e->getMessage());
            }
        }
        $this->assertSame(0, FleetMission::where('user_id', $this->currentUserId)->count());
    }
}
