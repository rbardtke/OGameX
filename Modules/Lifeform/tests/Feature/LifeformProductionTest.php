<?php

namespace Modules\Lifeform\Tests\Feature;

use Illuminate\Support\Facades\Date;
use Modules\Lifeform\Services\LifeformQueueService;
use Modules\Lifeform\Services\LifeformService;
use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\Models\BuildingQueue;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Services\BuildingQueueService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Lifeform production hooks: lifeform buildings (local) and lifeform research (empire-wide, each planet's levels
 * scaled by 1 + XP + tech boost) join the additive bonus sum on the truncated mine base. Economy speed 8.
 */
class LifeformProductionTest extends IsolatedAccountTestCase
{
    private LifeformService $lifeformService;

    protected function setUp(): void
    {
        parent::setUp();

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->lifeformService = resolve(LifeformService::class);
    }

    private function player(): PlayerService
    {
        return resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
    }

    private function second(): PlanetService
    {
        $this->assertNotNull($this->secondPlanetService);

        return $this->secondPlanetService;
    }

    private function planet(int $planetId): PlanetService
    {
        return $this->player()->planets->getById($planetId);
    }

    /**
     * Truncated base of metal mine 10 at economy speed 8 on the planet's position, and its basic income.
     *
     * @return array{float, float} [basic income, mine base]
     */
    private function metalBase(PlanetService $planet): array
    {
        $position = $planet->getPlanetCoordinates()->position;
        $positionBonus = $planet->getProductionForPositionBonuses($position)['metal'];

        return [floor(30 * 8 * $positionBonus), floor(30 * 10 * 1.1 ** 10 * 8 * $positionBonus)];
    }

    /**
     * Deuterium synthesizer 10 base at economy speed 8 and the planet's temperature (live formula).
     */
    private function deuteriumBase(PlanetService $planet): float
    {
        return floor(10 * 10 * 1.1 ** 10 * 8 * (1.36 - 0.004 * $planet->getPlanetTempAvg()));
    }

    private function setUpMines(PlanetService $planet): void
    {
        $planet->setObjectLevel(1, 10);
        $planet->setObjectLevel(3, 10);
        $planet->setObjectLevel(4, 25);
        $planet->setObjectLevel(22, 10);
        $planet->setObjectLevel(24, 10);
    }

    /**
     * Rock'tal Magma Forge 10 and Deuterium Synthesiser 4 (+2% per level each, live): +20% metal and +8% deuterium
     * on the planet's truncated mine base. Only the active species' buildings count, and only on their planet.
     */
    public function testLifeformBuildingsAddToTheMineBonusSum(): void
    {
        $this->setUpMines($this->planetService);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12106, 10);
        $this->planetService->setLifeformLevel(12110, 4);
        $this->planetService->update();

        $planet = $this->planet($this->planetService->getPlanetId());
        [$basic, $base] = $this->metalBase($planet);
        $this->assertEqualsWithDelta($basic + $base * 1.2, $planet->getMetalProductionPerHour(), 1e-6);

        $index = $planet->getObjectProductionIndex(ObjectService::getGameObjectsWithProductionByMachineName('metal_mine'), 0, true);
        $this->assertEqualsWithDelta($base * 0.2, $index->lifeform_buildings->metal->get(), 1e-6);
        $this->assertEqualsWithDelta(0.0, $index->lifeform_research->metal->get(), 1e-12);

        $deuterium = $planet->getObjectProductionIndex(ObjectService::getGameObjectsWithProductionByMachineName('deuterium_synthesizer'), 0, true);
        $this->assertEqualsWithDelta($this->deuteriumBase($planet) * 0.08, $deuterium->lifeform_buildings->deuterium->get(), 1e-6);

