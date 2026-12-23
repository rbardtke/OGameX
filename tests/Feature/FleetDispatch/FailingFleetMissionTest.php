<?php

namespace Tests\Feature\FleetDispatch;

use Error;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Exceptions;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameMissions\TransportMission;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\FleetMissionService;
use OGame\Services\MessageService;
use OGame\Services\PlanetService;
use OGame\Services\SettingsService;
use RuntimeException;
use Tests\MoonTestCase;
use Throwable;

/**
 * An arrived fleet mission that cannot be processed (issue #1641): the player can still play, nothing of the mission is
 * half applied, and the fleets that arrived after it wait until it works again.
 */
class FailingFleetMissionTest extends MoonTestCase
{
    /**
     * The mission that fails, and what it fails with. No mission fails while the ID is null.
     */
    private int|null $brokenMissionId = null;

    private Throwable $failure;

    /**
     * Let the broken mission do all its work (planet, messages, return trip) and fail only then.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->switchToFirstPlanet();

        $this->failure = new RuntimeException('Broken mission');
        $this->app->bind(function (Application $app, array $parameters): TransportMission {
            $mission = new class (
                $parameters['fleetMissionService'] ?? $app->make(FleetMissionService::class),
                $parameters['messageService'] ?? $app->make(MessageService::class),
                $app->make(PlanetServiceFactory::class),
                $app->make(PlayerServiceFactory::class),
                $app->make(SettingsService::class),
            ) extends TransportMission {
                public int|null $brokenMissionId = null;

                public Throwable|null $failure = null;

                protected function processArrival(FleetMission $mission): void
                {
                    parent::processArrival($mission);
                    $this->failIfBroken($mission);
                }

                protected function processReturn(FleetMission $mission): void
                {
                    parent::processReturn($mission);
                    $this->failIfBroken($mission);
                }

                private function failIfBroken(FleetMission $mission): void
                {
                    if ($mission->id === $this->brokenMissionId && $this->failure !== null) {
                        throw $this->failure;
                    }
                }
            };
            $mission->brokenMissionId = $this->brokenMissionId;
            $mission->failure = $this->failure;

            return $mission;
        });
    }

    /**
     * Store a fleet of the test user that arrives $arrivesIn seconds from now.
     *
     * @param array<string, int|float|null> $attributes
     */
    private function createMission(int $type, PlanetService $from, PlanetService $to, int $arrivesIn, array $attributes = []): FleetMission
    {
        $now = (int)Date::now()->timestamp;
        $origin = $from->getPlanetCoordinates();
        $target = $to->getPlanetCoordinates();

        return FleetMission::forceCreate([
            'user_id' => $this->currentUserId,
            'mission_type' => $type,
            'planet_id_from' => $from->getPlanetId(),
            'galaxy_from' => $origin->galaxy,
            'system_from' => $origin->system,
            'position_from' => $origin->position,
            'type_from' => $from->getPlanetType()->value,
            'planet_id_to' => $to->getPlanetId(),
            'galaxy_to' => $target->galaxy,
            'system_to' => $target->system,
            'position_to' => $target->position,
            'type_to' => $to->getPlanetType()->value,
            'time_departure' => $now,
            'time_arrival' => $now + $arrivesIn,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'deuterium_consumption' => 0,
            'processed' => 0,
            'canceled' => 0,
            ...$attributes,
        ]);
    }

    private function secondPlanet(): PlanetService
    {
        return $this->secondPlanetService ?? $this->fail('Second planet service is not initialized.');
    }

    /**
     * What the database says about the ships on the test user's main planet.
     *
     * @return array{small_cargo: int, light_fighter: int, heavy_fighter: int}
     */
    private function shipsAtHome(): array
    {
        $row = Planet::findOrFail($this->planetService->getPlanetId());

        return [
            'small_cargo' => (int)$row->small_cargo,
            'light_fighter' => (int)$row->light_fighter,
            'heavy_fighter' => (int)$row->heavy_fighter,
        ];
    }

    private function isProcessed(FleetMission $mission): bool
    {
        return (bool)FleetMission::findOrFail($mission->id)->processed;
    }

