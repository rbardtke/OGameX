<?php

namespace Tests\Feature\FleetDispatch;

use Illuminate\Support\Facades\Date;
use OGame\Factories\PlanetServiceFactory;
use OGame\Models\BattleReport;
use OGame\Models\EspionageReport;
use OGame\Models\FleetMission;
use OGame\Models\FleetUnion;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Services\PlanetService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\MoonTestCase;

/**
 * What happens to fleets when their moon is abandoned, alone or together with its planet (issues #1639 and #1640).
 */
class DestroyedMoonFleetTest extends MoonTestCase
{
    /**
     * One-way flight time of the fleets in these tests, and the holding time of ACS defend fleets, in seconds.
     */
    private const int FLIGHT = 600;
    private const int HOLD = 3600;

    /**
     * Fly from the main planet.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->switchToFirstPlanet();
    }

    private function secondPlanet(): PlanetService
    {
        return $this->secondPlanetService ?? $this->fail('Second planet service is not initialized.');
    }

    /**
     * A moon of another player who has a second planet, so the moon's planet can be abandoned too. There are ships,
     * defense and resources on the moon.
     */
    private function createForeignMoonWithColony(): PlanetService
    {
        $moon = $this->createForeignMoon();
        $moon->addUnit('light_fighter', 10);
        $moon->addUnit('rocket_launcher', 20);
        $moon->addResources(new Resources(5000, 5000, 5000, 0));
        $owner = $moon->getPlayer() ?? $this->fail('The moon has no owner.');
        $this->createPlanetAtSafeCoordinate($owner->getId());
        $owner->load($owner->getId());

        return $moon;
    }

    /**
     * Abandon a moon alone, or its planet and with it the moon.
     */
    private function abandon(PlanetService $moon, bool $withPlanet): void
    {
        ($withPlanet ? $moon->planet() : $moon)->markAsDestroyed();

        $this->assertGreaterThan(0, (int)Planet::findOrFail($moon->getPlanetId())->destroyed, 'The moon was not abandoned');
        $planet = $this->planetOf($moon);
        $this->assertSame($withPlanet, (int)$planet->destroyed > 0, 'Wrong state of the planet');
    }

    /**
     * The database row of the planet a moon belongs to.
     */
    private function planetOf(PlanetService $moon): Planet
    {
        $coordinates = $moon->getPlanetCoordinates();

        return Planet::where('galaxy', $coordinates->galaxy)
            ->where('system', $coordinates->system)
            ->where('planet', $coordinates->position)
            ->where('planet_type', 1)
            ->sole();
    }

