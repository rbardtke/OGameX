<?php

namespace Tests\Feature\FleetDispatch;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\BattleReport;
use OGame\Models\DebrisField;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use Tests\FleetDispatchTestCase;

/**
 * Fleets of different players share debris fields, but no other lock. A fleet that changes a field works with the
 * field as it is now, not as it was when the processing of its mission began.
 */
class ConcurrentDebrisFieldTest extends FleetDispatchTestCase
{
    protected int $missionType = 3;

    protected string $missionName = 'Transport';

    protected function basicSetup(): void
    {
        $this->planetAddUnit('recycler', 5);
        $this->planetAddUnit('light_fighter', 100);
        $this->planetAddResources(new Resources(0, 0, 1000000, 0));
    }

    /**
     * The database as another request sees it. This test runs in a transaction that began before.
     */
    private function otherRequest(): Connection
    {
        config(['database.connections.other_request' => DB::connection()->getConfig()]);

        return DB::connection('other_request');
    }

    /**
     * Another request leaves debris at a coordinate and commits.
     */
    private function leaveDebris(Coordinate $coordinate, int $metal): void
    {
        $where = ['galaxy' => $coordinate->galaxy, 'system' => $coordinate->system, 'planet' => $coordinate->position];
        $this->otherRequest()->table('debris_fields')->updateOrInsert($where, ['metal' => $metal, 'crystal' => 0, 'deuterium' => 0]);
        // It is not part of this test's transaction: remove it after that one is rolled back.
        $this->beforeApplicationDestroyed(function () use ($where): void {
            $this->otherRequest()->table('debris_fields')->where($where)->delete();
            DB::disconnect('other_request');
        });
        $this->assertNull($this->field($coordinate)->first(), 'The transaction of this test sees the other one.');
    }

    /**
     * @return Builder<DebrisField>
     */
    private function field(Coordinate $coordinate): Builder
    {
        return DebrisField::where('galaxy', $coordinate->galaxy)->where('system', $coordinate->system)->where('planet', $coordinate->position);
    }

    private function send(PlanetService $target, string $ship, int $amount): FleetMission
    {
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName($ship), $amount);
        $this->dispatchFleet($target->getPlanetCoordinates(), $units, new Resources(0, 0, 0, 0), PlanetType::Planet);

        return FleetMission::where('user_id', $this->currentUserId)->whereNull('parent_id')->latest('id')->firstOrFail();
    }

    public function testRecyclersHarvestTheFieldAsItIsNow(): void
    {
        $this->basicSetup();
        $target = $this->createForeignPlanet();
        $mission = $this->send($target, 'recycler', 5);
        $mission->mission_type = 8;
        $mission->type_to = PlanetType::DebrisField->value;
        $mission->planet_id_to = null;
        $mission->save();
        $this->leaveDebris($target->getPlanetCoordinates(), 7000);

        $this->travelTo(Date::createFromTimestamp($mission->time_arrival + 1));
        resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()])->updateMission($mission);

        $this->assertSame(7000, (int)FleetMission::where('parent_id', $mission->id)->sole()->metal);
        $this->assertSame(0, (int)$this->field($target->getPlanetCoordinates())->sole()->metal);
    }

    public function testBattleDebrisIsAddedToTheFieldAsItIsNow(): void
    {
        $this->basicSetup();
        $this->missionType = 1;
        $target = $this->createForeignPlanet();
        $target->addUnit('light_fighter', 50);
        $mission = $this->send($target, 'light_fighter', 100);
        $this->leaveDebris($target->getPlanetCoordinates(), 7000);

        $this->travelTo(Date::createFromTimestamp($mission->time_arrival + 1));
        resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()])->updateMission($mission);

        $debris = (int)(BattleReport::latest('id')->firstOrFail()->debris['metal'] ?? 0);
        $this->assertGreaterThan(0, $debris);
        $this->assertSame(7000 + $debris, (int)$this->field($target->getPlanetCoordinates())->sole()->metal);
    }
}