    /**
     * Fleets that arrived before the broken one are processed, the broken one and everything after it wait without a
     * trace, however often the player opens a page. Once the mission works, all of them arrive exactly once.
     */
    public function testPlayerCanPlayAndLaterFleetsWaitForTheBrokenOne(): void
    {
        $outbound = $this->createMission(3, $this->planetService, $this->secondPlanet(), 0, ['processed' => 1, 'small_cargo' => 7]);
        $broken = $this->createMission(3, $this->secondPlanet(), $this->planetService, 200, ['parent_id' => $outbound->id, 'small_cargo' => 7]);
        $later = $this->createMission(4, $this->secondPlanet(), $this->planetService, 300, ['light_fighter' => 3]);
        // Sent last, arrives first.
        $earlier = $this->createMission(4, $this->secondPlanet(), $this->planetService, 100, ['heavy_fighter' => 2]);
        $this->brokenMissionId = $broken->id;
        $messages = Message::where('user_id', $this->currentUserId)->count();

        $this->travel(301)->seconds();
        foreach (['first', 'second'] as $request) {
            $this->get('/overview')->assertStatus(200);

            $this->assertTrue($this->isProcessed($earlier), "The fleet before the broken one was not processed ($request request)");
            $this->assertFalse($this->isProcessed($broken), "The broken mission counts as processed ($request request)");
            $this->assertFalse($this->isProcessed($later), "The fleet after the broken one did not wait ($request request)");
            $this->assertSame(
                ['small_cargo' => 0, 'light_fighter' => 0, 'heavy_fighter' => 2],
                $this->shipsAtHome(),
                "Ships after the $request request"
            );
            $this->assertSame($messages + 1, Message::where('user_id', $this->currentUserId)->count(), "Messages after the $request request");
        }

        $this->brokenMissionId = null;
        foreach (['first', 'second'] as $request) {
            $this->get('/overview')->assertStatus(200);

            $this->assertTrue($this->isProcessed($broken) && $this->isProcessed($later), 'The waiting fleets were not processed after the repair');
            $this->assertSame(
                ['small_cargo' => 7, 'light_fighter' => 3, 'heavy_fighter' => 2],
                $this->shipsAtHome(),
                "Ships after the $request request since the repair"
            );
            $this->assertSame($messages + 3, Message::where('user_id', $this->currentUserId)->count(), "Messages after the $request request since the repair");
        }
    }

    /**
     * A failed delivery to another player leaves nothing on the planet, neither in the database nor in the loaded
     * planet that later code would save. PHP errors count as failures too, and the receiver can play as well.
     */
    public function testFailedDeliveryToAnotherPlayerLeavesNothingBehind(): void
    {
        $target = $this->createForeignPlanet();
        $targetId = $target->getPlanetId();
        $receiver = User::findOrFail(Planet::findOrFail($targetId)->user_id);
        $sender = User::findOrFail($this->currentUserId);
        $transport = $this->createMission(3, $this->planetService, $target, 100, ['small_cargo' => 5, 'metal' => 1_000_000]);
        $this->brokenMissionId = $transport->id;
        $this->failure = new Error('Broken mission');
        $metal = (float)Planet::findOrFail($targetId)->metal;
        $messages = Message::where('user_id', $receiver->id)->count();

        $this->travel(101)->seconds();
        foreach (['first', 'second'] as $request) {
            $this->get('/overview')->assertStatus(200);

            $this->assertFalse($this->isProcessed($transport), "Processed after the $request request");
            $this->assertSame(0, FleetMission::where('parent_id', $transport->id)->count(), "Return trip after the $request request");
            $this->assertSame($messages, Message::where('user_id', $receiver->id)->count(), "Message to the receiver after the $request request");
            $this->assertSame($metal, (float)Planet::findOrFail($targetId)->metal, "Metal in the database after the $request request");
            $loaded = resolve(PlanetServiceFactory::class)->make($targetId);
            $this->assertNotNull($loaded);
            $this->assertSame($metal, $loaded->metal()->get(), "Metal on the loaded planet after the $request request");
        }

        // The receiver's own planet produces, so only the size of the delivery tells.
        $this->actingAs($receiver)->get('/overview')->assertStatus(200);
        $this->assertFalse($this->isProcessed($transport), 'Processed after the request of the receiver');
        $this->assertLessThan($metal + 500_000, (float)Planet::findOrFail($targetId)->metal, 'Delivered after the request of the receiver');

        $this->brokenMissionId = null;
        $this->actingAs($sender)->get('/overview')->assertStatus(200);
        $this->assertTrue($this->isProcessed($transport), 'Not processed after the repair');
        $delivered = (float)Planet::findOrFail($targetId)->metal;
        $this->assertGreaterThanOrEqual($metal + 1_000_000, $delivered, 'Not delivered after the repair');
        $this->assertLessThan($metal + 1_500_000, $delivered, 'Delivered more than once');
        $this->assertSame(5, (int)FleetMission::where('parent_id', $transport->id)->sole()->small_cargo);
    }

