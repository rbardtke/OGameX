<?php

namespace Tests\Feature;

use OGame\Enums\CharacterClass;
use OGame\Models\User;
use OGame\Services\CharacterClassService;
use OGame\Services\OfficerHireService;
use OGame\Services\SettingsService;
use Tests\AccountTestCase;

/**
 * Class bonus values are universe settings, editable on the admin server settings page.
 */
class AdminClassSettingsTest extends AccountTestCase
{
    /**
     * Class bonus settings with their live defaults.
     *
     * @var array<string, string>
     */
    private const CLASS_SETTINGS = [
        'miner_bonus_resource_production' => '0.25',
        'miner_bonus_energy' => '0.1',
        'miner_bonus_faster_trading_ships' => '1',
        'miner_bonus_increased_cargo_capacity_for_trading_ships' => '0.25',
        'warrior_bonus_faster_combat_ships' => '1',
        'warrior_bonus_faster_recyclers' => '1',
        'warrior_bonus_recycler_cargo_capacity' => '0.2',
        'explorer_bonus_increased_research_speed' => '0.25',
        'explorer_bonus_increased_expedition_outcome' => '0.5',
    ];

    protected function tearDown(): void
    {
        $settings = resolve(SettingsService::class);
        foreach (self::CLASS_SETTINGS as $key => $default) {
            $settings->set($key, $default);
        }
        $settings->set('universe_name', 'Universe');

        parent::tearDown();
    }

    /**
     * Without a stored value every class bonus has its live default.
     */
    public function testDefaultsMatchLiveValues(): void
    {
        $service = resolve(CharacterClassService::class);

        $collector = new User();
        $collector->character_class = CharacterClass::COLLECTOR->value;
        $general = new User();
        $general->character_class = CharacterClass::GENERAL->value;
        $discoverer = new User();
        $discoverer->character_class = CharacterClass::DISCOVERER->value;

        $this->assertEqualsWithDelta(1.25, $service->getMineProductionBonus($collector), 1e-9);
        $this->assertEqualsWithDelta(1.10, $service->getEnergyProductionBonus($collector), 1e-9);
        $this->assertEqualsWithDelta(2.0, $service->getTransporterSpeedBonus($collector), 1e-9);
        $this->assertEqualsWithDelta(1.25, $service->getTransporterCargoBonus($collector), 1e-9);
        $this->assertEqualsWithDelta(2.0, $service->getCombatShipSpeedBonus($general), 1e-9);
        $this->assertEqualsWithDelta(2.0, $service->getRecyclerSpeedBonus($general), 1e-9);
        $this->assertEqualsWithDelta(1.2, $service->getRecyclerPathfinderCargoBonus($general), 1e-9);
        $this->assertEqualsWithDelta(0.75, $service->getResearchTimeMultiplier($discoverer), 1e-9);
        $this->assertEqualsWithDelta(1.5, $service->getExpeditionResourceMultiplier($discoverer, 1.0), 1e-9);

        // Other classes are not affected.
        $this->assertEquals(1.0, $service->getMineProductionBonus($general));
        $this->assertEquals(1.0, $service->getResearchTimeMultiplier($collector));
    }

