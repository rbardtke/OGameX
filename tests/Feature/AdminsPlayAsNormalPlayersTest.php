<?php

namespace Tests\Feature;

use DOMDocument;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use OGame\Enums\AllianceClass;
use OGame\Factories\GameMissionFactory;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameMissions\MoonDestructionMission;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Highscore;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Models\UserTech;
use OGame\Services\AllianceClassService;
use OGame\Services\AllianceService;
use OGame\Services\BuddyService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\SettingsService;
use Tests\MoonTestCase;
use Throwable;

/**
 * The "admins play as normal players" server setting: with it on, other players see admins as normal players and can
 * do to them what they can do to anyone else; with it off (default), admins keep their special treatment. Admin
 * rights do not depend on it.
 */
class AdminsPlayAsNormalPlayersTest extends MoonTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->switchToFirstPlanet();
    }

    private function setAdminsPlayAsNormalPlayers(bool $enabled): void
    {
        resolve(SettingsService::class)->set('admins_play_as_normal_players', $enabled ? 1 : 0);
        Cache::flush();
    }

    /**
     * A foreign player with the admin role and one planet near the current player.
     */
    private function createForeignAdminPlanet(): PlanetService
    {
        $planet = $this->createForeignPlanet();
        $adminId = $planet->getPlayer()?->getId();
        $this->assertNotNull($adminId);
        User::findOrFail($adminId)->assignRole('admin');
        resolve(PlayerServiceFactory::class)->make($adminId, true);

        return $planet;
    }

    /**
     * The galaxy row of the given planet's owner.
     *
     * @return array<string, mixed>
     */
    private function galaxyRowOf(PlanetService $planet): array
    {
        $coordinates = $planet->getPlanetCoordinates();
        $this->get('/');
        $response = $this->post('ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ]);
        $response->assertOk();

        foreach ($response->json('system.galaxyContent') as $row) {
            if (($row['position'] ?? null) === $coordinates->position) {
                return $row;
            }
        }
        $this->fail('No galaxy row found for the admin planet.');
    }

    public function testSettingIsOffByDefault(): void
    {
        $this->assertFalse(resolve(SettingsService::class)->adminsPlayAsNormalPlayers());
    }

    public function testGalaxyRowMarksAdminWhenSettingOff(): void
    {
        $this->setAdminsPlayAsNormalPlayers(false);
        $row = $this->galaxyRowOf($this->createForeignAdminPlanet());

        $this->assertTrue($row['player']['isAdmin']);
        $this->assertFalse($row['player']['actions']['buddies']['available']);
        $this->assertFalse($row['player']['actions']['ignore']['available']);
        $this->assertFalse($row['player']['actions']['message']['available']);
        $this->assertTrue($row['player']['actions']['support']['available']);
        $this->assertFalse($row['actions']['canBuddyRequests']);
    }

    public function testGalaxyRowShowsAdminAsNormalPlayerWhenSettingOn(): void
    {
        $this->setAdminsPlayAsNormalPlayers(true);
        $row = $this->galaxyRowOf($this->createForeignAdminPlanet());

        $this->assertFalse($row['player']['isAdmin']);
        $this->assertTrue($row['player']['actions']['buddies']['available']);
        $this->assertTrue($row['player']['actions']['ignore']['available']);
        $this->assertTrue($row['player']['actions']['message']['available']);
        $this->assertFalse($row['player']['actions']['support']['available']);
        $this->assertTrue($row['actions']['canBuddyRequests']);

        $missionTypes = array_column($row['planets'][0]['availableMissions'], 'missionType');
        $this->assertContains(6, $missionTypes);
        $this->assertContains(1, $missionTypes);
    }

    public function testFormattedUsernameFollowsSetting(): void
    {
        $admin = $this->createForeignAdminPlanet()->getPlayer();
        $this->assertNotNull($admin);

        $this->setAdminsPlayAsNormalPlayers(false);
        $this->assertStringContainsString('status_abbr_admin', $admin->getUsername());

        $this->setAdminsPlayAsNormalPlayers(true);
        $this->assertSame($admin->getUsername(false), $admin->getUsername());
        // Admin rights do not depend on the setting.
        $this->assertTrue($admin->isAdmin());
    }

    /**
     * Admins are left out of the highscore with the setting off and listed (without admin marking) with it on.
     */
    public function testHighscoreRowFollowsSetting(): void
    {
        resolve(SettingsService::class)->set('highscore_admin_visible', 0);
        $admin = $this->createForeignAdminPlanet()->getPlayer();
        $this->assertNotNull($admin);
        $tech = new UserTech();
        $tech->user_id = $admin->getId();
        $tech->save();
        Highscore::updateOrCreate(['player_id' => $admin->getId()], ['general' => 9_000_000_000_000]);
        $adminName = $admin->getUsername(false);

        $this->setAdminsPlayAsNormalPlayers(false);
        Artisan::call('ogamex:scheduler:generate-highscore-ranks');
        Cache::flush();
        $this->assertSame(0, (int)Highscore::where('player_id', $admin->getId())->value('general_rank'));
        $response = $this->post('/ajax/highscore', ['category' => 1, 'type' => 0, 'page' => 1, '_token' => csrf_token()]);
        $response->assertOk();
        $response->assertDontSee($adminName);

        $this->setAdminsPlayAsNormalPlayers(true);
        Artisan::call('ogamex:scheduler:generate-highscore-ranks');
        Cache::flush();
        $this->assertSame(1, (int)Highscore::where('player_id', $admin->getId())->value('general_rank'));
        $response = $this->post('/ajax/highscore', ['category' => 1, 'type' => 0, 'page' => 1, '_token' => csrf_token()]);
        $response->assertOk();
        $response->assertSee($adminName);
        $response->assertDontSee('status_abbr_admin');
    }

    public function testBuddyRequestToAdminFollowsSetting(): void
    {
        $admin = $this->createForeignAdminPlanet()->getPlayer();
        $this->assertNotNull($admin);
        $buddyService = resolve(BuddyService::class);

        $this->setAdminsPlayAsNormalPlayers(false);
        try {
            $buddyService->sendRequest($this->currentUserId, $admin->getId());
            $this->fail('A buddy request to an admin must fail with the setting off.');
        } catch (Throwable $e) {
            $this->assertSame(__('t_buddies.error.cannot_send_to_admin'), $e->getMessage());
        }

        $this->setAdminsPlayAsNormalPlayers(true);
        $buddyService->sendRequest($this->currentUserId, $admin->getId());
        $this->assertTrue(true);
    }

    /**
     * System espionage skips admin planets with the setting off and probes them with it on.
     */
    public function testSystemEspionageFollowsSetting(): void
    {
        $target = $this->createForeignAdminPlanet();
        $coordinates = $target->getPlanetCoordinates();
        $alliance = resolve(AllianceService::class)->createAlliance($this->currentUserId, 'T' . substr(uniqid(), -6), 'Admin test ' . uniqid());
        resolve(AllianceClassService::class)->selectClass($alliance->id, $this->currentUserId, AllianceClass::WARRIOR);
        $this->planetAddUnit('espionage_probe', 50);
        $this->playerSetResearchLevel('computer_technology', 20);
        $this->playerSetResearchLevel('espionage_technology', 5);
        $this->playerSetResearchLevel('combustion_drive', 5);
        $this->planetAddResources(new Resources(0, 0, 100_000, 0));
        $spy = fn () => $this->post('/ajax/galaxy/spy-system', ['galaxy' => $coordinates->galaxy, 'system' => $coordinates->system, 'probes' => 1, 'bodies' => 'planets', 'hours' => 0, 'activity' => 'all'])->assertStatus(200);
        $missionToAdmin = fn () => FleetMission::query()->where('user_id', $this->currentUserId)->where('mission_type', 6)
            ->where('galaxy_to', $coordinates->galaxy)->where('system_to', $coordinates->system)->where('position_to', $coordinates->position)->exists();

        $this->setAdminsPlayAsNormalPlayers(false);
        $spy();
        $this->assertFalse($missionToAdmin());

        $this->setAdminsPlayAsNormalPlayers(true);
        $spy();
        $this->assertTrue($missionToAdmin());
    }

    /**
     * The phalanx refuses to scan an admin planet with the setting off and scans it with it on.
     */
    public function testPhalanxScanOfAdminFollowsSetting(): void
    {
        $target = $this->createForeignAdminPlanet();
        $coordinates = $target->getPlanetCoordinates();
        $this->moonService->setObjectLevel(ObjectService::getObjectByMachineName('sensor_phalanx')->id, 5);
        $this->moonService->addResources(new Resources(0, 0, 100_000, 0));
        $this->switchToMoon();
        $scan = fn () => $this->post('/ajax/phalanx/scan', ['galaxy' => $coordinates->galaxy, 'system' => $coordinates->system, 'position' => $coordinates->position]);

        $this->setAdminsPlayAsNormalPlayers(false);
        $scan()->assertJsonPath('is_error', true)->assertJsonPath('error_message', 'Administrator planets cannot be scanned.');

        $this->setAdminsPlayAsNormalPlayers(true);
        $scan()->assertJsonPath('success', true)->assertJsonMissingPath('is_error');
    }

    /**
     * The system phalanx leaves out the fleets at admin planets with the setting off and shows them with it on.
     */
    public function testSystemPhalanxFollowsSetting(): void
    {
        $target = $this->createForeignAdminPlanet();
        $coordinates = $target->getPlanetCoordinates();
        $alliance = resolve(AllianceService::class)->createAlliance($this->currentUserId, 'T' . substr(uniqid(), -6), 'Admin test ' . uniqid());
        resolve(AllianceClassService::class)->selectClass($alliance->id, $this->currentUserId, AllianceClass::RESEARCHER);
        $this->moonService->setObjectLevel(ObjectService::getObjectByMachineName('sensor_phalanx')->id, 5, true);
        $this->moonService->addResources(new Resources(0, 0, 200_000, 0));

        // A fleet on its way to the admin planet.
        $origin = $this->planetService->getPlanetCoordinates();
        $mission = new FleetMission();
        $mission->user_id = $this->currentUserId;
        $mission->planet_id_from = $this->planetService->getPlanetId();
        $mission->planet_id_to = $target->getPlanetId();
        $mission->galaxy_from = $origin->galaxy;
        $mission->system_from = $origin->system;
        $mission->position_from = $origin->position;
        $mission->type_from = PlanetType::Planet->value;
        $mission->galaxy_to = $coordinates->galaxy;
        $mission->system_to = $coordinates->system;
        $mission->position_to = $coordinates->position;
        $mission->type_to = PlanetType::Planet->value;
        $mission->mission_type = 3;
        $mission->time_departure = (int)Date::now()->timestamp;
        $mission->time_arrival = (int)Date::now()->addHour()->timestamp;
        $mission->processed = 0;
        $mission->processed_hold = 0;
        $mission->canceled = 0;
        $mission->small_cargo = 1;
        $mission->save();

        $this->switchToMoon();
        $scan = fn (): int => (int)$this->post('/ajax/phalanx/scan-system', ['galaxy' => $coordinates->galaxy, 'system' => $coordinates->system])
            ->assertStatus(200)->assertJsonPath('is_error', false)->json('fleet_count');

        $this->setAdminsPlayAsNormalPlayers(false);
        $countWithAdminsProtected = $scan();

        $this->setAdminsPlayAsNormalPlayers(true);
        $this->assertSame($countWithAdminsProtected + 1, $scan());
    }

    /**
     * The setting is on the classic server settings page and is saved from it; an unchecked box turns it off.
     */
    public function testClassicServerSettingsPageShowsAndSavesSetting(): void
    {
        User::findOrFail($this->currentUserId)->assignRole('admin');
        $this->actingAs(User::findOrFail($this->currentUserId));
        $settings = resolve(SettingsService::class);

        $page = $this->get(route('admin.serversettings.index'))->assertOk()
            ->assertSee(__('t_ingame.admin.admins_play_as_normal_players'))
            ->assertSee('name="admins_play_as_normal_players"', false);

        // Submit the page's own form, with and without the box ticked.
        $document = new DOMDocument();
        @$document->loadHTML((string)$page->getContent());
        $form = [];
        foreach ($document->getElementsByTagName('input') as $input) {
            $name = $input->getAttribute('name');
            $type = $input->getAttribute('type');
            if ($name === '' || str_ends_with($name, '[]') || ($type === 'checkbox' && !$input->hasAttribute('checked'))) {
                continue;
            }
            $form[$name] = $input->getAttribute('value');
        }
        foreach ($document->getElementsByTagName('select') as $select) {
            $form[$select->getAttribute('name')] = $select->getAttribute('data-value');
        }
        $this->assertArrayNotHasKey('admins_play_as_normal_players', $form, 'The setting must be off by default.');

        $this->post(route('admin.serversettings.update'), [...$form, 'admins_play_as_normal_players' => 1])->assertRedirect();
        $this->assertTrue($settings->adminsPlayAsNormalPlayers());
        $this->get(route('admin.serversettings.index'))->assertSee('id="square-checkAdminsPlayAsNormalPlayers" name="admins_play_as_normal_players" value="1" checked', false);

        $this->post(route('admin.serversettings.update'), $form)->assertRedirect();
        $this->assertFalse($settings->adminsPlayAsNormalPlayers());
    }

    public function testGalaxyOffersNoHostileMissionsAgainstAdminWhenSettingOff(): void
    {
        $this->planetAddUnit('espionage_probe', 5);
        $this->playerSetResearchLevel('espionage_technology', 5);
        $this->playerSetResearchLevel('impulse_drive', 10);
        $planet = $this->createForeignAdminPlanet();

        foreach ([false, true] as $normalPlayers) {
            $this->setAdminsPlayAsNormalPlayers($normalPlayers);
            $row = $this->galaxyRowOf($planet);
            $missionTypes = array_column($row['planets'][0]['availableMissions'], 'missionType');

            $this->assertContains(3, $missionTypes);
            $this->assertSame($normalPlayers, in_array(1, $missionTypes, true));
            $this->assertSame($normalPlayers, in_array(6, $missionTypes, true));
            $this->assertSame($normalPlayers, $row['actions']['canEspionage']);
            $this->assertSame($normalPlayers, $row['actions']['canMissileAttack']);
        }
    }

    public function testMissilesOnAdminFollowSetting(): void
    {
        $this->planetAddUnit('interplanetary_missile', 5);
        $this->playerSetResearchLevel('impulse_drive', 10);
        $planet = $this->createForeignAdminPlanet();
        $coordinates = $planet->getPlanetCoordinates();
        $this->get('/');
        $request = [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
            'position' => $coordinates->position,
            'type' => PlanetType::Planet->value,
            'missile_count' => 1,
            'target_priority' => 0,
        ];

        $this->setAdminsPlayAsNormalPlayers(false);
        $this->post(route('galaxy.missile-attack'), $request)->assertStatus(403);
        $this->assertDatabaseMissing('fleet_missions', ['planet_id_to' => $planet->getPlanetId()]);

        $this->setAdminsPlayAsNormalPlayers(true);
        $this->post(route('galaxy.missile-attack'), $request)->assertOk();
        $this->assertDatabaseHas('fleet_missions', ['planet_id_to' => $planet->getPlanetId()]);
    }

    public function testMoonDestructionOfAdminFollowsSetting(): void
    {
        $planet = $this->createForeignAdminPlanet();
        $moon = resolve(PlanetServiceFactory::class)->createMoonForPlanet($planet, 2000000, 20);
        $this->planetAddUnit('deathstar', 1);
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getShipObjectByMachineName('deathstar'), 1);
        $mission = resolve(MoonDestructionMission::class);

        foreach ([false, true] as $normalPlayers) {
            $this->setAdminsPlayAsNormalPlayers($normalPlayers);
            $status = $mission->isMissionPossible($this->planetService, $moon->getPlanetCoordinates(), PlanetType::Moon, $units);
            $this->assertSame($normalPlayers, $status->possible);
        }
    }

    /**
     * Attack (1) and ACS Attack (2).
     */
    public function testAttacksOnAdminFollowSetting(): void
    {
        $this->planetAddUnit('light_fighter', 1);
        $planet = $this->createForeignAdminPlanet();
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getShipObjectByMachineName('light_fighter'), 1);

        foreach ([1, 2] as $missionType) {
            foreach ([false, true] as $normalPlayers) {
                $this->setAdminsPlayAsNormalPlayers($normalPlayers);
                $status = GameMissionFactory::getMissionById($missionType, [])
                    ->isMissionPossible($this->planetService, $planet->getPlanetCoordinates(), PlanetType::Planet, $units);
                $this->assertSame($normalPlayers, $status->possible, "Mission type $missionType");
            }
        }
    }
}