    /**
     * Store a fleet of the test user that departs now.
     *
     * @param array<string, int|float|null> $attributes
     */
    private function createMission(int $type, PlanetService $from, PlanetService $to, array $attributes = []): FleetMission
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
            'time_arrival' => $now + self::FLIGHT,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'deuterium_consumption' => 0,
            'processed' => 0,
            'canceled' => 0,
            ...$attributes,
        ]);
    }

    /**
     * Assert where a fleet is flying to.
     */
    private function assertFliesTo(PlanetService $target, FleetMission $mission): void
    {
        $mission->refresh();
        $coordinates = $target->getPlanetCoordinates();
        $this->assertSame(
            [$target->getPlanetId(), $target->getPlanetType()->value, $coordinates->galaxy, $coordinates->system, $coordinates->position],
            [$mission->planet_id_to, $mission->type_to, $mission->galaxy_to, $mission->system_to, $mission->position_to],
            'Wrong target (planet id, type, coordinates)'
        );
    }

    /**
     * Assert that a fleet turned around at the moment it arrived, and flies home as it came.
     *
     * @param array<string, int> $load Ships and cargo by column.
     */
    private function assertTurnedAround(FleetMission $mission, PlanetService $home, array $load): FleetMission
    {
        $arrival = $mission->time_departure + self::FLIGHT;
        $mission->refresh();
        $this->assertSame(1, (int)$mission->processed, 'The mission was not processed');

        $return = FleetMission::where('parent_id', $mission->id)->sole();
        $this->assertSame([$arrival, $arrival + self::FLIGHT], [$return->time_departure, $return->time_arrival], 'Wrong times of the way home');
        foreach ($load as $column => $amount) {
            $this->assertSame($amount, (int)$return->{$column}, "Wrong $column on the way home");
        }
        $this->assertFliesTo($home, $return);

        return $return;
    }

    /**
     * Everything that would show that something happened at the moon: reports, messages, and what is stationed there.
     *
     * @return array<string, int|float>
     */
    private function traces(PlanetService $moon): array
    {
        $row = Planet::findOrFail($moon->getPlanetId());

        return [
            'battle reports' => BattleReport::count(),
            'espionage reports' => EspionageReport::count(),
            'messages' => Message::whereIn('user_id', [$this->currentUserId, $row->user_id])->count(),
            'light fighters' => (int)$row->light_fighter,
            'rocket launchers' => (int)$row->rocket_launcher,
            'metal' => (float)$row->metal,
            'crystal' => (float)$row->crystal,
            'deuterium' => (float)$row->deuterium,
        ];
    }

    /**
     * @return array<string, array{int, array<string, int>}>
     */
    public static function foreignFleetProvider(): array
    {
        return [
            'attack' => [1, ['light_fighter' => 50, 'metal' => 100]],
            'transport' => [3, ['small_cargo' => 5, 'metal' => 3000, 'crystal' => 2000, 'deuterium' => 1000]],
            'espionage' => [6, ['espionage_probe' => 4]],
            'moon destruction' => [9, ['deathstar' => 10, 'metal' => 100]],
        ];
    }

    /**
     * The moon is abandoned with its planet: another player's fleet still flies there, does nothing and brings
     * everything home.
     *
     * @param array<string, int> $load
     */
    #[DataProvider('foreignFleetProvider')]
    public function testForeignFleetTurnsAroundWhenMoonAndPlanetAreAbandoned(int $type, array $load): void
    {
        $moon = $this->createForeignMoonWithColony();
        $mission = $this->createMission($type, $this->planetService, $moon, $load);

        $this->travel(60)->seconds();
        $this->abandon($moon, true);
        $this->assertFliesTo($moon, $mission);
        $traces = $this->traces($moon);

        $this->travel(self::FLIGHT - 60 + 1)->seconds();
        $this->get('/overview')->assertStatus(200);
        $return = $this->assertTurnedAround($mission, $this->planetService, $load);
        $this->assertSame($traces, $this->traces($moon), 'Something happened at the destroyed moon');

        $home = Planet::findOrFail($this->planetService->getPlanetId());
        $this->travel(self::FLIGHT)->seconds();
        $this->get('/overview')->assertStatus(200);
        $this->assertSame(1, (int)$return->refresh()->processed, 'The fleet did not land');
        $homeAfter = Planet::findOrFail($home->id);
        foreach ($load as $column => $amount) {
            // Resources are also produced meanwhile.
            in_array($column, ['metal', 'crystal', 'deuterium'], true)
                ? $this->assertGreaterThanOrEqual((float)$home->{$column} + $amount, (float)$homeAfter->{$column}, "$column did not come home")
                : $this->assertSame((int)$home->{$column} + $amount, (int)$homeAfter->{$column}, "$column did not come home");
        }
    }

    /**
     * Only the moon is abandoned: another player's fleet flies on to the planet and carries out its mission there.
     *
     * @param array<string, int> $load
     */
    #[DataProvider('foreignFleetProvider')]
    public function testForeignFleetFliesToThePlanetWhenOnlyTheMoonIsAbandoned(int $type, array $load): void
    {
        $moon = $this->createForeignMoonWithColony();
        $planet = $moon->planet();
        $mission = $this->createMission($type, $this->planetService, $moon, $load);
        $metal = (float)Planet::findOrFail($planet->getPlanetId())->metal;

        $this->travel(60)->seconds();
        $this->abandon($moon, false);
        $this->assertFliesTo($planet, $mission);
        $traces = $this->traces($moon);

        $this->travel(self::FLIGHT - 60 + 1)->seconds();
        $this->get('/overview')->assertStatus(200);

        $this->assertSame(1, (int)$mission->refresh()->processed, 'The mission was not processed');
        $after = $this->traces($moon);
        match ($type) {
            1 => $this->assertSame($traces['battle reports'] + 1, $after['battle reports'], 'There was no battle at the planet'),
            3 => $this->assertGreaterThanOrEqual($metal + 3000, (float)Planet::findOrFail($planet->getPlanetId())->metal, 'The transport did not unload at the planet'),
            6 => $this->assertSame($traces['espionage reports'] + 1, $after['espionage reports'], 'The planet was not spied on'),
            // There is no moon to destroy at the planet.
            default => $this->assertSame($load['deathstar'], (int)FleetMission::where('parent_id', $mission->id)->sole()->deathstar),
        };
        foreach (['light fighters', 'rocket launchers', 'metal'] as $key) {
            $this->assertSame($traces[$key], $after[$key], "The $key on the abandoned moon changed");
        }
    }

    /**
     * An ACS attack on an abandoned moon goes on against its planet, and more fleets can still join.
     */
    public function testAcsAttackFliesToThePlanetWhenOnlyTheMoonIsAbandoned(): void
    {
        $moon = $this->createForeignMoonWithColony();
        $planet = $moon->planet();
        $union = $this->createUnion($moon);
        $initiator = $this->createMission(2, $this->planetService, $moon, ['union_id' => $union->id, 'union_slot' => 1, 'light_fighter' => 50]);
        $joined = $this->createMission(2, $this->secondPlanet(), $moon, ['union_id' => $union->id, 'union_slot' => 2, 'cruiser' => 30]);
        $reports = BattleReport::count();

        $this->travel(60)->seconds();
        $this->abandon($moon, false);
        $this->assertFliesTo($planet, $initiator);
        $this->assertFliesTo($planet, $joined);
        $this->assertSame($planet->getPlanetType()->value, (int)$union->refresh()->planet_type_to, 'The union still targets the moon');

        $this->travel(self::FLIGHT - 60 + 1)->seconds();
        $this->get('/overview')->assertStatus(200);
        $this->assertSame([1, 1], [(int)$initiator->refresh()->processed, (int)$joined->refresh()->processed]);
        $this->assertSame($reports + 1, BattleReport::count(), 'There was no battle at the planet');
    }

    /**
     * An ACS attack union against a moon.
     */
    private function createUnion(PlanetService $moon): FleetUnion
    {
        $coordinates = $moon->getPlanetCoordinates();

        return FleetUnion::forceCreate([
            'user_id' => $this->currentUserId,
            'galaxy_to' => $coordinates->galaxy,
            'system_to' => $coordinates->system,
            'position_to' => $coordinates->position,
            'planet_type_to' => $moon->getPlanetType()->value,
            'time_arrival' => (int)Date::now()->timestamp + self::FLIGHT,
            'max_fleets' => 16,
            'max_players' => 5,
        ]);
    }

    /**
     * The fleets of an ACS attack all fly home on their own, and the union is gone.
     */
    public function testAcsAttackTurnsAroundAtDestroyedMoon(): void
    {
        $moon = $this->createForeignMoonWithColony();
        $union = $this->createUnion($moon);
        $initiator = $this->createMission(2, $this->planetService, $moon, ['union_id' => $union->id, 'union_slot' => 1, 'light_fighter' => 50]);
        $joined = $this->createMission(2, $this->secondPlanet(), $moon, ['union_id' => $union->id, 'union_slot' => 2, 'cruiser' => 30]);

        $this->travel(60)->seconds();
        $this->abandon($moon, true);
        $traces = $this->traces($moon);

        $this->travel(self::FLIGHT - 60 + 1)->seconds();
        $this->get('/overview')->assertStatus(200);
        $this->assertTurnedAround($initiator, $this->planetService, ['light_fighter' => 50, 'cruiser' => 0]);
        $this->assertTurnedAround($joined, $this->secondPlanet(), ['light_fighter' => 0, 'cruiser' => 30]);
        $this->assertSame($traces, $this->traces($moon), 'Something happened at the destroyed moon');
        $this->assertNull(FleetUnion::find($union->id), 'The union still exists');
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function abandonProvider(): array
    {
        return ['moon abandoned alone' => [false], 'abandoned with the planet' => [true]];
    }

    /**
     * Missiles on their way to a moon that is abandoned with its planet are gone and hit nothing.
     */
    public function testMissilesToDestroyedMoonAreLost(): void
    {
        $moon = $this->createForeignMoonWithColony();
        $mission = $this->createMission(10, $this->planetService, $moon, ['interplanetary_missile' => 10]);

        $this->travel(60)->seconds();
        $this->abandon($moon, true);
        $traces = $this->traces($moon);

        $this->travel(self::FLIGHT - 60 + 1)->seconds();
        $this->get('/overview')->assertStatus(200);
        $this->assertSame(1, (int)$mission->refresh()->processed, 'The missiles were not processed');
        $this->assertSame(0, FleetMission::where('parent_id', $mission->id)->count(), 'The missiles fly back');
        $this->assertSame($traces, $this->traces($moon), 'The missiles hit something');
        $this->assertSame(0, (int)Planet::findOrFail($this->planetService->getPlanetId())->interplanetary_missile, 'The missiles are back home');
    }

    /**
     * Missiles on their way to a moon that is abandoned alone hit the planet.
     */
    public function testMissilesHitThePlanetWhenOnlyTheMoonIsAbandoned(): void
    {
        $moon = $this->createForeignMoonWithColony();
        $planet = $moon->planet();
        $planet->addUnit('rocket_launcher', 20);
        $mission = $this->createMission(10, $this->planetService, $moon, ['interplanetary_missile' => 10]);

        $this->travel(60)->seconds();
        $this->abandon($moon, false);
        $this->assertFliesTo($planet, $mission);

        $this->travel(self::FLIGHT - 60 + 1)->seconds();
        $this->get('/overview')->assertStatus(200);
        $this->assertSame(1, (int)$mission->refresh()->processed, 'The missiles were not processed');
        $this->assertLessThan(20, (int)Planet::findOrFail($planet->getPlanetId())->rocket_launcher, 'The missiles hit nothing');
    }

    /**
     * A fleet that reached the moon before it was destroyed is handled as if the moon were still there, even when
     * nobody opened a page in between.
     */
    #[DataProvider('abandonProvider')]
    public function testFleetThatArrivedBeforeTheMoonWasDestroyedIsProcessedNormally(bool $withPlanet): void
    {
        $moon = $this->createForeignMoonWithColony();
        $transport = $this->createMission(3, $this->planetService, $moon, ['small_cargo' => 5, 'metal' => 3000]);
        $attack = $this->createMission(1, $this->planetService, $moon, ['light_fighter' => 50, 'time_arrival' => $transport->time_arrival + 1]);
        $metal = (float)Planet::findOrFail($moon->getPlanetId())->metal;
        $reports = BattleReport::count();

        $this->travel(self::FLIGHT + 10)->seconds();
        $this->abandon($moon, $withPlanet);
        $this->travel(10)->seconds();
        $this->get('/overview')->assertStatus(200);

        $this->assertSame(1, (int)$transport->refresh()->processed, 'The transport was not processed');
        $this->assertSame(0, (int)FleetMission::where('parent_id', $transport->id)->sole()->metal, 'The transport did not unload');
        $this->assertSame(1, (int)$attack->refresh()->processed, 'The attack was not processed');
        $this->assertSame($reports + 1, BattleReport::count(), 'There was no battle');
        $this->assertLessThanOrEqual($metal + 3000, (float)Planet::findOrFail($moon->getPlanetId())->metal, 'The cargo arrived more than once');
    }

    /**
     * @return array<string, array{int}>
     */
    public static function defendRequestProvider(): array
    {
        return ['page opened at arrival' => [1], 'page opened after the holding time' => [self::HOLD + 1]];
    }

    /**
     * An ACS defend fleet does not hold at a moon that is gone together with its planet: it turns around on arrival,
     * also when that is only noticed later.
     */
    #[DataProvider('defendRequestProvider')]
    public function testAcsDefendDoesNotHoldAtDestroyedMoon(int $secondsAfterArrival): void
    {
        $moon = $this->createForeignMoonWithColony();
        $arrival = (int)Date::now()->timestamp + self::FLIGHT;
        $mission = $this->createMission(5, $this->planetService, $moon, [
            'time_arrival' => $arrival + self::HOLD,
            'time_holding' => self::HOLD,
            'light_fighter' => 50,
            'deuterium' => 700,
        ]);

        $this->travel(60)->seconds();
        $this->abandon($moon, true);
        $this->assertFliesTo($moon, $mission);
        $owner = Planet::findOrFail($moon->getPlanetId())->user_id;
        $messages = Message::where('user_id', $owner)->count();
        $ownMessages = Message::where('user_id', $this->currentUserId)->count();

        $this->travel(self::FLIGHT - 60 + $secondsAfterArrival)->seconds();
        $this->get('/overview')->assertStatus(200);
        $return = $this->assertTurnedAround($mission, $this->planetService, ['light_fighter' => 50, 'deuterium' => 700]);
        $this->assertSame(0, (int)$mission->processed_hold, 'The fleet counts as holding');
        $this->assertSame($messages, Message::where('user_id', $owner)->count(), 'The host got a message');

        // Only the message about the landing, if the fleet is home already.
        $isHome = $secondsAfterArrival > self::FLIGHT;
        $this->assertSame($isHome, (bool)$return->processed);
        $this->assertSame($ownMessages + ($isHome ? 1 : 0), Message::where('user_id', $this->currentUserId)->count(), 'Messages to the sender');
    }

    /**
     * When only the moon is abandoned, an ACS defend fleet goes to the planet and holds there as usual.
     */
    public function testAcsDefendGoesToThePlanetWhenOnlyTheMoonIsAbandoned(): void
    {
        $moon = $this->createForeignMoonWithColony();
        $planet = $moon->planet();
        $arrival = (int)Date::now()->timestamp + self::FLIGHT;
        $mission = $this->createMission(5, $this->planetService, $moon, [
            'time_arrival' => $arrival + self::HOLD,
            'time_holding' => self::HOLD,
            'light_fighter' => 50,
        ]);

        $this->travel(60)->seconds();
        $this->abandon($moon, false);
        $this->assertFliesTo($planet, $mission);

        $this->travel(self::FLIGHT - 60 + 1)->seconds();
        $this->get('/overview')->assertStatus(200);
        $mission->refresh();
        $this->assertSame([0, 1], [(int)$mission->processed, (int)$mission->processed_hold], 'The fleet does not hold at the planet');

        $this->travel(self::HOLD)->seconds();
        $this->get('/overview')->assertStatus(200);
        $return = FleetMission::where('parent_id', $mission->id)->sole();
        $this->assertSame([$arrival + self::HOLD, 50], [$return->time_departure, (int)$return->light_fighter]);
    }

    /**
     * When only the moon is abandoned, the owner's fleets to it, back to it and from it use the planet from then on.
     */
    public function testOwnFleetsUseThePlanetWhenOnlyTheMoonIsAbandoned(): void
    {
        $moon = $this->moonService;
        $colony = $this->secondPlanet();
        $deployment = $this->createMission(4, $colony, $moon, ['light_fighter' => 3]);
        $deploymentFromPlanet = $this->createMission(4, $this->planetService, $moon, ['cruiser' => 4]);
        $transport = $this->createMission(3, $colony, $moon, ['small_cargo' => 5, 'metal' => 1_000_000]);
        $outbound = $this->createMission(3, $moon, $colony, ['processed' => 1]);
        $returning = $this->createMission(3, $colony, $moon, ['parent_id' => $outbound->id, 'large_cargo' => 7]);
        $fromMoon = $this->createMission(3, $moon, $colony, ['recycler' => 2]);
        $metal = (float)Planet::findOrFail($this->planetService->getPlanetId())->metal;

        $this->travel(60)->seconds();
        $this->abandon($moon, false);
        foreach ([$deployment, $deploymentFromPlanet, $transport, $returning] as $mission) {
            $this->assertFliesTo($this->planetService, $mission);
        }
        $this->assertFliesTo($colony, $fromMoon);
        $this->assertSame([$this->planetService->getPlanetId(), 1], [$fromMoon->planet_id_from, $fromMoon->type_from]);

        $this->travel(self::FLIGHT - 60 + 1)->seconds();
        $this->get('/overview')->assertStatus(200);
        $this->assertSame(1, (int)$deployment->refresh()->processed, 'The deployment was not processed');
        $home = Planet::findOrFail($this->planetService->getPlanetId());
        $this->assertSame([3, 4, 7], [(int)$home->light_fighter, (int)$home->cruiser, (int)$home->large_cargo], 'The fleets did not land on the planet');
        $this->assertGreaterThanOrEqual($metal + 1_000_000, (float)$home->metal, 'The transport did not unload on the planet');
        $this->assertFliesTo($colony, FleetMission::where('parent_id', $transport->id)->sole());

        $this->travel(self::FLIGHT)->seconds();
        $this->get('/overview')->assertStatus(200);
        $this->assertSame(2, (int)Planet::findOrFail($home->id)->recycler, 'The fleet from the moon did not come home to the planet');
    }

    /**
     * When the planet goes with the moon, a fleet returning to the moon lands on another planet of its owner.
     */
    public function testReturningFleetLandsOnAnotherPlanetWhenMoonAndPlanetAreAbandoned(): void
    {
        $moon = $this->moonService;
        $colony = $this->secondPlanet();
        $foreignPlanet = $this->createForeignPlanet();
        $outbound = $this->createMission(3, $moon, $foreignPlanet, ['processed' => 1]);
        $returning = $this->createMission(3, $foreignPlanet, $moon, ['parent_id' => $outbound->id, 'large_cargo' => 7, 'metal' => 1_000_000]);
        $metal = (float)Planet::findOrFail($colony->getPlanetId())->metal;

        $this->travel(60)->seconds();
        $this->abandon($moon, true);
        $this->assertFliesTo($colony, $returning);

        $this->travel(self::FLIGHT - 60 + 1)->seconds();
        $this->get('/overview')->assertStatus(200);
        $row = Planet::findOrFail($colony->getPlanetId());
        $this->assertSame(7, (int)$row->large_cargo, 'The fleet did not land on the other planet');
        $this->assertGreaterThanOrEqual($metal + 1_000_000, (float)$row->metal, 'The cargo did not arrive on the other planet');
        $this->assertSame(0, (int)Planet::findOrFail($moon->getPlanetId())->large_cargo, 'The fleet landed on the destroyed moon');
    }

    /**
     * When the planet goes with the moon, the owner's own fleets to the moon turn around on arrival, a deployment too.
     */
    public function testOwnFleetsTurnAroundWhenMoonAndPlanetAreAbandoned(): void
    {
        $moon = $this->moonService;
        $colony = $this->secondPlanet();
        $deployment = $this->createMission(4, $colony, $moon, ['light_fighter' => 3, 'crystal' => 40]);
        $transport = $this->createMission(3, $colony, $moon, ['small_cargo' => 5, 'metal' => 3000]);

        $this->travel(60)->seconds();
        $this->abandon($moon, true);
        $this->assertFliesTo($moon, $deployment);
        $this->assertFliesTo($moon, $transport);
        $traces = $this->traces($moon);

        $this->travel(self::FLIGHT - 60 + 1)->seconds();
        $this->get('/overview')->assertStatus(200);
        $this->assertTurnedAround($deployment, $colony, ['light_fighter' => 3, 'crystal' => 40]);
        $this->assertTurnedAround($transport, $colony, ['small_cargo' => 5, 'metal' => 3000]);
        $this->assertSame($traces, $this->traces($moon), 'Something happened at the destroyed moon');

        $this->travel(self::FLIGHT)->seconds();
        $this->get('/overview')->assertStatus(200);
        $row = Planet::findOrFail($colony->getPlanetId());
        $this->assertSame([3, 5], [(int)$row->light_fighter, (int)$row->small_cargo], 'The fleets did not come home');
    }

    /**
     * A moon still finds its planet after the planet was destroyed (it stays in the galaxy until the daily purge).
     */
    public function testMoonFindsItsDestroyedPlanet(): void
    {
        $this->assertTrue($this->moonService->hasPlanet());
        $this->assertSame($this->planetService->getPlanetId(), $this->moonService->planet()->getPlanetId());
        $this->assertFalse($this->planetService->hasPlanet(), 'A planet has no planet');

        $this->abandon($this->moonService, true);
        $factory = resolve(PlanetServiceFactory::class);
        $factory->flush();
        $moon = $factory->make($this->moonService->getPlanetId(), true) ?? $this->fail('Moon not found.');

        $this->assertTrue($moon->hasPlanet(), 'The destroyed planet was not found');
        $this->assertSame($this->planetService->getPlanetId(), $moon->planet()->getPlanetId());
        $this->assertTrue($moon->planet()->isDestroyed());
    }

    /**
     * A fleet on its way back to a planet that is abandoned lands on the main planet.
     */
    public function testReturningFleetLandsOnTheMainPlanetWhenItsPlanetIsAbandoned(): void
    {
        $foreign = $this->createForeignMoon()->planet();
        $parent = $this->createMission(3, $this->secondPlanet(), $foreign, ['processed' => 1, 'small_cargo' => 7]);
        $return = $this->createMission(3, $foreign, $this->secondPlanet(), ['parent_id' => $parent->id, 'small_cargo' => 7]);

        $this->secondPlanet()->markAsDestroyed();
        $this->assertFliesTo($this->planetService, $return);
        $before = (int)Planet::findOrFail($this->planetService->getPlanetId())->small_cargo;

        $this->travel(self::FLIGHT + 1)->seconds();
        $this->get('/overview')->assertOk();

        $this->assertSame(1, (int)$return->refresh()->processed);
        $this->assertSame($before + 7, (int)Planet::findOrFail($this->planetService->getPlanetId())->small_cargo);
    }

    /**
     * A Deployment cannot stay on an abandoned planet, the ships would be deleted with it.
     */
    public function testDeploymentTurnsAroundAtAnAbandonedPlanet(): void
    {
        $mission = $this->createMission(4, $this->planetService, $this->secondPlanet(), ['small_cargo' => 7]);
        $this->secondPlanet()->markAsDestroyed();

        $this->travel(self::FLIGHT + 1)->seconds();
        $this->get('/overview')->assertOk();

        $this->assertSame(1, (int)$mission->refresh()->processed);
        $return = FleetMission::where('parent_id', $mission->id)->sole();
        $this->assertSame(7, (int)$return->small_cargo);
        $this->assertFliesTo($this->planetService, $return);
    }

    /**
     * Mission types that need their target planet.
     *
     * @return array<string, array{0: int}>
     */
    public static function purgedTargetProvider(): array
    {
        return ['Transport' => [3], 'Deployment' => [4], 'ACS defend' => [5]];
    }

    /**
     * The target was deleted for good after the fleet arrived and before anyone opened a page: the fleet returns.
     */
    #[DataProvider('purgedTargetProvider')]
    public function testFleetReturnsWhenItsTargetIsPurged(int $type): void
    {
        $mission = $this->createMission($type, $this->planetService, $this->createForeignMoon(), [
            'planet_id_to' => null,
            'small_cargo' => 7,
            'metal' => 500,
            ...($type === 5 ? ['time_arrival' => (int)Date::now()->timestamp + self::FLIGHT + self::HOLD, 'time_holding' => self::HOLD, 'processed_hold' => 0] : []),
        ]);

        $this->travel(self::FLIGHT + 1)->seconds();
        $this->get('/overview')->assertOk();

        $this->assertSame(1, (int)$mission->refresh()->processed);
        $return = FleetMission::where('parent_id', $mission->id)->sole();
        $this->assertSame([7, 500], [(int)$return->small_cargo, (int)$return->metal]);
    }

    /**
     * A return trip whose planet was deleted for good lands on the main planet, whoever's request processes it.
     */
    public function testReturningFleetWithoutAPlanetLandsOnTheMainPlanet(): void
    {
        $parent = $this->createMission(3, $this->secondPlanet(), $this->planetService, ['processed' => 1]);
        $return = $this->createMission(3, $this->secondPlanet(), $this->planetService, ['parent_id' => $parent->id, 'planet_id_to' => null, 'small_cargo' => 7]);
        $before = (int)Planet::findOrFail($this->planetService->getPlanetId())->small_cargo;

        $this->travel(self::FLIGHT + 1)->seconds();
        $this->get('/overview')->assertOk();

        $this->assertSame(1, (int)$return->refresh()->processed);
        $this->assertSame($before + 7, (int)Planet::findOrFail($this->planetService->getPlanetId())->small_cargo);
    }
}
