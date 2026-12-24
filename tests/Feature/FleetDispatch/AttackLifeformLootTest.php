<?php

namespace Tests\Feature\FleetDispatch;

use Illuminate\Support\Facades\Date;
use OGame\Enums\LifeformSpecies;
use OGame\Factories\GameMissionFactory;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameMissions\BattleEngine\Models\DefenderFleetResult;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\BattleReport;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Message;
use OGame\Models\Resources;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use ReflectionMethod;
use Tests\FleetDispatchTestCase;

/**
 * Lifeforms in attacks, like live: with "Plunder food" the attackers also take the loot share of the planet's food
 * (after metal, crystal and deuterium) and bring it home; a won attack costs the planet population, less the share
 * the Planetary Shield protects. The combat report shows both.
 */
class AttackLifeformLootTest extends FleetDispatchTestCase
{
    protected int $missionType = 1;
    protected string $missionName = 'Attack';

    protected function basicSetup(): void
    {
    }

    /**
     * A clean foreign Humans planet with 1,000 population, 5,000 food and a level 10 Planetary Shield (15%).
     */
    private function target(): PlanetService
    {
        $target = $this->createForeignPlanet();
        $target->setLifeformSpecies(LifeformSpecies::Humans);
        $target->setLifeformLevel(11101, 30); // Residential Sector: living space for the population
        $target->setLifeformLevel(11102, 30); // Biosphere Farm: food, so the population does not eat it all
        $target->setLifeformLevel(11112, 10);
        $target->setLifeformPopulationAndFood(1000.0, 5000.0);

        return $target;
    }

