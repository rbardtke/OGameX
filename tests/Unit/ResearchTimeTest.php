<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Date;
use OGame\Enums\CharacterClass;
use OGame\Services\SettingsService;
use Tests\UnitTestCase;

/**
 * Research time rounding and research time cuts.
 */
class ResearchTimeTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlanetService();

        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);
        $settingsService->set('research_speed', 1);

        $this->createAndSetUserTechModel([
            'computer_technology' => 0,
            'intergalactic_research_network' => 0,
        ]);
        $this->createAndSetPlanetModel([
            'research_lab' => 6,
        ]);
    }

    protected function tearDown(): void
    {
        $this->playerService->getUser()->character_class = null;
        $this->playerService->getUser()->officer_technocrat_until = null;
        parent::tearDown();
    }

    /**
     * Computer technology 1 (400 crystal + 600 deuterium) with research lab 6 at speed 1:
     * 400 * 3600 / (1000 * 7) = 205.714 s -> 205 s.
     */
    public function testResearchTimeWithoutCuts(): void
    {
        $this->playerService->getUser()->character_class = CharacterClass::COLLECTOR->value;

        $this->assertEquals(205, $this->planetService->getTechnologyResearchTime('computer_technology'));
    }

    /**
     * Discoverer -25%, floored once: floor(205.714 * 0.75) = floor(154.29) = 154
     * (flooring twice would give floor(205 * 0.75) = 153).
     */
    public function testDiscovererResearchTimeFlooredOnce(): void
    {
        $this->playerService->getUser()->character_class = CharacterClass::DISCOVERER->value;

        $this->assertEquals(154, $this->planetService->getTechnologyResearchTime('computer_technology'));
    }

    /**
     * Technocrat -25%: floor(205.714 * 0.75) = 154.
     */
    public function testTechnocratResearchTime(): void
    {
        $this->playerService->getUser()->character_class = CharacterClass::COLLECTOR->value;
        $this->playerService->getUser()->officer_technocrat_until = Date::now()->addDay();

        $this->assertEquals(154, $this->planetService->getTechnologyResearchTime('computer_technology'));
    }

    /**
     * Discoverer and Technocrat cuts add up to -50%: floor(205.714 * 0.5) = 102.
     */
    public function testDiscovererAndTechnocratCutsAdd(): void
    {
        $this->playerService->getUser()->character_class = CharacterClass::DISCOVERER->value;
        $this->playerService->getUser()->officer_technocrat_until = Date::now()->addDay();

        $this->assertEquals(102, $this->planetService->getTechnologyResearchTime('computer_technology'));
    }

    /**
     * An expired Technocrat no longer cuts research time.
     */
    public function testExpiredTechnocratHasNoEffect(): void
    {
        $this->playerService->getUser()->character_class = CharacterClass::COLLECTOR->value;
        $this->playerService->getUser()->officer_technocrat_until = Date::now()->subSecond();

        $this->assertEquals(205, $this->planetService->getTechnologyResearchTime('computer_technology'));
    }
}
