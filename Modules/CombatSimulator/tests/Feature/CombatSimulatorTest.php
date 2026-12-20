<?php

namespace Modules\CombatSimulator\Tests\Feature;

use Modules\CombatSimulator\Services\SimulatorDataService;
use OGame\Enums\CharacterClass;
use OGame\Enums\LifeformSpecies;
use OGame\Factories\GameMessageFactory;
use OGame\Factories\GameMissionFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameMissions\BattleEngine\BattleEngine;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\EspionageReport;
use OGame\Models\Planet\Coordinate;
use OGame\Services\FleetMissionService;
use OGame\Services\MessageService;
use OGame\Services\ModuleSlotService;
use OGame\Services\ObjectService;
use OGame\Services\ReportApiKeyService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * The combat simulator module: its page, the report data behind an API key, flight time and fuel, and its assets.
 */
class CombatSimulatorTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    /**
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['CombatSimulator' => true];
    }

    protected function setUp(): void
    {
        ModuleSlotService::resetSlots();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        ModuleSlotService::resetSlots();
        parent::tearDown();
    }

    /**
     * The page shows the own fleet and research, offers the own espionage reports, and the game menu links to it.
     */
    public function testPageShowsOwnSideAndReports(): void
    {
        $this->planetAddUnit('cruiser', 17);
        $this->planetAddUnit('solar_satellite', 9);
        $this->playerSetResearchLevel('weapon_technology', 6);
        $report = $this->createReport(['light_fighter' => 3], null, null);
        resolve(MessageService::class)->sendEspionageReportMessageToPlayer(resolve(PlayerServiceFactory::class)->make($this->currentUserId), $report->id);

        $response = $this->get(route('combatsimulator.index'))->assertOk();
        $response->assertSee('Combat simulator')->assertSee('Light Fighter')->assertSee('Rocket Launcher');
        // Missiles never fight, so they are not offered.
        $response->assertDontSee('Interplanetary Missile');
        $response->assertSee((string)resolve(ReportApiKeyService::class)->espionageReportKey($report), false);
        $response->assertSee(route('combatsimulator.asset', ['file' => 'simulator.js']), false);

        $data = $response->viewData('simulatorData');
        $this->assertSame(17, $data['own']['ships']->cruiser);
        // Solar Satellites stay home: they defend, but never attack.
        $this->assertObjectNotHasProperty('solar_satellite', $data['own']['ships']);
        $this->assertSame(6, $data['own']['weapon']);

        // A standalone page (not inside the game layout), opened in a new tab from the game menu.
        $response->assertDontSee('id="ingamepage"', false);
        $this->assertMatchesRegularExpression('#href="' . preg_quote(route('combatsimulator.index'), '#') . '"[^>]*target="_blank"#', (string)$this->get('/overview')->getContent());
    }

    /**
     * An espionage report's footer has "Open in combat simulator" after its API button: the simulator with the key.
     */
    public function testReportHasSimulatorButton(): void
    {
        $report = $this->createReport(['light_fighter' => 3], null, null);
        $key = (string)resolve(ReportApiKeyService::class)->espionageReportKey($report);
        $message = resolve(MessageService::class)->sendEspionageReportMessageToPlayer(resolve(PlayerServiceFactory::class)->make($this->currentUserId), $report->id);

        $html = GameMessageFactory::createGameMessage($message)->getFooterActions();
        $this->assertStringContainsString('msgCombatSimBtn', $html);
        $this->assertStringContainsString(e(route('combatsimulator.index', ['key' => $key])), $html);
        $this->assertLessThan(strpos($html, 'msgShareBtn'), strpos($html, 'msgCombatSimBtn'));
        $this->assertGreaterThan(strpos($html, 'msgApiKeyBtn'), strpos($html, 'msgCombatSimBtn'));
    }

    /**
     * A key returns what the report showed: sections the report could not reveal are null, shown but empty ones are
     * empty. The key is enough: the report need not be the reader's own.
     */
    public function testReportDataByKey(): void
    {
        $report = $this->createReport(['light_fighter' => 12, 'cruiser' => 4], [], null);
        $key = (string)resolve(ReportApiKeyService::class)->espionageReportKey($report);

        $response = $this->getJson(route('combatsimulator.report', ['key' => $key]))->assertOk();
        $response->assertJsonPath('key', $key)
            ->assertJsonPath('coordinates.galaxy', 2)
            ->assertJsonPath('coordinates.system', 33)
            ->assertJsonPath('coordinates.position', 7)
            ->assertJsonPath('coordinates.type', 3)
            ->assertJsonPath('player.name', 'Report Target')
            ->assertJsonPath('player.class', 2)
            ->assertJsonPath('resources.metal', 123456)
            ->assertJsonPath('resources.deuterium', 789)
            ->assertJsonPath('ships.light_fighter', 12)
            ->assertJsonPath('ships.cruiser', 4)
            ->assertJsonPath('research', null)
            ->assertJsonPath('buildings', null)
            ->assertJsonPath('debris', null)
            ->assertJsonPath('player.alliance_class', 1)
            ->assertJsonPath('lifeform.class_booster', 0.1)
            ->assertJsonPath('lifeform.units.light_fighter.weapon', 0.051)
            ->assertJsonPath('lifeform.units.light_fighter.cargo', 0.051);

        // An older report has no lifeform data.
        $report->lifeform_bonuses = null;
        $report->save();
        $this->getJson(route('combatsimulator.report', ['key' => $key]))->assertOk()->assertJsonPath('lifeform', null);
        // Defence was revealed and empty: an empty object, not null.
        $this->assertStringContainsString('"defense":{}', (string)$response->getContent());
    }

    /**
     * Unknown, malformed and combat report keys return 404 without data.
     */
    public function testUnknownAndMalformedKeys(): void
    {
        $report = $this->createReport([], [], []);

        $this->getJson(route('combatsimulator.report', ['key' => 'sr-en-1-' . str_repeat('a', 40)]))->assertNotFound()->assertJsonPath('error', 'Unknown API key.');
        $this->getJson(route('combatsimulator.report', ['key' => 'cr-en-1-' . $report->api_key]))->assertNotFound();
        $this->getJson(route('combatsimulator.report', ['key' => 'sr-en-1-' . $report->id]))->assertNotFound();
        $this->getJson(route('combatsimulator.report', ['key' => 'nonsense']))->assertNotFound()->assertJsonMissingPath('resources');
    }

    /**
     * Guests cannot read reports or open the simulator.
     */
    public function testGuestsAreRedirectedToLogin(): void
    {
        $report = $this->createReport([], [], []);
        $key = (string)resolve(ReportApiKeyService::class)->espionageReportKey($report);

        $this->post('/logout');
        $this->get(route('combatsimulator.report', ['key' => $key]))->assertRedirect();
        $this->get(route('combatsimulator.index'))->assertRedirect();
    }

    /**
     * Flight time and fuel come from the fleet page's service, from the current planet.
     */
    public function testFlightUsesTheFleetService(): void
    {
        $player = resolve(PlayerServiceFactory::class)->make($this->currentUserId);
        $coordinates = $this->planetService->getPlanetCoordinates();
        $target = new Coordinate($coordinates->galaxy, max(1, $coordinates->system - 3), 9);
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getShipObjectByMachineName('light_fighter'), 50);
        $units->addUnit(ObjectService::getShipObjectByMachineName('large_cargo'), 5);

        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $player]);
        $expectedDuration = $fleetMissionService->calculateFleetMissionDuration($this->planetService, $target, $units, GameMissionFactory::getMissionById(1, []), 7.0);
        $expectedConsumption = (int)$fleetMissionService->calculateConsumption($this->planetService, $units, $target, 0, 7.0);

        $this->postJson(route('combatsimulator.flight'), [
            'galaxy' => $target->galaxy,
            'system' => $target->system,
            'position' => $target->position,
            'speed' => 7,
            'ships' => ['light_fighter' => 50, 'large_cargo' => 5, 'cruiser' => 0],
        ])->assertOk()->assertJson(['duration' => $expectedDuration, 'consumption' => $expectedConsumption]);

        // 75% is not a step without the General's detailed speed settings; unknown ships are refused.
        $this->postJson(route('combatsimulator.flight'), ['galaxy' => 1, 'system' => 1, 'position' => 1, 'speed' => 7.5, 'ships' => ['light_fighter' => 1]])->assertStatus(422);
        $this->postJson(route('combatsimulator.flight'), ['galaxy' => 1, 'system' => 1, 'position' => 1, 'speed' => 10, 'ships' => ['rocket_launcher' => 1]])->assertStatus(422);
        // Ships without a drive cannot fly.
        $this->postJson(route('combatsimulator.flight'), ['galaxy' => 1, 'system' => 1, 'position' => 1, 'speed' => 10, 'ships' => ['solar_satellite' => 1]])->assertStatus(422);
    }

    /**
     * The unit data and the own side's lifeform bonuses let the page compute exactly the combat values the server's
     * battle engines use, also with lifeform bonuses (Light Fighter Mk II, a fraction that is floored once) and the
     * General's extra levels.
     */
    public function testUnitDataReproducesServerCombatValues(): void
    {
        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->playerSetResearchLevel('weapon_technology', 13);
        $this->playerSetResearchLevel('shielding_technology', 11);
        $this->playerSetResearchLevel('armor_technology', 12);
        $user = resolve(PlayerServiceFactory::class)->make($this->currentUserId, true)->getUser();
        $user->character_class = CharacterClass::GENERAL->value;
        $user->save();
        $this->planetService->setLifeformSpecies(LifeformSpecies::Humans);
        // Light Fighter Mk II level 17: +5.1% weapon, shield and armour.
        $this->planetService->setLifeformLevel(11209, 17);

        $player = resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
        $data = resolve(SimulatorDataService::class);
        $own = $data->ownSide($player, $player->planets->current());
        $levels = BattleEngine::combatResearchLevels($player);
        $this->assertSame(2, $own['bonus_levels']);
        $this->assertSame(15, $levels['weapon']);
        $lifeform = $own['lifeform']['units'];
        $this->assertEqualsWithDelta(0.051, $lifeform->light_fighter->weapon, 1e-9);

        foreach ($data->units($player) as $unit) {
            $object = ObjectService::getUnitObjectById($unit['id']);
            $bonus = $lifeform->{$unit['machine_name']} ?? (object)[];
            $this->assertSame($object->properties->attack->calculate($player)->totalValue, SimulatorDataService::combatValue($unit['attack'], $levels['weapon'], $bonus->weapon ?? 0.0), $unit['machine_name']);
            $this->assertSame($object->properties->shield->calculate($player)->totalValue, SimulatorDataService::combatValue($unit['shield'], $levels['shield'], $bonus->shield ?? 0.0), $unit['machine_name']);
            $this->assertSame($object->properties->structural_integrity->calculate($player)->totalValue, SimulatorDataService::combatValue($unit['structural_integrity'], $levels['armor'], $bonus->armour ?? 0.0), $unit['machine_name']);
        }
    }

    /**
     * The page's scripts and the WebAssembly engine are served; other files are not.
     */
    public function testAssets(): void
    {
        $wasm = $this->get(route('combatsimulator.asset', ['file' => 'battle_engine.wasm']))->assertOk();
        $this->assertSame('application/wasm', $wasm->headers->get('Content-Type'));
        // The WebAssembly magic number.
        $this->assertSame("\0asm", substr((string)file_get_contents(module_path('CombatSimulator', 'resources/assets/battle_engine.wasm')), 0, 4));

        $this->get(route('combatsimulator.asset', ['file' => 'simulator-worker.js']))->assertOk();
        $this->get('/simulator/assets/config.js')->assertNotFound();
        $this->get('/simulator/assets/..%2Fconfig%2Fconfig.php')->assertNotFound();
    }

    /**
     * @param array<string, int>|null $ships
     * @param array<string, int>|null $defense
     * @param array<string, int>|null $research
     */
    private function createReport(array|null $ships, array|null $defense, array|null $research): EspionageReport
    {
        $report = new EspionageReport();
        $report->planet_galaxy = 2;
        $report->planet_system = 33;
        $report->planet_position = 7;
        $report->planet_type = 3;
        $report->planet_user_id = $this->currentUserId;
        $report->player_info = ['player_id' => '1', 'player_name' => 'Report Target', 'character_class' => '2', 'alliance_class' => '1'];
        $report->lifeform_bonuses = ['class_booster' => 0.1, 'units' => ['light_fighter' => ['weapon' => 0.051, 'shield' => 0.051, 'armour' => 0.051, 'cargo' => 0.051]]];
        $report->resources = ['metal' => 123456, 'crystal' => 0, 'deuterium' => 789, 'energy' => 0];
        // Sections left out stay null: not revealed by the report.
        if ($ships !== null) {
            $report->ships = $ships;
        }
        if ($defense !== null) {
            $report->defense = $defense;
        }
        if ($research !== null) {
            $report->research = $research;
        }
        $report->save();

        return $report;
    }
}