    /**
     * A mission row that is really corrupt (its origin is gone) behaves the same, until its data is repaired.
     */
    public function testCorruptMissionRowWaitsForItsRepair(): void
    {
        $corrupt = $this->createMission(3, $this->secondPlanet(), $this->planetService, 100, ['small_cargo' => 5, 'planet_id_from' => null]);
        $later = $this->createMission(4, $this->secondPlanet(), $this->planetService, 200, ['light_fighter' => 3]);

        $this->travel(201)->seconds();
        $this->get('/overview')->assertStatus(200);
        $this->assertFalse($this->isProcessed($corrupt), 'The corrupt mission counts as processed');
        $this->assertFalse($this->isProcessed($later), 'The fleet after the corrupt one did not wait');

        FleetMission::where('id', $corrupt->id)->update(['planet_id_from' => $this->secondPlanet()->getPlanetId()]);
        $this->get('/overview')->assertStatus(200);
        $this->assertTrue($this->isProcessed($corrupt), 'The repaired mission was not processed');
        $this->assertTrue($this->isProcessed($later), 'The fleet after the repaired one was not processed');
        $this->assertSame(3, $this->shipsAtHome()['light_fighter']);
    }

    /**
     * The failure is logged once in ten minutes, not on every page the player opens.
     */
    public function testFailureIsReportedOnceInTenMinutes(): void
    {
        Exceptions::fake();
        $broken = $this->createMission(3, $this->planetService, $this->secondPlanet(), 100, ['small_cargo' => 5]);
        $this->brokenMissionId = $broken->id;

        $this->travel(101)->seconds();
        $this->get('/overview')->assertStatus(200);
        $this->get('/overview')->assertStatus(200);
        Exceptions::assertReportedCount(1);
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getPrevious() === $this->failure
            && str_contains($e->getMessage(), (string)$broken->id));

        $this->travel(601)->seconds();
        $this->get('/overview')->assertStatus(200);
        Exceptions::assertReportedCount(2);
    }

    /**
     * Arrived missions come in the order things happened: by arrival, plus the holding time unless the arrival time
     * already includes it (ACS Defend), then by ID.
     */
    public function testArrivedMissionsAreInArrivalOrder(): void
    {
        $home = $this->planetService;
        $expedition = $this->createMission(15, $home, $this->secondPlanet(), 100, ['time_holding' => 300, 'planet_id_to' => null, 'type_to' => PlanetType::DeepSpace->value]);
        $defend = $this->createMission(5, $home, $this->secondPlanet(), 350, ['time_holding' => 300]);
        $sameSecond = $this->createMission(4, $home, $this->secondPlanet(), 350);
        $first = $this->createMission(4, $home, $this->secondPlanet(), 200);
        $notArrived = $this->createMission(4, $home, $this->secondPlanet(), 500);

        $this->travel(400)->seconds();
        $arrived = resolve(FleetMissionService::class, ['player' => $home->getPlayer()])->getArrivedMissionsByPlanetIds([$home->getPlanetId()]);

        $this->assertSame([$first->id, $defend->id, $sameSecond->id, $expedition->id], $arrived->pluck('id')->all());
        $this->assertNotContains($notArrived->id, $arrived->pluck('id')->all());
    }
}