    private function attack(PlanetService $target, bool $lootFood, bool $retreatToo = false): FleetMission
    {
        $this->planetService->addUnit('large_cargo', 20);
        $this->planetService->addResources(new Resources(0, 0, 100000, 0));
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 20);
        $coordinates = $target->getPlanetCoordinates();
        $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $coordinates->galaxy, 'system' => $coordinates->system, 'position' => $coordinates->position,
            'type' => PlanetType::Planet->value, 'mission' => 1, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0,
            'holdingtime' => 0, 'speed' => 10, 'am203' => 20, 'lootFoodOnAttack' => $lootFood ? 1 : 0,
            'retreatAfterDefenderRetreat' => $retreatToo ? 1 : 0, '_token' => csrf_token(),
        ])->assertJson(['success' => true]);

        $mission = resolve(FleetMissionService::class)->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($mission === null) {
            $this->fail('No attack mission found.');
        }
        $this->assertSame($lootFood, (bool)$mission->loot_food);

        return $mission;
    }

    private function reload(PlanetService $planet): PlanetService
    {
        $reloaded = resolve(PlanetServiceFactory::class)->make($planet->getPlanetId(), true);
        if ($reloaded === null) {
            $this->fail('Planet not found.');
        }

        return $reloaded;
    }

    public function testAttackPlundersFoodAndKillsUnprotectedPopulation(): void
    {
        $this->basicSetup();
        $target = $this->target();
        $this->planetService->setLifeformPopulationAndFood($this->planetService->getLifeformPopulation(), 0.0);
        $mission = $this->attack($target, true);

        $this->travelTo(Date::createFromTimestamp($mission->time_arrival + 1));
        $this->get('/overview');

        $report = BattleReport::orderByDesc('id')->firstOrFail();
        $expectedFood = (int)($report->loot['food'] ?? 0);
        $lost = (int)($report->defender['population_lost'] ?? 0);
        $target = $this->reload($target);
        $foodBefore = (float)$target->getLifeformFood() + $expectedFood;
        $populationBefore = (float)$target->getLifeformPopulation() + $lost;

        // The loot share of the food the planet had at the fight.
        $this->assertGreaterThan(0, $expectedFood);
        $this->assertSame((int)floor($foodBefore * ($report->loot['percentage'] ?? 0) / 100), $expectedFood);
        // 10% of the 85% of the population the level 10 shield does not protect.
        $this->assertGreaterThan(0, $lost);
        $this->assertSame((int)floor($populationBefore * 0.85 * 0.10), $lost);

        $return = FleetMission::where('parent_id', $mission->id)->firstOrFail();
        $this->assertEqualsWithDelta($expectedFood, $return->food, 0.01);

        // The food goes into the origin planet's storage when the fleet is home.
        $this->travelTo(Date::createFromTimestamp($return->time_arrival + 1));
        $this->get('/overview');
        $this->assertGreaterThanOrEqual($expectedFood - 0.01, (float)$this->reload($this->planetService)->getLifeformFood());

        // The report shows the food loot and the population loss.
        $message = Message::where('user_id', $this->currentUserId)->where('battle_report_id', $report->id)->firstOrFail();
        $page = $this->get('/ajax/messages/' . $message->id);
        $page->assertSee('<div class="resourceIconSmall food"></div>', false);
        $page->assertSee('<div class="resourceIconSmall population"></div>', false);
    }

    public function testWithoutPlunderFoodNoFoodIsTaken(): void
    {
        $this->basicSetup();
        $target = $this->target();
        $mission = $this->attack($target, false);

        $this->travelTo(Date::createFromTimestamp($mission->time_arrival + 1));
        $this->get('/overview');

        $report = BattleReport::orderByDesc('id')->firstOrFail();
        $this->assertSame(0, ($report->loot['food'] ?? 0));
        $this->assertGreaterThan(0, ($report->defender['population_lost'] ?? 0), 'Population is lost either way');
    }

    public function testPlunderedFoodArrivesWhenTheReturnIsAlreadyDue(): void
    {
        $target = $this->target();
        $this->planetService->setLifeformPopulationAndFood($this->planetService->getLifeformPopulation(), 0.0);
        $mission = $this->attack($target, true);

        // Nobody opens a page until the fleet is home again.
        $this->travelTo(Date::createFromTimestamp($mission->time_arrival + ($mission->time_arrival - $mission->time_departure) + 60));
        $this->get('/overview');

        $food = (int)(BattleReport::orderByDesc('id')->firstOrFail()->loot['food'] ?? 0);
        $this->assertGreaterThan(0, $food);
        $this->assertSame(1, (int)FleetMission::where('parent_id', $mission->id)->sole()->processed);
        $this->assertGreaterThanOrEqual($food - 0.01, (float)$this->reload($this->planetService)->getLifeformFood());
    }

    public function testNothingIsPlunderedWhenBothSidesRetreat(): void
    {
        $target = $this->target();
        $target->addUnit('light_fighter', 1);
        $target->addResources(new Resources(0, 0, 100000, 0));
        $user = $target->getPlayer()?->getUser() ?? $this->fail('The target has no owner.');
        $user->tactical_retreat_ratio = 5;
        $user->time = (string)now()->timestamp;
        $user->save();
        $mission = $this->attack($target, true, true);

        $this->travelTo(Date::createFromTimestamp($mission->time_arrival + 1));
        $this->get('/overview');

        $report = BattleReport::orderByDesc('id')->firstOrFail();
        $this->assertSame('both', $report->general['tactical_retreat']['by'] ?? null);
        $this->assertSame(0, (int)($report->loot['food'] ?? 0));
        $this->assertSame(0, (int)($report->defender['population_lost'] ?? 0));
        $this->assertSame(0.0, (float)FleetMission::where('parent_id', $mission->id)->sole()->food);
    }

    public function testCarriedFoodTakesUpCargoSpace(): void
    {
        $target = $this->target();
        $target->addResources(new Resources(10000000, 0, 0, 0));
        $mission = $this->attack($target, true);
        $units = resolve(FleetMissionService::class)->getFleetUnits($mission);
        $capacity = $units->getTotalCargoCapacity($this->planetService->getPlayer() ?? $this->fail('No player.'));
        FleetMission::whereKey($mission->id)->update(['food' => $capacity - 1000]);

        $this->travelTo(Date::createFromTimestamp($mission->time_arrival + 1));
        $this->get('/overview');

        $return = FleetMission::where('parent_id', $mission->id)->sole();
        $this->assertEqualsWithDelta($capacity - 1000, $return->food, 0.01);
        $this->assertGreaterThan(0, $return->metal);
        $this->assertLessThanOrEqual($capacity, $return->metal + $return->crystal + $return->deuterium + $return->food);
    }

    public function testFoodOfLostShipsIsLost(): void
    {
        $mission = $this->attack($this->target(), false);
        $mission->food = 1000;
        $mission->save();
        $attack = GameMissionFactory::getMissionById(1, []);
        $survivors = new UnitCollection();
        $survivors->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 5);
        new ReflectionMethod($attack, 'startReturn')->invoke($attack, $mission, new Resources(0, 0, 0, 0), $survivors);
        $this->assertSame(250.0, (float)FleetMission::where('parent_id', $mission->id)->sole()->food);

        // A fleet that holds at a planet loses it in the same way.
        $result = new DefenderFleetResult($mission->id, $this->currentUserId, resolve(FleetMissionService::class)->getFleetUnits($mission));
        $result->unitsResult = $survivors;
        $result->completelyDestroyed = false;
        new ReflectionMethod($attack, 'applyHoldingFleetBattleResult')->invoke($attack, $result, $this->planetService);
        $this->assertSame(250.0, (float)$mission->refresh()->food);
    }
}
