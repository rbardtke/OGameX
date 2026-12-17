<?php

namespace Tests\Feature\Lifeform;

use Illuminate\Support\Facades\Date;
use OGame\Enums\CharacterClass;
use OGame\Enums\LifeformSpecies;
use OGame\Enums\Officer;
use OGame\Factories\PlayerServiceFactory;
use OGame\Services\LifeformService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Lifeform time reductions (serverData): Megalith on Rock'tal buildings, research buildings and research-time techs
 * on lifeform research, ship-time buildings, research-time techs on normal research (multiplied after the
 * Technocrat + Discoverer cut) and on the Terraformer, Missile Silo and Alliance Depot. Each cut at most its own cap,
 * all together at most 99%.
 */
class LifeformTimeReductionTest extends IsolatedAccountTestCase
{
    private LifeformService $lifeformService;

    protected function setUp(): void
    {
        parent::setUp();

        resolve(SettingsService::class)->set('lifeforms_enabled', 1);

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->lifeformService = resolve(LifeformService::class);
    }

    private function player(): PlayerService
    {
        return resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
    }

    private function planet(): PlanetService
    {
        return $this->player()->planets->getById($this->planetService->getPlanetId());
    }

    /**
     * Live timer: Crystal Farm 80 at robotics 15, nanite 10, economy speed 10, Megalith 11 took 20h 15m 37s.
     * 80 * 40 * 1.21^80 / (16 * 1024) / 10 * 0.89 = 72937.4 s.
     */
    public function testMegalithLiveTimer(): void
    {
        resolve(SettingsService::class)->set('economy_speed', 10);
        $this->planetSetObjectLevel('robot_factory', 15);
        $this->planetSetObjectLevel('nano_factory', 10);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12108, 11);

        $this->assertSame(20 * 3600 + 15 * 60 + 37, $this->lifeformService->getBuildingConstructionTime($this->planetService, 12102, 80));
    }

    /**
     * The Megalith cut is capped at 50% (level 60 would give 60%): 81952.02 s * 0.5 = 40976 s.
     */
    public function testMegalithCap(): void
    {
        resolve(SettingsService::class)->set('economy_speed', 10);
        $this->planetSetObjectLevel('robot_factory', 15);
        $this->planetSetObjectLevel('nano_factory', 10);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12108, 60);

        $this->assertEqualsWithDelta(0.5, $this->lifeformService->getLifeformBuildingTimeReduction($this->planetService, 12102), 1e-15);
        $this->assertSame(40976, $this->lifeformService->getBuildingConstructionTime($this->planetService, 12102, 80));
        // Not on other species' buildings.
        $this->assertSame(0.0, $this->lifeformService->getLifeformBuildingTimeReduction($this->planetService, 13101));
    }

    /**
     * Rune Technologium 10 (-20%, not XP scaled) and Robot Assistants 20 picked on the Rock'tal planet with Rock'tal
     * XP 50 (0.002 * 20 * 1.05 = -4.2%): Depth Sounding 10 at speed 8, 86161.56 s * (1 - 0.242) = 65310 s.
     */
    public function testLifeformResearchTime(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12103, 10);
        $this->planetService->setLifeformLevel(11217, 20);
        $this->lifeformService->placeResearch($this->planetService, 17, 11217);
        $this->lifeformService->setXpLevel($this->player(), LifeformSpecies::Rocktal, 50);

        $planet = $this->planet();
        $this->assertEqualsWithDelta(0.242, $this->lifeformService->getLifeformResearchTimeReduction($planet, 12207), 1e-15);
        $this->assertSame(65310, $this->lifeformService->getResearchTime($planet, 12207, 10));
    }

    /**
     * Plasma 8 (768,000 metal + crystal) at research lab 10, speed 8: 31418.18 s. Technocrat 25% and Discoverer 25%
     * add up (-50%); Improved Stellarator 10 (-3%) and Robot Assistants 20 (-4%) then multiply: 31418.18 * 0.5 *
     * 0.93 = 14609 s (multiplying all three cuts would give 13509 s).
     */
    public function testNormalResearchTimeAfterTechnocratAndDiscoverer(): void
    {
        $this->planetSetObjectLevel('research_lab', 10);
        $this->playerSetResearchLevel('plasma_technology', 7);
        $player = $this->player();
        $player->setOfficerUntil(Officer::TECHNOCRAT, Date::now()->addDays(7));
        $player->getUser()->character_class = CharacterClass::DISCOVERER->value;
        $player->getUser()->save();

        $this->assertSame(15709, (int)$this->planet()->getTechnologyResearchTime('plasma_technology'));

        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12209, 10);
        $this->planetService->setLifeformLevel(11217, 20);
        $this->lifeformService->placeResearch($this->planetService, 17, 11217);

        $planet = $this->planet();
        $this->assertEqualsWithDelta(0.07, $this->lifeformService->getResearchTimeReduction($planet->getPlayer() ?? $this->player(), 122), 1e-15);
        $this->assertSame(14609, (int)$planet->getTechnologyResearchTime('plasma_technology'));
        // Energy technology only gets the general techs (-4%).
        $this->assertEqualsWithDelta(0.04, $this->lifeformService->getResearchTimeReduction($this->player(), 113), 1e-15);
    }

    /**
     * Automatised Assembly Centre 10: -20% on ships, not on defence. Light fighter (structure 4000) at shipyard 10,
     * speed 8: 65.45 s -> 52 s.
     */
    public function testShipTimeBuildings(): void
    {
        $this->planetSetObjectLevel('shipyard', 10);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->planetService->setLifeformLevel(13106, 10);

        $planet = $this->planet();
        $this->assertSame(52, $planet->getUnitConstructionTime('light_fighter'));
        // Rocket launcher (structure 2000): 32.7 s, no cut.
        $this->assertSame(32, $planet->getUnitConstructionTime('rocket_launcher'));
    }

    /**
     * Ship Manufacturing Hall 50 would give 75%: capped at 70%. Light fighter 65.45 s * 0.3 = 19 s.
     */
    public function testShipManufacturingHallCap(): void
    {
        $this->planetSetObjectLevel('shipyard', 10);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Kaelesh);
        $this->planetService->setLifeformLevel(14111, 50);

        $this->assertEqualsWithDelta(0.7, $this->lifeformService->getShipTimeReduction($this->planetService), 1e-15);
        $this->assertSame(19, $this->planet()->getUnitConstructionTime('light_fighter'));
    }

    /**
     * High-Performance Terraformer 10 and Plasma Terraformer 10 (Human research, 0.2% per level each): -4% on the
     * Terraformer. Level 1 (50,000 crystal) at robotics 10, speed 8: 233.77 s -> 224 s. Other buildings: no cut.
     */
    public function testTerraformerTime(): void
    {
        $this->planetSetObjectLevel('robot_factory', 10);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Humans);
        $this->planetService->setLifeformLevel(11207, 10);
        $this->planetService->setLifeformLevel(11212, 10);

        $planet = $this->planet();
        $this->assertSame(224, $planet->getBuildingConstructionTime('terraformer'));
        $this->assertSame(0.0, $this->lifeformService->getBuildingTimeReduction($this->player(), 1));
    }
}
