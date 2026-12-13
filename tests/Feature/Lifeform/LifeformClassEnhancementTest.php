<?php

namespace Tests\Feature\Lifeform;

use Illuminate\Support\Facades\Date;
use OGame\Enums\CharacterClass;
use OGame\Enums\LifeformSpecies;
use OGame\Enums\Officer;
use OGame\Factories\PlayerServiceFactory;
use OGame\Services\CharacterClassService;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Class enhancement (lifeform slot-18 research, 0.2% per level, XP and tech boost scaled): every bonus of the
 * player's own class is multiplied by (1 + enhancement). Kaelesh Discoverer Enhancement live; Rock'tal Collector
 * Enhancement 3rd-party; the crawler limit part unverified.
 */
class LifeformClassEnhancementTest extends IsolatedAccountTestCase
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

    private function setClass(CharacterClass $class): void
    {
        $user = $this->player()->getUser();
        $user->character_class = $class->value;
        $user->save();
    }

    /**
     * Rock'tal Collector Enhancement 50: +10%. Collector mine bonus 25% * 1.1 = 27.5%; energy 10% * 1.1 = 11%:
     * solar plant 20 floor(2690 * 1.11) = 2985.
     */
    public function testCollectorMineAndEnergyBonus(): void
    {
        $this->setClass(CharacterClass::COLLECTOR);
        $this->planetSetObjectLevel('metal_mine', 10);
        $this->planetSetObjectLevel('solar_plant', 20);
        $this->planetSetObjectLevel('metal_store', 10);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12218, 50);

        $this->assertEqualsWithDelta(0.1, $this->lifeformService->getClassEnhancement($this->player()), 1e-15);
        $this->assertEqualsWithDelta(1.1, $this->lifeformService->getClassBonusFactor($this->player()), 1e-15);

        $planet = $this->planet();
        $planet->update();
        $planet = $this->planet();
        $position = $planet->getPlanetCoordinates()->position;
        $positionBonus = $planet->getProductionForPositionBonuses($position)['metal'];
        $basic = floor(30 * 8 * $positionBonus);
        $base = floor(30 * 10 * 1.1 ** 10 * 8 * $positionBonus);

        $this->assertEqualsWithDelta($basic + $base * 1.275, $planet->getMetalProductionPerHour(), 1e-6);
        $this->assertSame(2985.0, $planet->energyProduction()->get());
    }

    /**
     * The enhancement only scales the player's own class: a General gets nothing from the Collector Enhancement.
     */
    public function testOnlyTheOwnClassIsEnhanced(): void
    {
        $this->setClass(CharacterClass::GENERAL);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12218, 50);

        $this->assertSame(0.0, $this->lifeformService->getClassEnhancement($this->player()));
    }

    /**
     * Collector with Geologist, mines 10/10/10 and enhancement +10%: 30 * 8 * (1 + 10% * 1.1) = 266.4 -> 266 usable
     * crawlers (264 without the enhancement, 240 without the Geologist); crawler bonus factor 1 + 50% * 1.1 = 1.55.
     */
    public function testCrawlerLimitAndBonus(): void
    {
        $this->setClass(CharacterClass::COLLECTOR);
        $this->planetSetObjectLevel('metal_mine', 10);
        $this->planetSetObjectLevel('crystal_mine', 10);
        $this->planetSetObjectLevel('deuterium_synthesizer', 10);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12218, 50);

        $metalMine = ObjectService::getGameObjectsWithProductionByMachineName('metal_mine');
        $metalMine->production->planetService = $this->planet();
        $metalMine->production->playerService = $this->player();
        $metalMine->production->characterClassService = resolve(CharacterClassService::class);
        $this->assertSame(240, $metalMine->production->getMaxUsableCrawlers());

        $player = $this->player();
        $player->setOfficerUntil(Officer::GEOLOGIST, Date::now()->addDays(7));
        $metalMine->production->planetService = $this->planet();
        $metalMine->production->playerService = $this->player();
        $this->assertSame(266, $metalMine->production->getMaxUsableCrawlers());

        $characterClassService = resolve(CharacterClassService::class);
        $user = $this->player()->getUser();
        $this->assertEqualsWithDelta(264.0, 30 * $characterClassService->getCrawlersPerMineLevel($user, true), 1e-9);
        $this->assertEqualsWithDelta(1.55, $characterClassService->getCrawlerBonusMultiplier($user, 0.1), 1e-15);
    }

    /**
     * Kaelesh Discoverer Enhancement 125 on one planet with Kaelesh XP 0: +25%. Research time cut 25% * 1.25 =
     * 31.25%: plasma 8 at research lab 10, speed 8, 31418.18 s -> 21600 s. Expedition slots trunc(2 * 1.25) = 2;
     * at level 250 (+50%) exactly 3. Expedition factor (1 + 0.5) * speed * 1.25.
     */
    public function testDiscovererResearchTimeExpeditionSlotsAndFactor(): void
    {
        $this->setClass(CharacterClass::DISCOVERER);
        $this->planetSetObjectLevel('research_lab', 10);
        $this->playerSetResearchLevel('plasma_technology', 7);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Kaelesh);
        $this->planetService->setLifeformLevel(14218, 125);

        $player = $this->player();
        $this->assertEqualsWithDelta(0.25, $this->lifeformService->getClassEnhancement($player), 1e-15);
        $this->assertSame(21600, (int)$this->planet()->getTechnologyResearchTime('plasma_technology'));

        $characterClassService = resolve(CharacterClassService::class);
        $slotsBefore = $player->getExpeditionSlotsMax();
        $this->assertSame(2, $characterClassService->getExpeditionSlotsBonus($player->getUser(), 0.25));
        $this->assertEqualsWithDelta(1.5 * 8 * 1.25, $characterClassService->getExpeditionResourceMultiplier($player->getUser(), 8, 0.25), 1e-12);

        $this->planetService->setLifeformLevel(14218, 250);
        $player = $this->player();
        $this->assertSame($slotsBefore + 1, $player->getExpeditionSlotsMax());
        $this->assertSame(3, $characterClassService->getExpeditionSlotsBonus($player->getUser(), 0.5));
    }
}
