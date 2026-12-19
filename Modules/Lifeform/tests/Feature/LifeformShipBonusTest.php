<?php

namespace Modules\Lifeform\Tests\Feature;

use Modules\Lifeform\Services\LifeformService;
use OGame\Contracts\Lifeforms;
use OGame\Enums\CharacterClass;
use OGame\Enums\LifeformSpecies;
use OGame\Factories\PlayerServiceFactory;
use OGame\Services\NullLifeforms;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Lifeform ship bonuses (live OGame): per-ship research percent of the base value, added next to the research and
 * class extras and floored once (speed rounded); lifeform fuel cut up to 30% (Efficiency Module and Heat Recovery
 * together, assumed), added to the General's cut, together at most 90%.
 */
class LifeformShipBonusTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $settings = resolve(SettingsService::class);
        $settings->set('lifeform_population_required', 0);
        $settings->set('general_fuel_consumption_reduction', '0.5');
    }

    private function player(): PlayerService
    {
        return resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
    }

    private function setClass(CharacterClass|null $class): void
    {
        $user = $this->player()->getUser();
        $user->character_class = $class?->value;
        $user->save();
    }

    private function stat(string $machineName, string $property): int
    {
        return ObjectService::getUnitObjectByMachineName($machineName)->properties->{$property}->calculate($this->player())->totalValue;
    }

    /**
     * Light Fighter Mk II 10 (Humans, XP 0): +3% weapon, shield, armour, speed and cargo of the Light Fighter.
     * Weapons 18: 50 + 90 + 1.5 = 141.5 -> 141 (140 without). Armour 18: 4,000 + 7,200 + 120 = 11,320. Shielding 0:
     * 10 + 0.3 -> 10. Combustion Drive 6: 12,500 + 7,500 + 375 = 20,375. Cargo 50 + 1.5 -> 51.
     */
    public function test_light_fighter_stats_with_light_fighter_mk_ii(): void
    {
        $this->playerSetResearchLevel('weapon_technology', 18);
        $this->playerSetResearchLevel('armor_technology', 18);
        $this->playerSetResearchLevel('combustion_drive', 6);
        $this->assertSame(140, $this->stat('light_fighter', 'attack'));

        $this->planetService->setLifeformSpecies(LifeformSpecies::Humans);
        $this->planetService->setLifeformLevel(11209, 10);

        $this->assertSame(141, $this->stat('light_fighter', 'attack'));
        $this->assertSame(11320, $this->stat('light_fighter', 'structural_integrity'));
        $this->assertSame(10, $this->stat('light_fighter', 'shield'));
        $this->assertSame(20375, $this->stat('light_fighter', 'speed'));
        $this->assertSame(51, $this->stat('light_fighter', 'capacity'));

        // Other ships and defences are not affected.
        $this->assertSame(420, $this->stat('heavy_fighter', 'attack'));
        $this->assertSame(224, $this->stat('rocket_launcher', 'attack'));
    }

    /**
     * XP scales the research: Light Fighter Mk II 13 at Humans XP 20 is 0.3% * 13 * 1.02 = 3.978%. Weapons 18:
     * 50 + 90 + 1.989 = 141.989 -> 141; armour 18: 4,000 + 7,200 + 159.12 -> 11,359. With lifeforms off: none.
     */
    public function test_xp_scaled_bonus_is_floored(): void
    {
        $this->playerSetResearchLevel('weapon_technology', 18);
        $this->playerSetResearchLevel('armor_technology', 18);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Humans);
        $this->planetService->setLifeformLevel(11209, 13);
        resolve(LifeformService::class)->setXpLevel($this->player(), LifeformSpecies::Humans, 20);

        $this->assertSame(141, $this->stat('light_fighter', 'attack'));
        $this->assertSame(11359, $this->stat('light_fighter', 'structural_integrity'));

        // The Lifeform module disabled: core's NullLifeforms.
        $this->app->bind(Lifeforms::class, NullLifeforms::class);
        $this->assertSame(11200, $this->stat('light_fighter', 'structural_integrity'));
    }

    /**
     * Plasma Drive 50 (Mechas): +10% speed of every ship but the Deathstar. Large Cargo, Combustion Drive 10:
     * 7,500 + 7,500 + 750 = 15,750. Cargo Hold Expansion 25 (Rock'tal, second planet): +10% civil cargo, Large Cargo
     * with Hyperspace Technology 4: 25,000 + 5,000 + 2,500 = 32,500.
     */
    public function test_speed_and_cargo_research(): void
    {
        $secondPlanet = $this->secondPlanetService;
        $this->assertNotNull($secondPlanet);
        $this->playerSetResearchLevel('combustion_drive', 10);
        $this->playerSetResearchLevel('hyperspace_technology', 4);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->planetService->setLifeformLevel(13202, 50);
        $secondPlanet->setLifeformSpecies(LifeformSpecies::Rocktal);
        $secondPlanet->setLifeformLevel(12204, 25);

        $this->assertSame(15750, $this->stat('large_cargo', 'speed'));
        $this->assertSame(32500, $this->stat('large_cargo', 'capacity'));
        // Deathstar: 100 without Plasma Drive's bonus.
        $this->assertSame(100, $this->stat('deathstar', 'speed'));
    }

    /**
     * Heavy Fighter (75 deuterium) with Heat Recovery 100 (Kaelesh, XP 0): 3% cut. General (50%): floor(75 * 47 / 100)
     * = 35; other classes: floor(75 * 97 / 100) = 72. Espionage Probe and Deathstar stay at 1. The fleet page gets
     * the same per-ship value from the check-target call, so its consumption matches the server's.
     */
    public function test_heavy_fighter_fuel_with_general_and_lifeform_cut(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Kaelesh);
        $this->planetService->setLifeformLevel(14201, 100);

        $this->setClass(CharacterClass::COLLECTOR);
        $this->assertSame(72, $this->stat('heavy_fighter', 'fuel'));

        $this->setClass(CharacterClass::GENERAL);
        $this->assertSame(35, $this->stat('heavy_fighter', 'fuel'));
        $this->assertSame(1, $this->stat('espionage_probe', 'fuel'));
        $this->assertSame(1, $this->stat('deathstar', 'fuel'));

        $response = $this->post('/ajax/fleet/dispatch/check-target', [
            '_token' => csrf_token(),
            'galaxy' => 1,
            'system' => 1,
            'position' => 5,
            'type' => 1,
        ]);
        $response->assertStatus(200);
        $this->assertSame(35, $response->json('shipsData.205.fuelConsumption'));
    }

    /**
     * The lifeform fuel cut is at most 30% (Heat Recovery and Efficiency Module together): 800 levels of each are 24%
     * + 24% -> 30%. General 50% + 30% = 80%: floor(75 * 20 / 100) = 15. With a 70% General cut 70% + 30% stops at
     * 90%: floor(75 * 10 / 100) = 7.
     */
    public function test_fuel_cut_caps(): void
    {
        $secondPlanet = $this->secondPlanetService;
        $this->assertNotNull($secondPlanet);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Kaelesh);
        $this->planetService->setLifeformLevel(14201, 800);
        $secondPlanet->setLifeformSpecies(LifeformSpecies::Mechas);
        $secondPlanet->setLifeformLevel(13203, 800);
        $this->setClass(CharacterClass::GENERAL);

        $this->assertSame(15, $this->stat('heavy_fighter', 'fuel'));

        resolve(SettingsService::class)->set('general_fuel_consumption_reduction', '0.7');
        $this->assertSame(7, $this->stat('heavy_fighter', 'fuel'));
    }
}
