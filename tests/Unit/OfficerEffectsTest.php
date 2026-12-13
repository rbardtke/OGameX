<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Date;
use OGame\Enums\CharacterClass;
use OGame\Enums\Officer;
use OGame\Services\SettingsService;
use Tests\UnitTestCase;

/**
 * Effects of officers on production, energy and expedition slots.
 */
class OfficerEffectsTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlanetService();

        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);
        $settingsService->set('bonus_expedition_slots', 0);

        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
            'energy_technology' => 0,
            'astrophysics' => 4,
        ]);
        $this->playerService->getUser()->character_class = CharacterClass::COLLECTOR->value;
    }

    protected function tearDown(): void
    {
        $user = $this->playerService->getUser();
        $user->character_class = null;
        foreach (Officer::cases() as $officer) {
            $user->{$officer->expiryColumn()} = null;
        }
        parent::tearDown();
    }

    /**
     * @param array<Officer> $officers
     */
    private function hire(array $officers): void
    {
        foreach ($officers as $officer) {
            $this->playerService->getUser()->{$officer->expiryColumn()} = Date::now()->addDay();
        }
    }

    /**
     * Astrophysics 4 gives floor(sqrt(4)) = 2 expedition slots; the Admiral adds 1 (wiki).
     */
    public function testAdmiralAddsOneExpeditionSlot(): void
    {
        $this->playerService->getUser()->character_class = CharacterClass::GENERAL->value;
        $this->assertEquals(2, $this->playerService->getExpeditionSlotsMax());

        $this->hire([Officer::ADMIRAL]);
        $this->assertEquals(3, $this->playerService->getExpeditionSlotsMax());

        // Discoverer +2 on top.
        $this->playerService->getUser()->character_class = CharacterClass::DISCOVERER->value;
        $this->assertEquals(5, $this->playerService->getExpeditionSlotsMax());
    }

    /**
     * Geologist +10% on the truncated mine base (metal mine 10 at position 8, speed 1, Collector +25%):
     * base 1050; 1050 * (1 + 0.25 + 0.10) = 1417.5; plus basic income 40 = 1457.5.
     */
    public function testGeologistAddsTenPercentMineProduction(): void
    {
        $this->hire([Officer::GEOLOGIST]);
        $this->createAndSetPlanetModel([
            'planet' => 8,
            'metal_mine' => 10,
            'metal_mine_percent' => 10,
            'solar_plant' => 20,
            'solar_plant_percent' => 10,
        ]);

        $this->assertEqualsWithDelta(1457.5, $this->planetService->getMetalProductionPerHour(), 0.000001);
    }

    /**
     * Commanding Staff (all five officers): mines +10% Geologist +2% Staff, energy +10% Engineer +2% Staff,
     * with the Collector's +25% mines and +10% energy.
     * Metal: 40 + 1050 * (1 + 0.25 + 0.10 + 0.02) = 1478.5.
     * Energy: solar 20 floor(20 * 20 * 1.1^20) = floor(2690.99998) = 2690; floor(2690 * (1 + 0.10 + 0.02 + 0.10)) = floor(3281.8) = 3281.
     */
    public function testCommandingStaffBonuses(): void
    {
        $this->hire(Officer::cases());
        $this->createAndSetPlanetModel([
            'planet' => 8,
            'metal_mine' => 10,
            'metal_mine_percent' => 10,
            'solar_plant' => 20,
            'solar_plant_percent' => 10,
        ]);

        $this->assertEqualsWithDelta(1478.5, $this->planetService->getMetalProductionPerHour(), 0.000001);
        $this->assertEquals(3281, $this->planetService->energyProduction()->get());
    }
}