    /**
     * The admin page shows the class fields and saving them changes the class bonuses.
     */
    public function testAdminCanChangeClassBonuses(): void
    {
        $user = auth()->user();
        if ($user === null) {
            $this->fail('Not authenticated.');
        }
        $this->artisan('ogamex:admin:assign-role', ['username' => $user->username]);

        $response = $this->get(route('admin.serversettings.index'));
        $response->assertStatus(200);
        $response->assertSee('name="miner_bonus_resource_production"', false);
        $response->assertSee('name="explorer_bonus_increased_research_speed"', false);
        $response->assertSee('Class settings.');
        $response->assertSee('name="officer_prices[commander][week]" value="10000"', false);

        $settings = resolve(SettingsService::class);
        $payload = [
            'fleet_speed_war' => $settings->fleetSpeedWar(),
            'fleet_speed_holding' => $settings->fleetSpeedHolding(),
            'fleet_speed_peaceful' => $settings->fleetSpeedPeaceful(),
            'economy_speed' => $settings->economySpeed(),
            'research_speed' => $settings->researchSpeed(),
            'basic_income_metal' => $settings->basicIncomeMetal(),
            'basic_income_crystal' => $settings->basicIncomeCrystal(),
            'basic_income_deuterium' => $settings->basicIncomeDeuterium(),
            'basic_income_energy' => $settings->basicIncomeEnergy(),
            'registration_planet_amount' => $settings->registrationPlanetAmount(),
            'planet_fields_bonus' => $settings->planetFieldsBonus(),
            'dark_matter_bonus' => $settings->darkMatterBonus(),
            'alliance_combat_system_on' => $settings->allianceCombatSystemOn() ? 1 : 0,
            'debris_field_from_ships' => $settings->debrisFieldFromShips(),
            'debris_field_from_defense' => $settings->debrisFieldFromDefense(),
            'debris_field_deuterium_on' => $settings->debrisFieldDeuteriumOn() ? 1 : 0,
            'maximum_moon_chance' => $settings->maximumMoonChance(),
            'ignore_empty_systems_on' => $settings->ignoreEmptySystemsOn() ? 1 : 0,
            'ignore_inactive_systems_on' => $settings->ignoreInactiveSystemsOn() ? 1 : 0,
            'number_of_galaxies' => $settings->numberOfGalaxies(),
            'number_of_systems' => $settings->numberOfSystems(),
            'donut_galaxy' => $settings->galaxyWrapAround() ? 1 : 0,
            'donut_system' => $settings->systemWrapAround() ? 1 : 0,
            'battle_engine' => $settings->battleEngine(),
            'miner_bonus_resource_production' => '0.5',
            'explorer_bonus_increased_research_speed' => '0.3',
            'warrior_bonus_recycler_cargo_capacity' => '0.4',
            'officer_prices' => ['geologist' => ['week' => '9000', 'three_months' => '90000']],
            'universe_name' => '  Buzz  ',
            'directives_enabled' => 1,
            'directives_scale_economy' => 1,
        ];

        $response = $this->post(route('admin.serversettings.update'), $payload);
        $response->assertRedirect(route('admin.serversettings.index'));

        $this->reloadApplication();
        $this->assertSame('Buzz', resolve(SettingsService::class)->universeName());
        $this->assertTrue(resolve(SettingsService::class)->directivesEnabled());
        $this->assertTrue(resolve(SettingsService::class)->directivesScaleWithEconomy());
        $this->assertSame(9000, resolve(OfficerHireService::class)->price('geologist', 'week'));
        $this->assertSame(90000, resolve(OfficerHireService::class)->price('geologist', 'three_months'));
        $this->assertSame(10000, resolve(OfficerHireService::class)->price('commander', 'week'));
        $service = resolve(CharacterClassService::class);

        $collector = new User();
        $collector->character_class = CharacterClass::COLLECTOR->value;
        $general = new User();
        $general->character_class = CharacterClass::GENERAL->value;
        $discoverer = new User();
        $discoverer->character_class = CharacterClass::DISCOVERER->value;

        $this->assertEqualsWithDelta(1.5, $service->getMineProductionBonus($collector), 1e-9);
        $this->assertEqualsWithDelta(0.7, $service->getResearchTimeMultiplier($discoverer), 1e-9);
        $this->assertEqualsWithDelta(1.4, $service->getRecyclerPathfinderCargoBonus($general), 1e-9);
        // Fields left out of the form keep their default.
        $this->assertEqualsWithDelta(1.10, $service->getEnergyProductionBonus($collector), 1e-9);
        $this->assertEqualsWithDelta(1.5, $service->getExpeditionResourceMultiplier($discoverer, 1.0), 1e-9);
    }
}
