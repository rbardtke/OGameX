<?php

namespace Tests\Feature\FleetDispatch;

use Illuminate\Support\Facades\Date;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Services\FleetMissionService;
use OGame\Services\PlanetService;
use Tests\FleetDispatchTestCase;

/**
 * Lifeform food as fleet cargo, like live's fourth "Load resources" row: loaded from the planet's food stock,
 * delivered by a Transport, and brought back when the fleet returns with it (recall).
 */
class FleetFoodCargoTest extends FleetDispatchTestCase
{
    protected int $missionType = 3;
    protected string $missionName = 'Transport';

    protected function basicSetup(): void
    {
        $this->planetService->addUnit('large_cargo', 10);
        $this->planetService->addResources(new Resources(0, 0, 100000, 0));
        $this->planetService->setLifeformPopulationAndFood(0.0, 5000.0);
    }

    public function testFleetPageHasTheFoodRow(): void
    {
        $this->basicSetup();
        $this->get('/fleet')->assertStatus(200)
            ->assertSee('id="food"', false)
            ->assertSee('var lifeformEnabled = true;', false)
            ->assertSee('var foodOnPlanet = 5000;', false);
    }

    public function testTransportDeliversFood(): void
    {
        $this->basicSetup();
        $target = $this->getNearbyForeignPlanet();
        $targetFoodBefore = (float)Planet::where('id', $target->getPlanetId())->value('lifeform_food');

        $mission = $this->send($target, 1200);
        $this->assertEqualsWithDelta(1200, (float)$mission->food, 0.01);
        $this->assertEqualsWithDelta(3800, (float)Planet::where('id', $this->planetService->getPlanetId())->value('lifeform_food'), 0.01);

        $this->travelTo(Date::createFromTimestamp($mission->time_arrival + 1));
        resolve(FleetMissionService::class)->updateMission($mission->refresh());

        $this->assertEqualsWithDelta($targetFoodBefore + 1200, (float)Planet::where('id', $target->getPlanetId())->value('lifeform_food'), 0.01);
        $return = FleetMission::where('parent_id', $mission->id)->firstOrFail();
        $this->assertEqualsWithDelta(0, (float)$return->food, 0.01);
    }

    public function testRecalledFleetBringsTheFoodBack(): void
    {
        $this->basicSetup();
        $target = $this->getNearbyForeignPlanet();
        $mission = $this->send($target, 2000);

        $this->travelTo(Date::createFromTimestamp($mission->time_departure + 10));
        resolve(FleetMissionService::class)->cancelMission($mission->refresh());
        $return = FleetMission::where('parent_id', $mission->id)->firstOrFail();
        $this->assertEqualsWithDelta(2000, (float)$return->food, 0.01);

        $this->travelTo(Date::createFromTimestamp($return->time_arrival + 1));
        resolve(FleetMissionService::class)->updateMission($return);
        $this->assertEqualsWithDelta(5000, (float)Planet::where('id', $this->planetService->getPlanetId())->value('lifeform_food'), 0.01);
    }

    public function testCannotLoadMoreFoodThanInStock(): void
    {
        $this->basicSetup();
        $target = $this->getNearbyForeignPlanet();
        $coordinates = $target->getPlanetCoordinates();
        $response = $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $coordinates->galaxy, 'system' => $coordinates->system, 'position' => $coordinates->position,
            'type' => PlanetType::Planet->value, 'mission' => 3, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0,
            'food' => 6000, 'holdingtime' => 0, 'speed' => 10, 'am203' => 10, '_token' => csrf_token(),
        ]);
        $this->assertFalse((bool)$response->json('success'));
        $this->assertSame(0, FleetMission::where('user_id', $this->currentUserId)->count());
        $this->assertEqualsWithDelta(5000, (float)Planet::where('id', $this->planetService->getPlanetId())->value('lifeform_food'), 0.01);
    }

    private function send(PlanetService $target, int $food): FleetMission
    {
        $coordinates = $target->getPlanetCoordinates();
        $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $coordinates->galaxy, 'system' => $coordinates->system, 'position' => $coordinates->position,
            'type' => PlanetType::Planet->value, 'mission' => 3, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0,
            'food' => $food, 'holdingtime' => 0, 'speed' => 10, 'am203' => 10, '_token' => csrf_token(),
        ])->assertJson(['success' => true]);

        return FleetMission::where('user_id', $this->currentUserId)->whereNull('parent_id')->latest('id')->firstOrFail();
    }

    protected function tearDown(): void
    {
        $this->travelTo(null);
        parent::tearDown();
    }
}