        // Another species is active: the Rock'tal buildings keep their levels but give nothing.
        $this->lifeformService->switchSpecies($planet, LifeformSpecies::Mechas);
        $planet = $this->planet($this->planetService->getPlanetId());
        $this->assertEqualsWithDelta($basic + $base, $planet->getMetalProductionPerHour(), 1e-6);
    }

    /**
     * Depth Sounding (metal +0.08% per level, live) at level 5 on two Rock'tal planets with Rock'tal XP 20:
     * 2 * 0.0008 * 5 * 1.02 = +0.816% metal on every planet of the player.
     */
    public function testLifeformResearchIsEmpireWideAndScaledByXp(): void
    {
        $this->setUpMines($this->planetService);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->second()->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12207, 5);
        $this->second()->setLifeformLevel(12207, 5);
        $this->lifeformService->setXpLevel($this->player(), LifeformSpecies::Rocktal, 20);

        $this->assertEqualsWithDelta(0.00816, $this->lifeformService->sumResearchEffect($this->player(), LifeformEffectType::MetalProduction), 1e-15);

        $planet = $this->planet($this->planetService->getPlanetId());
        [$basic, $base] = $this->metalBase($planet);
        $this->assertEqualsWithDelta($basic + $base * 1.00816, $planet->getMetalProductionPerHour(), 1e-6);
    }

    /**
     * A lifeform research level finishing on planet 2 changes the stored production of planet 1: planet 1 first
     * accrues until the research's end at its old rate, then runs at the new rate.
     */
    public function testFinishedResearchOnAnotherPlanetRecalculatesProduction(): void
    {
        $this->setUpMines($this->planetService);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->second()->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->second()->setLifeformLevel(12207, 4);
        $this->second()->addResources(new Resources(10000000, 10000000, 10000000, 0));
        $this->planetService->update();

        $planet = $this->planet($this->planetService->getPlanetId());
        [$basic, $base] = $this->metalBase($planet);
        $oldRate = $basic + $base * (1 + 0.0008 * 4);
        $this->assertEqualsWithDelta($oldRate, $planet->getMetalProductionPerHour(), 1e-6);
        $metalAtStart = $planet->metal()->get();
        $start = (int)$planet->getUpdatedAt()->timestamp;

        $queue = resolve(LifeformQueueService::class);
        $second = $this->planet($this->second()->getPlanetId());
        $queue->add($second, 12207);
        $item = $queue->getCurrentItem($second, LifeformQueueKind::Research);
        $this->assertNotNull($item);

        // Two hours after the research is done, planet 2 is updated (planet 1 is not touched).
        $this->travelTo(Date::createFromTimestamp($item->time_end + 7200));
        $this->planet($this->second()->getPlanetId())->update();

        $row = Planet::find($this->planetService->getPlanetId());
        $this->assertNotNull($row);
        $this->assertEqualsWithDelta($basic + $base * (1 + 0.0008 * 5), $row->metal_production, 1e-6);
        $this->assertSame($item->time_end, (int)$row->time_last_update);
        $this->assertEqualsWithDelta($metalAtStart + $oldRate * ($item->time_end - $start) / 3600, $row->metal, 1e-4);
    }

    /**
     * Switching species recalculates the planet's own stored production with the new species' research set:
     * Depth Sounding 10 of the Rock'tal set no longer counts once the planet is Mecha.
     */
    public function testSpeciesSwitchRecalculatesOwnPlanet(): void
    {
        $this->setUpMines($this->planetService);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12207, 10);
        $this->planetService->update();

        $planet = $this->planet($this->planetService->getPlanetId());
        [$basic, $base] = $this->metalBase($planet);
        $this->assertEqualsWithDelta($basic + $base * 1.008, $planet->getMetalProductionPerHour(), 1e-6);

        $this->lifeformService->switchSpecies($planet, LifeformSpecies::Mechas);

        $row = Planet::find($this->planetService->getPlanetId());
        $this->assertNotNull($row);
        $this->assertEqualsWithDelta($basic + $base, $row->metal_production, 1e-6);
    }

    /**
     * Setting XP recalculates the stored production of every planet at once.
     */
    public function testXpChangeRecalculatesStoredProduction(): void
    {
        $this->setUpMines($this->planetService);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12207, 10);
        $this->planetService->update();

        $this->lifeformService->setXpLevel($this->player(), LifeformSpecies::Rocktal, 50);

        $row = Planet::find($this->planetService->getPlanetId());
        $this->assertNotNull($row);
        [$basic, $base] = $this->metalBase($this->planet($this->planetService->getPlanetId()));
        $this->assertEqualsWithDelta($basic + $base * (1 + 0.0008 * 10 * 1.05), $row->metal_production, 1e-6);
    }

    /**
     * Picking another research into a slot changes production on every planet.
     */
    public function testSlotPickRecalculatesStoredProduction(): void
    {
        $this->setUpMines($this->planetService);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->second()->setLifeformSpecies(LifeformSpecies::Rocktal);
        // Automated Transport Lines (Mecha, slot 6, +0.06% per level, live) at level 10 on planet 2, not in a slot.
        $this->second()->setLifeformLevel(13206, 10);
        $this->planetService->update();

        $planet = $this->planet($this->planetService->getPlanetId());
        [$basic, $base] = $this->metalBase($planet);
        $this->assertEqualsWithDelta($basic + $base, $planet->getMetalProductionPerHour(), 1e-6);

        $this->lifeformService->placeResearch($this->planet($this->second()->getPlanetId()), 6, 13206);

        $row = Planet::find($this->planetService->getPlanetId());
        $this->assertNotNull($row);
        $this->assertEqualsWithDelta($basic + $base * 1.006, $row->metal_production, 1e-6);
    }

    /**
     * An empire-wide change counts a building that ended before it on a planet nobody opened since: its production from
     * its end on is not lost.
     */
    public function testEmpireWideChangeCountsBuildingsThatEndedOnOtherPlanets(): void
    {
        $this->setUpMines($this->planetService);
        $this->planetService->addResources(new Resources(100000, 100000, 0, 0));
        $this->planetService->update();
        resolve(BuildingQueueService::class)->add($this->planetService, 1);
        $planet = $this->planet($this->planetService->getPlanetId());
        $start = (int)$planet->getUpdatedAt()->timestamp;
        $metal = $planet->metal()->get();
        $oldRate = $planet->getMetalProductionPerHour();
        BuildingQueue::where('planet_id', $planet->getPlanetId())->update(['time_end' => $start + 3600]);

        // Three hours later a research ended on the other planet, and an hour after that the player opens that one.
        $second = $this->planet($this->second()->getPlanetId());
        $second->setLifeformSpecies(LifeformSpecies::Rocktal);
        $second->addResources(new Resources(10000000, 10000000, 10000000, 0));
        $queue = resolve(LifeformQueueService::class);
        $queue->add($second, 12207);
        $item = $queue->getCurrentItem($second, LifeformQueueKind::Research);
        $this->assertNotNull($item);
        $item->time_end = $start + 4 * 3600;
        $item->save();
        $this->travelTo(Date::createFromTimestamp($start + 5 * 3600));
        $this->planet($second->getPlanetId())->update();

        $row = Planet::find($planet->getPlanetId());
        $this->assertNotNull($row);
        $this->assertSame(11, (int)$row->metal_mine);
        $this->assertSame($start + 4 * 3600, (int)$row->time_last_update);
        $this->assertGreaterThan($oldRate, $row->metal_production);
        $this->assertEqualsWithDelta($metal + $oldRate + 3 * $row->metal_production, $row->metal, 1);
    }
}
