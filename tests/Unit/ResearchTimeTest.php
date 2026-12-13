<?php

namespace Tests\Unit;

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
}
