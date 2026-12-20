<?php

namespace Tests\Feature;

use OGame\Enums\CharacterClass;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Models\Resources;
use OGame\Services\ObjectService;
use OGame\Services\ReportApiKeyService;
use OGame\Services\SettingsService;
use Tests\FleetDispatchTestCase;

/**
 * API keys of espionage reports (live OGame's "sr-..." key for combat simulators): generation, format and lookup.
 */
class EspionageReportApiKeyTest extends FleetDispatchTestCase
{
    protected int $missionType = 6;

    protected string $missionName = 'Espionage';

    protected function basicSetup(): void
    {
        $this->planetAddUnit('espionage_probe', 5);
        $this->planetAddResources(new Resources(0, 0, 100000, 0));

        $settingsService = resolve(SettingsService::class);
        $settingsService->set('fleet_speed_war', 1);
        $settingsService->set('fleet_speed_holding', 1);
        $settingsService->set('fleet_speed_peaceful', 1);
    }

    protected function messageCheckMissionArrival(): void
    {
    }

    protected function messageCheckMissionReturn(): void
    {
    }

    /**
     * Every new report gets its own random 40 hex digit hash.
     */
    public function testNewReportGetsRandomHash(): void
    {
        $first = $this->createReport();
        $second = $this->createReport();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', (string)$first->api_key);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', (string)$second->api_key);
        $this->assertNotSame($first->api_key, $second->api_key);
    }

    /**
     * The full key has live's shape and finds its report again (also with stray whitespace or capitals).
     */
    public function testKeyFormatAndLookup(): void
    {
        $report = $this->createReport();
        $service = resolve(ReportApiKeyService::class);

        $key = $service->espionageReportKey($report);
        $this->assertSame('sr-en-1-' . $report->api_key, $key);

        $this->assertSame($report->id, $service->findEspionageReport($key)?->id);
        $this->assertSame($report->id, $service->findEspionageReport('  ' . strtoupper($key) . "\n")?->id);
    }

    /**
     * Unknown, malformed and combat report keys find nothing.
     */
    public function testUnknownAndMalformedKeysFindNothing(): void
    {
        $report = $this->createReport();
        $service = resolve(ReportApiKeyService::class);

        // A well-formed key whose hash belongs to no report.
        $this->assertNull($service->findEspionageReport('sr-en-1-' . str_repeat('0', 40)));
        // The hash of an existing report under a combat report key.
        $this->assertNull($service->findEspionageReport('cr-en-1-' . $report->api_key));
        // Malformed keys: hash too short, report id instead of a hash, missing parts, empty.
        $this->assertNull($service->findEspionageReport('sr-en-1-' . substr((string)$report->api_key, 0, 39)));
        $this->assertNull($service->findEspionageReport('sr-en-1-' . $report->id));
        $this->assertNull($service->findEspionageReport((string)$report->api_key));
        $this->assertNull($service->findEspionageReport(''));
    }

    /**
     * A real espionage mission stores a key and the target's class, and the report shows both.
     */
    public function testEspionageReportShowsKeyAndClass(): void
    {
        $this->basicSetup();

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('espionage_probe'), 1);
        $foreignPlanet = $this->sendMissionToOtherPlayerPlanet($unitCollection, new Resources(0, 0, 0, 0));

        // Through the player factory, whose cached player the mission reads.
        $foreignUser = resolve(PlayerServiceFactory::class)->make($foreignPlanet->getPlayer()?->getId() ?? 0)->getUser();
        $foreignUser->character_class = CharacterClass::GENERAL->value;
        $foreignUser->save();

        $this->travel(10)->hours();
        $this->get('/overview')->assertStatus(200);

        $report = EspionageReport::orderByDesc('id')->first();
        $this->assertNotNull($report);
        $this->assertSame((string)CharacterClass::GENERAL->value, $report->player_info['character_class']);
        // No alliance; lifeform bonuses for combat simulators are recorded (none without lifeform research).
        $this->assertSame('', $report->player_info['alliance_class']);
        $this->assertNotNull($report->lifeform_bonuses);
        $this->assertSame(0.0, (float)$report->lifeform_bonuses['class_booster']);
        $this->assertSame([], $report->lifeform_bonuses['units']);

        $key = resolve(ReportApiKeyService::class)->espionageReportKey($report);
        $this->assertNotNull($key);

        $message = Message::where('espionage_report_id', $report->id)->where('user_id', $this->currentUserId)->first();
        $this->assertNotNull($message);

        $response = $this->get('/ajax/messages/' . $message->id);
        $response->assertStatus(200);
        $response->assertSee($key);
        $response->assertSee('This data can be entered into a compatible combat simulator:', false);
        $response->assertSee('General');

        // Live's footer buttons, left to right; the combat simulator's only with its module on (off in tests).
        $response->assertSeeInOrder(['msgFavouriteBtn', 'msgApiKeyBtn', 'msgShareBtn', 'msgAttackBtn', 'msgEspionageBtn'], false);
        $coordinates = $foreignPlanet->getPlanetCoordinates();
        $response->assertSee(e(route('fleet.index', ['galaxy' => $coordinates->galaxy, 'system' => $coordinates->system, 'position' => $coordinates->position, 'type' => 1, 'mission' => 1])), false);
        $response->assertSee('sendShipsWithPopup(6,' . $coordinates->galaxy . ',' . $coordinates->system . ',' . $coordinates->position . ',1,0)', false);
        $response->assertDontSee('msgCombatSimBtn', false);

        // The message list shows the same buttons in the message's footer.
        $list = $this->get('/ajax/messages?tab=fleets&subtab=espionage');
        $list->assertStatus(200);
        $list->assertSeeInOrder(['msgFavouriteBtn', 'msgApiKeyBtn', 'msgShareBtn', 'msgAttackBtn', 'msgEspionageBtn'], false);
        $list->assertSee($key, false);
    }

    private function createReport(): EspionageReport
    {
        $report = new EspionageReport();
        $report->planet_galaxy = 1;
        $report->planet_system = 1;
        $report->planet_position = 1;
        $report->planet_type = 1;
        $report->planet_user_id = $this->currentUserId;
        $report->player_info = ['player_id' => (string)$this->currentUserId, 'player_name' => 'Test'];
        $report->resources = ['metal' => 0, 'crystal' => 0, 'deuterium' => 0, 'energy' => 0];
        $report->save();

        return $report;
    }
}
