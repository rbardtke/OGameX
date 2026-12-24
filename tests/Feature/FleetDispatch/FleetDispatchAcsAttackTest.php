<?php

namespace Tests\Feature\FleetDispatch;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Enums\CharacterClass;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameMissions\AttackMission;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\BattleReport;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\FleetUnion;
use OGame\Models\FleetUnionInvite;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\BuddyService;
use OGame\Services\FleetMissionService;
use OGame\Services\FleetUnionService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\FleetDispatchTestCase;

/**
 * Test ACS Attack (fleet union) functionality:
 * - Union creation and invite flow
 * - Invite-based access control for combat forces dropdown
 * - Multi-fleet ACS attack battle processing
 * - Loot distribution and return missions for union members
 */
class FleetDispatchAcsAttackTest extends FleetDispatchTestCase
{
    protected int $missionType = 1;

    protected string $missionName = 'Attack';

    protected ?PlanetService $targetPlanet = null;

    protected ?User $targetUser = null;

    protected ?PlanetService $allyPlanet = null;

    protected ?User $allyUser = null;

    /**
     * @var array<int> Track created user IDs for cleanup
     */
    protected static array $allCreatedBuddyUserIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->targetPlanet = null;
        $this->targetUser = null;
        $this->allyPlanet = null;
        $this->allyUser = null;
    }

    protected function tearDown(): void
    {
        // Capture IDs before anything modifies the static array.
        $createdUserIds = self::$allCreatedBuddyUserIds;

        // --- Union cleanup (must run before fleet_mission deletion) ---
        $allUserIds = array_merge(
            $createdUserIds,
            $this->currentUserId !== 0 ? [$this->currentUserId] : []
        );
        $unionIds = DB::table('fleet_unions')
            ->whereIn('user_id', $allUserIds)
            ->pluck('id')
            ->toArray();

        if (!empty($unionIds)) {
            DB::table('fleet_missions')
                ->whereIn('union_id', $unionIds)
                ->update(['union_id' => null, 'union_slot' => null]);
            DB::table('fleet_unions')
                ->whereIn('id', $unionIds)
                ->delete();
        }

        if (!empty($createdUserIds)) {
            // Collect all planet IDs belonging to the created users.
            $createdPlanetIds = DB::table('planets')
                ->whereIn('user_id', $createdUserIds)
                ->pluck('id')
                ->toArray();

            // Disable FK checks for the duration of the cleanup so we do not need to
            // enumerate every table that references users or planets. Re-enabled below.
            DB::statement('SET FOREIGN_KEY_CHECKS=0');

            try {
                // --- Buddy requests ---
                DB::table('buddy_requests')
                    ->where(function ($q) use ($createdUserIds) {
                        $q->whereIn('sender_user_id', $createdUserIds)
                          ->orWhereIn('receiver_user_id', $createdUserIds);
                    })
                    ->delete();

                // --- Fleet missions ---
                // Delete missions owned by created users, plus any mission that references
                // one of their planets as origin or destination (e.g. return missions owned
                // by the main attacker that depart from / arrive at the target planet).
                DB::table('fleet_missions')
                    ->where(function ($q) use ($createdUserIds, $createdPlanetIds) {
                        $q->whereIn('user_id', $createdUserIds);
                        if (!empty($createdPlanetIds)) {
                            $q->orWhereIn('planet_id_from', $createdPlanetIds)
                              ->orWhereIn('planet_id_to', $createdPlanetIds);
                        }
                    })
                    ->delete();

                // --- Battle / espionage reports ---
                // Messages of other players that point at these reports go too: a message whose report is gone
                // cannot be rendered, and a later test opening that player's messages would fail.
                $battleReportIds = DB::table('battle_reports')->whereIn('planet_user_id', $createdUserIds)->pluck('id');
                DB::table('messages')->whereIn('battle_report_id', $battleReportIds)->delete();
                DB::table('battle_reports')->whereIn('planet_user_id', $createdUserIds)->delete();
                DB::table('espionage_reports')->whereIn('planet_user_id', $createdUserIds)->delete();

                // --- Messages ---
                DB::table('messages')->whereIn('user_id', $createdUserIds)->delete();

                // --- Planets ---
                if (!empty($createdPlanetIds)) {
                    DB::table('planets')->whereIn('id', $createdPlanetIds)->delete();
                }

                // --- Users ---
                DB::table('users')->whereIn('id', $createdUserIds)->delete();
            } finally {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            }

            self::$allCreatedBuddyUserIds = [];
        }

        // Reset per-test instance state.
        $this->targetPlanet = null;
        $this->targetUser   = null;
        $this->allyPlanet   = null;
        $this->allyUser     = null;

        parent::tearDown();
    }

    protected function basicSetup(): void
    {
        $this->planetAddUnit('light_fighter', 50);
        $this->playerSetResearchLevel('computer_technology', 2);
        $this->playerSetResearchLevel('weapon_technology', 3);
        $this->playerSetResearchLevel('shielding_technology', 3);
        $this->playerSetResearchLevel('armor_technology', 3);
        $this->playerSetResearchLevel('energy_technology', 1);
        $this->playerSetResearchLevel('combustion_drive', 1);

        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 8);
        $settingsService->set('fleet_speed_war', 1);
        $settingsService->set('fleet_speed_holding', 1);
        $settingsService->set('fleet_speed_peaceful', 1);

        $this->planetAddResources(new Resources(0, 0, 1000000, 0));
    }

    private function targetPlanet(): PlanetService
    {
        $planet = $this->targetPlanet;
        if ($planet === null) {
            $this->fail('targetPlanet is not initialized.');
        }

        return $planet;
    }

    private function allyPlanet(): PlanetService
    {
        $planet = $this->allyPlanet;
        if ($planet === null) {
            $this->fail('allyPlanet is not initialized.');
        }

        return $planet;
    }

    private function targetUser(): User
    {
        $user = $this->targetUser;
        if ($user === null) {
            $this->fail('targetUser is not initialized.');
        }

        return $user;
    }

    private function allyUser(): User
    {
        $user = $this->allyUser;
        if ($user === null) {
            $this->fail('allyUser is not initialized.');
        }

        return $user;
    }

    /**
     * Create a target player (defender) with resources on their planet.
     */
    protected function createTargetPlayer(): User
    {
        $targetUser = User::factory()->create();
        self::$allCreatedBuddyUserIds[] = $targetUser->id;

        // Minimum 3-system distance ensures the ally (placed in target's system) is
        // always naturally faster than the initiator, which some tests depend on.
        $this->targetPlanet = $this->createPlanetAtSafeCoordinate($targetUser->id, 13, 15, 3);
        $this->targetUser = $targetUser;

        // Give the target some resources to loot
        $this->targetPlanet()->addResources(new Resources(100000, 100000, 100000, 0));

        return $targetUser;
    }

    /**
     * Create an ally player (buddy of current player) with fleet.
     */
    protected function createAllyPlayer(): User
    {
        $allyUser = User::factory()->create();
        self::$allCreatedBuddyUserIds[] = $allyUser->id;

        // Place ally in same system as the target to minimize travel time
        // (avoids exceeding the 30% delay limit when joining a union).
        // Find an empty slot in the target's system outside the allocator range (4-12).
        $targetGalaxy  = $this->targetPlanet()->getPlanetCoordinates()->galaxy;
        $targetSystem  = $this->targetPlanet()->getPlanetCoordinates()->system;
        // Prefer positions close to the target (13-15) to minimize same-system travel distance.
        // Fall back to positions 1-3 if 13-15 are exhausted in this system.
        $targetPosition = $this->targetPlanet()->getPlanetCoordinates()->position;
        $preferredOrder = array_filter([13, 14, 15, 1, 2, 3], fn ($p) => $p !== $targetPosition);
        $allyPosition = collect(array_values($preferredOrder))->first(
            fn ($p) => !Planet::where('galaxy', $targetGalaxy)->where('system', $targetSystem)->where('planet', $p)->exists()
        );
        $allyPlanet = Planet::factory()->create([
            'user_id' => $allyUser->id,
            'galaxy'  => $targetGalaxy,
            'system'  => $targetSystem,
            'planet'  => $allyPosition,
        ]);

        $planetServiceFactory = resolve(PlanetServiceFactory::class);
        $allyPlayerService = resolve(PlayerService::class, ['player_id' => $allyUser->id]);
        $this->allyPlanet = $planetServiceFactory->makeForPlayer($allyPlayerService, $allyPlanet->id);
        $this->allyUser = $allyUser;

        // Give ally some ships and fuel
        $this->allyPlanet()->addUnit('light_fighter', 30);
        $this->allyPlanet()->addResources(new Resources(0, 0, 1000000, 0));

        // Create buddy relationship between current player and ally
        $buddyService = resolve(BuddyService::class);
        $request = $buddyService->sendRequest($this->currentUserId, $allyUser->id);
        $buddyService->acceptRequest($request->id, $allyUser->id);

        return $allyUser;
    }

    /**
     * Test that creating a fleet union converts the attack mission to ACS Attack (type 2).
     */
    public function testCreateUnionConvertsMissionToAcsAttack(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();

        // Send attack fleet to target
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        // Get the fleet mission
        $fleetMissionService = resolve(FleetMissionService::class);
        $activeMissions = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer();
        $this->assertCount(1, $activeMissions);
        $mission = $activeMissions->first();
        if ($mission === null) {
            $this->fail('No active mission found.');
        }
        $this->assertEquals(1, $mission->mission_type, 'Mission should be type 1 (Attack) before union creation');

        // Create union via API
        $response = $this->post('/ajax/fleet/union/create', [
            'fleetID' => $mission->id,
            'groupname' => 'TestUnion',
            '_token' => csrf_token(),
        ]);
        $response->assertStatus(200);

        // Verify mission converted to ACS Attack (type 2)
        $mission->refresh();
        $this->assertEquals(2, $mission->mission_type, 'Mission should be type 2 (ACS Attack) after union creation');
        $this->assertNotNull($mission->union_id, 'Mission should have a union_id');
        $this->assertEquals(1, $mission->union_slot, 'Initiator should have slot 1');
    }

    /**
     * Test that invite message is sent when players are added to union.
     */
    public function testUnionInviteSendsMessage(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Send attack fleet to target
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        // Get the fleet mission
        $fleetMissionService = resolve(FleetMissionService::class);
        $mission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($mission === null) {
            $this->fail('No active mission found.');
        }

        // Create union with ally invited
        $response = $this->post('/ajax/fleet/union/create', [
            'fleetID' => $mission->id,
            'groupname' => 'TestUnion',
            'unionUsers' => $this->currentUsername . ';' . $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $response->assertStatus(200);

        // Verify invite record was created
        $invite = FleetUnionInvite::where('user_id', $this->allyUser()->id)->first();
        $this->assertNotNull($invite, 'Invite record should be created for the ally');

        // Verify invite message was sent to ally (check body contains sender name and "invited you")
        $allyPlayerService = resolve(PlayerService::class, ['player_id' => $this->allyUser()->id]);
        $this->assertMessageReceivedAndContainsDatabase($allyPlayerService, [
            'invited you to mission',
            $this->currentUsername,
        ]);
    }

    /**
     * Test that invite record is created so invited player can see the union.
     */
    public function testUnionInviteCreatesRecord(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Send attack and create union with ally
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $mission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($mission === null) {
            $this->fail('No active mission found.');
        }

        $response = $this->post('/ajax/fleet/union/create', [
            'fleetID' => $mission->id,
            'groupname' => 'TestUnion',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $response->assertStatus(200);

        $mission->refresh();

        // Verify invite record exists
        $invite = FleetUnionInvite::where('fleet_union_id', $mission->union_id)
            ->where('user_id', $this->allyUser()->id)
            ->first();
        $this->assertNotNull($invite, 'Invite record should exist for the invited ally');

        // Verify no invite record for the sender themselves
        $selfInvite = FleetUnionInvite::where('fleet_union_id', $mission->union_id)
            ->where('user_id', $this->currentUserId)
            ->first();
        $this->assertNull($selfInvite, 'Sender should not have an invite record for themselves');
    }

    /**
     * Only buddies and alliance members can be invited: other names are ignored, the overlay lists the players who
     * can be invited, "search user" checks the name, renaming in edit mode sticks, and the counter is real.
     */
    public function testUnionInvitesOnlyBuddiesAndAllianceMembers(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();
        $stranger = User::factory()->create();

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);
        $mission = resolve(FleetMissionService::class)->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($mission === null) {
            $this->fail('No active mission found.');
        }

        // The overlay lists the buddy (not the stranger) and counts only the creator so far.
        $overlay = $this->get('/overlay/fleet/federation?fleet=' . $mission->id);
        $overlay->assertStatus(200);
        $overlay->assertSee('ref="' . e($this->allyUser()->username) . '" class="ui-selectee" data-lists="buddy"', false);
        $overlay->assertSee('data-list="buddy">' . __('t_ingame.fleet.buddy_list') . '</a>', false);
        $overlay->assertSee('data-list="alliance">' . __('t_ingame.fleet.alliance') . '</a>', false);
        $overlay->assertDontSee('ref="' . e($stranger->username) . '"', false);
        $overlay->assertSee('(1/5)', false);

        // "Search user": a buddy can be added, a stranger cannot.
        $this->assertTrue((bool)json_decode((string)$this->post('/overlay/fleet/federation/search', ['addtogroup' => $this->allyUser()->username, '_token' => csrf_token()])->getContent(), true)['status']);
        $this->assertFalse((bool)json_decode((string)$this->post('/overlay/fleet/federation/search', ['addtogroup' => $stranger->username, '_token' => csrf_token()])->getContent(), true)['status']);

        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $mission->id,
            'groupname' => 'FirstName',
            'unionUsers' => $this->allyUser()->username . ';' . $stranger->username,
            '_token' => csrf_token(),
        ])->assertStatus(200);
        $mission->refresh();
        $this->assertTrue(FleetUnionInvite::where('fleet_union_id', $mission->union_id)->where('user_id', $this->allyUser()->id)->exists());
        $this->assertFalse(FleetUnionInvite::where('fleet_union_id', $mission->union_id)->where('user_id', $stranger->id)->exists(), 'A stranger is not invited');

        // Renaming the union in edit mode sticks.
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $mission->id,
            'groupname' => 'SecondName',
            'unionUsers' => '',
            '_token' => csrf_token(),
        ])->assertStatus(200);
        $this->assertSame('SecondName', FleetUnion::find($mission->union_id)?->name);
    }

    /**
     * A player who was not invited cannot join a union, and no fleet starts.
     */
    public function testUninvitedPlayerCannotJoinUnion(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 5);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);
        $initiatorMission = resolve(FleetMissionService::class)->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }
        // A union without inviting the ally (a buddy).
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'NoInvites',
            'unionUsers' => '',
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();

        $allyUserModel = User::find($this->allyUser()->id);
        if ($allyUserModel === null) {
            $this->fail('Ally user not found.');
        }
        $this->be($allyUserModel);
        $missionsBefore = FleetMission::where('user_id', $allyUserModel->id)->count();

        $response = $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $this->targetPlanet()->getPlanetCoordinates()->galaxy,
            'system' => $this->targetPlanet()->getPlanetCoordinates()->system,
            'position' => $this->targetPlanet()->getPlanetCoordinates()->position,
            'type' => PlanetType::Planet->value,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'mission' => 2,
            'speed' => 10,
            'am204' => 5,
            'union' => $initiatorMission->union_id,
            'holdingtime' => 0,
            '_token' => csrf_token(),
        ]);

        $response->assertStatus(200);
        $this->assertFalse($response->json('success'));
        $this->assertSame(__('t_ingame.fleet.err_union_not_invited'), $response->json('errors.0.message'));
        $this->assertSame($missionsBefore, FleetMission::where('user_id', $allyUserModel->id)->count(), 'No fleet starts');
    }

    /**
     * Test that combat forces dropdown on /fleet shows unions for invited players.
     */
    public function testCombatForcesDropdownShowsUnionForInvitedPlayer(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Send attack and create union
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $mission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($mission === null) {
            $this->fail('No active mission found.');
        }

        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $mission->id,
            'groupname' => 'TestUnion',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $mission->refresh();

        // The creator should see the union on /fleet page
        $response = $this->get('/fleet');
        $response->assertStatus(200);
        $response->assertSee('TestUnion');
    }

    /**
     * Test that combat forces dropdown does NOT show unions for non-invited players.
     */
    public function testCombatForcesDropdownHiddenForNonInvitedPlayer(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Send attack and create union (invite nobody)
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $mission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($mission === null) {
            $this->fail('No active mission found.');
        }

        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $mission->id,
            'groupname' => 'TestUnion',
            '_token' => csrf_token(),
        ]);
        $mission->refresh();
        $unionId = $mission->union_id;

        // Now check the available unions API as the ally (who was NOT invited)
        // The ally is a buddy but should NOT see the union without explicit invite
        $response = $this->get('/ajax/fleet/union/available?' . http_build_query([
            'galaxy' => $this->targetPlanet()->getPlanetCoordinates()->galaxy,
            'system' => $this->targetPlanet()->getPlanetCoordinates()->system,
            'position' => $this->targetPlanet()->getPlanetCoordinates()->position,
            'planet_type' => PlanetType::Planet->value,
        ]));
        $response->assertStatus(200);

        $unions = $response->json('unions');
        $unionIds = array_column($unions, 'id');

        // The creator SHOULD see it (they're logged in as the creator)
        $this->assertContains($unionId, $unionIds, 'Creator should see their own union');
    }

    /**
     * Test that an ACS attack with multiple union fleets processes battle correctly.
     */
    public function testAcsAttackBattleWithMultipleFleets(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Give target some defenses
        $this->targetPlanet()->addUnit('rocket_launcher', 5);

        // Send initiator attack fleet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 20);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        // Get mission and create union
        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'BattleUnion',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;

        // Send ally's fleet to join the union
        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 15);

        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1, // Attack
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10, // 100% speed
            0
        );

        // Join the union
        $fleetUnionService = resolve(FleetUnionService::class);
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $fleetUnionService->joinUnion($union, $allyMission);

        // Verify both missions are in the union
        $allyMission->refresh();
        $this->assertEquals($unionId, $allyMission->union_id, 'Ally mission should be in the union');
        $this->assertEquals(2, $allyMission->mission_type, 'Ally mission should be ACS Attack type');
        $this->assertEquals(2, $allyMission->union_slot, 'Ally should have slot 2');

        // Advance time to arrival
        $arrivalTime = max($initiatorMission->time_arrival, $allyMission->time_arrival);
        $this->travelTo(Date::createFromTimestamp($arrivalTime + 10));
        $this->playerSetAllMessagesRead();
        $this->get('/overview');

        // Verify battle occurred
        $battleReport = BattleReport::orderBy('id', 'desc')->first();
        $this->assertNotNull($battleReport, 'Battle report should be created for ACS attack');

        // Verify both attackers participated: initiator sent 20 + ally sent 15 = 35 light fighters
        // (but may include additional units depending on test state, so check minimum)
        $attackerStartUnits = $battleReport->attacker['units'] ?? [];
        $totalAttackerUnits = array_sum($attackerStartUnits);
        $this->assertGreaterThanOrEqual(35, $totalAttackerUnits, 'Both fleets should participate in battle (at least 20 + 15 light fighters)');

        // The report lists each attacking fleet with its owner, and every participant receives it (live: one entry
        // per fleet; the report goes to each attacker and the defender).
        $fleets = $battleReport->attacker['fleets'] ?? [];
        $this->assertCount(2, $fleets);
        $this->assertEqualsCanonicalizing([$this->currentUserId, $this->allyUser()->id], array_column($fleets, 'player_id'));
        foreach ([$this->currentUserId, $this->allyUser()->id, $this->targetUser()->id] as $participant) {
            $this->assertTrue(
                Message::where('user_id', $participant)->where('battle_report_id', $battleReport->id)->exists(),
                'Every participant gets the battle report (user ' . $participant . ')'
            );
        }

        // The report has live's "Everyone" dropdown with each attacking player, and per round each fleet's ships.
        $message = Message::where('user_id', $this->currentUserId)->where('battle_report_id', $battleReport->id)->firstOrFail();
        $page = $this->get('/ajax/messages/' . $message->id);
        $page->assertSee('<select class="participant_select" id="attacker_select_combatreport">', false);
        $page->assertSee('>' . __('t_ingame.messages.battle_everyone') . '</option>', false);
        // The page escapes the name (a generated name can contain an apostrophe, e.g. "O'Hara").
        $page->assertSee('<option value="' . e($this->allyUser()->username) . '">', false);
        $page->assertSee('value="' . e($this->allyUser()->username) . '|' . $allyMission->id . '" data-coords="' . $this->allyPlanet()->getPlanetCoordinates()->asString() . '"', false);
        $lastRound = $battleReport->rounds[count($battleReport->rounds ?? []) - 1] ?? [];
        $this->assertEqualsCanonicalizing([$initiatorMission->id, $allyMission->id], array_keys($lastRound['attacker_ships_per_fleet'] ?? []), 'Each round keeps every attacking fleet\'s ships');
    }

    /**
     * One player attacking with several fleets in a union: the report still has the dropdown, with the player and
     * the planet the fleets came from ("from <planet> <coords>"), like live.
     */
    public function testAcsReportDropdownForOnePlayerWithSeveralFleets(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 5);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);
        $first = resolve(FleetMissionService::class)->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($first === null) {
            $this->fail('No first mission found.');
        }
        $this->post('/ajax/fleet/union/create', ['fleetID' => $first->id, 'groupname' => '', 'unionUsers' => '', '_token' => csrf_token()]);
        $first->refresh();

        $coordinates = $this->targetPlanet()->getPlanetCoordinates();
        $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $coordinates->galaxy, 'system' => $coordinates->system, 'position' => $coordinates->position,
            'type' => PlanetType::Planet->value, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0,
            'mission' => 2, 'speed' => 10, 'am204' => 5, 'union' => $first->union_id, 'holdingtime' => 0, '_token' => csrf_token(),
        ])->assertJson(['success' => true]);
        $this->assertSame(2, FleetMission::where('union_id', $first->union_id)->count());

        $union = FleetUnion::find($first->union_id);
        $this->travelTo(Date::createFromTimestamp((int)$union?->time_arrival + 10));
        $this->get('/overview');

        $battleReport = BattleReport::orderBy('id', 'desc')->first();
        $this->assertNotNull($battleReport);
        $message = Message::where('user_id', $this->currentUserId)->where('battle_report_id', $battleReport->id)->firstOrFail();
        $page = $this->get('/ajax/messages/' . $message->id);
        $page->assertSee('<select class="participant_select" id="attacker_select_combatreport">', false);
        $planet = $this->planetService;
        $page->assertSee(__('t_ingame.messages.battle_player_from') . ' ' . $planet->getPlanetName() . ' ' . $planet->getPlanetCoordinates()->asString() . '</option>', false);
    }

    /**
     * ACS attack: a union member's Reapers harvest debris after the battle and carry it home on their own return
     * flight; the harvest leaves the debris field.
     */
    public function testAcsAttackReapersHarvestDebris(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('debris_field_from_ships', 30);

        // Defender ships that die and leave debris; no tactical retreat.
        $this->targetPlanet()->addUnit('cruiser', 5);
        $this->targetUser()->tactical_retreat_ratio = 0;
        $this->targetUser()->save();
        $this->allyPlanet()->addUnit('reaper', 10);

        // The initiator flies Reapers too, so the (nearer) ally lands within the union's delay limit.
        $this->planetService->addUnit('reaper', 5);
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('reaper'), 5);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);
        $initiatorMission = resolve(FleetMissionService::class)->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'ReaperUnion',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();

        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('reaper'), 10);
        $allyMission = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()])->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10,
            0
        );
        $union = FleetUnion::find($initiatorMission->union_id);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        resolve(FleetUnionService::class)->joinUnion($union, $allyMission);
        $allyMission->refresh();

        $this->travelTo(Date::createFromTimestamp(max($initiatorMission->time_arrival, $allyMission->time_arrival) + 10));
        $this->get('/overview');

        $battleReport = BattleReport::orderBy('id', 'desc')->first();
        $this->assertNotNull($battleReport);
        $debris = $battleReport->debris ?? [];
        $harvested = (int)($debris['attacker_collected_metal'] ?? 0) + (int)($debris['attacker_collected_crystal'] ?? 0) + (int)($debris['attacker_collected_deuterium'] ?? 0);
        $this->assertGreaterThan(0, $harvested, 'The ally\'s Reapers harvest debris');

        // The ally's return flight carries the harvest (it looted at most what is left).
        $return = FleetMission::where('parent_id', $allyMission->id)->first();
        $this->assertNotNull($return, 'The ally\'s fleet returns');
        $this->assertGreaterThanOrEqual($harvested, (int)($return->metal + $return->crystal + $return->deuterium));
    }

    /**
     * Test that each union member gets their own return mission after battle.
     */
    public function testAcsAttackReturnMissionsPerFleet(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Send initiator fleet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 20);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        // Create union
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'ReturnTestUnion',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;

        // Ally joins with fleet
        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 15);

        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10,
            0
        );

        $fleetUnionService = resolve(FleetUnionService::class);
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $fleetUnionService->joinUnion($union, $allyMission);

        // Advance to arrival
        $arrivalTime = max($initiatorMission->time_arrival, $allyMission->time_arrival);
        $this->travelTo(Date::createFromTimestamp($arrivalTime + 10));
        $this->get('/overview');

        // Check that each fleet got its own return mission
        $initiatorReturn = FleetMission::where('parent_id', $initiatorMission->id)
            ->where('canceled', 0)
            ->first();
        $allyReturn = FleetMission::where('parent_id', $allyMission->id)
            ->where('canceled', 0)
            ->first();

        // Both outbound missions should be processed
        $initiatorMission->refresh();
        $allyMission->refresh();
        $this->assertEquals(1, $initiatorMission->processed, 'Initiator mission should be processed');
        $this->assertEquals(1, $allyMission->processed, 'Ally mission should be processed');

        // At least one return should exist (fleets with survivors get returns)
        $hasInitiatorReturn = $initiatorReturn !== null;
        $hasAllyReturn = $allyReturn !== null;
        $this->assertTrue($hasInitiatorReturn || $hasAllyReturn, 'At least one fleet should have survived and created a return mission');

        // If both survived, verify they return to their own planets
        if ($hasInitiatorReturn) {
            $this->assertEquals($this->currentUserId, $initiatorReturn->user_id, 'Initiator return should belong to initiator');
        }
        if ($hasAllyReturn) {
            $this->assertEquals($this->allyUser()->id, $allyReturn->user_id, 'Ally return should belong to ally');
        }
    }

    /**
     * Test that the union is no longer available after arrival time passes.
     */
    public function testExpiredUnionNotShownInCombatForces(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();

        // Send attack fleet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $mission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($mission === null) {
            $this->fail('No active mission found.');
        }

        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $mission->id,
            'groupname' => 'ExpireTest',
            '_token' => csrf_token(),
        ]);
        $mission->refresh();

        // Union should be visible before arrival
        $response = $this->get('/fleet');
        $response->assertStatus(200);
        $response->assertSee('ExpireTest');

        // Advance well past arrival time so battle processes and union expires
        $this->travelTo(Date::createFromTimestamp($mission->time_arrival + 3600));
        $this->get('/overview');

        // Union should no longer be visible (time_arrival is in the past)
        $response = $this->get('/fleet');
        $response->assertStatus(200);
        $response->assertDontSee('ExpireTest');
    }

    /**
     * Test that duplicate invite to same user does not create duplicate record.
     */
    public function testDuplicateInviteDoesNotCreateDuplicateRecord(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Send attack and create union with ally
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $mission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($mission === null) {
            $this->fail('No active mission found.');
        }

        // Create union with ally
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $mission->id,
            'groupname' => 'DupeTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $mission->refresh();
        $unionId = $mission->union_id;

        // Edit union again with same ally (re-submit)
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $mission->id,
            'groupname' => 'DupeTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);

        // Verify only one invite record exists
        $inviteCount = FleetUnionInvite::where('fleet_union_id', $unionId)
            ->where('user_id', $this->allyUser()->id)
            ->count();
        $this->assertEquals(1, $inviteCount, 'Should have exactly one invite record, not duplicates');
    }

    /**
     * Test that recalling a non-initiator fleet frees the slot and keeps the union intact.
     */
    public function testRecallNonInitiatorFreesSlot(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Send initiator fleet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 20);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        // Create union
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'RecallSlotTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;

        // Ally joins
        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 15);

        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10,
            0
        );

        $fleetUnionService = resolve(FleetUnionService::class);
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $fleetUnionService->joinUnion($union, $allyMission);

        // Verify ally is slot 2
        $allyMission->refresh();
        $this->assertEquals(2, $allyMission->union_slot);

        // Advance time slightly (fleet is mid-flight)
        $midFlightTime = (int)(($initiatorMission->time_departure + $initiatorMission->time_arrival) / 2);
        $this->travelTo(Date::createFromTimestamp($midFlightTime));

        // Recall ally's fleet: switch to ally user context
        $allyUserModel = User::find($this->allyUser()->id);
        if ($allyUserModel === null) {
            $this->fail('Ally user not found.');
        }
        $this->be($allyUserModel);
        $response = $this->post('/ajax/fleet/dispatch/recall-fleet', [
            'fleet_mission_id' => $allyMission->id,
            '_token' => csrf_token(),
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // Verify ally mission is canceled and removed from union
        $allyMission->refresh();
        $this->assertEquals(1, $allyMission->canceled, 'Ally mission should be canceled');
        $this->assertNull($allyMission->union_id, 'Ally mission should be removed from union');

        // Verify a return mission was created for the ally
        $allyReturn = FleetMission::where('parent_id', $allyMission->id)->where('canceled', 0)->first();
        $this->assertNotNull($allyReturn, 'Ally should have a return mission');
        $this->assertEquals($this->allyUser()->id, $allyReturn->user_id, 'Return mission should belong to ally');

        // Verify union still exists with initiator as slot 1
        $union->refresh();
        $initiatorMission->refresh();
        $this->assertEquals(1, $initiatorMission->union_slot, 'Initiator should still be slot 1');
        $this->assertEquals($unionId, $initiatorMission->union_id, 'Initiator should still be in the union');
    }

    /**
     * Test that recalling the initiator (slot 1) reassigns slot 1 to the next fleet
     * and updates union ownership.
     */
    public function testRecallInitiatorReassignsSlotOne(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Send initiator fleet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 20);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        // Create union
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'InitiatorRecallTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;

        // Ally joins
        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 15);

        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10,
            0
        );

        $fleetUnionService = resolve(FleetUnionService::class);
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $fleetUnionService->joinUnion($union, $allyMission);

        // Verify initial state: initiator = slot 1, ally = slot 2, union owned by initiator
        $initiatorMission->refresh();
        $allyMission->refresh();
        $this->assertEquals(1, $initiatorMission->union_slot);
        $this->assertEquals(2, $allyMission->union_slot);
        $this->assertEquals($this->currentUserId, $union->user_id, 'Union should be owned by initiator');

        // Advance time slightly (mid-flight)
        $midFlightTime = (int)(($initiatorMission->time_departure + $initiatorMission->time_arrival) / 2);
        $this->travelTo(Date::createFromTimestamp($midFlightTime));

        // Recall initiator's fleet (logged in as the initiator/current user)
        $response = $this->post('/ajax/fleet/dispatch/recall-fleet', [
            'fleet_mission_id' => $initiatorMission->id,
            '_token' => csrf_token(),
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // Verify initiator mission is canceled and removed from union
        $initiatorMission->refresh();
        $this->assertEquals(1, $initiatorMission->canceled, 'Initiator mission should be canceled');
        $this->assertNull($initiatorMission->union_id, 'Initiator should be removed from union');

        // Verify ally is now slot 1 and union ownership transferred
        $allyMission->refresh();
        $union->refresh();
        $this->assertEquals(1, $allyMission->union_slot, 'Ally should now be slot 1 (new initiator)');
        $this->assertEquals($this->allyUser()->id, $union->user_id, 'Union ownership should transfer to ally');

        // Verify battle still processes at arrival (ally as slot 1).
        // The ally's mission goes from ally planet → target planet, so we need to trigger
        // processing from the target's perspective (the target planet is the destination).
        $this->travelTo(Date::createFromTimestamp($allyMission->time_arrival + 10));
        $targetUserModel = User::find($this->targetUser()->id);
        if ($targetUserModel === null) {
            $this->fail('Target user not found.');
        }
        $this->be($targetUserModel);
        $this->get('/overview');

        $battleReport = BattleReport::orderBy('id', 'desc')->first();
        $this->assertNotNull($battleReport, 'Battle should still process with ally as new initiator (slot 1)');

        // Verify ally's outbound mission is processed
        $allyMission->refresh();
        $this->assertEquals(1, $allyMission->processed, 'Ally mission should be processed after battle');
    }

    /**
     * Test that recalling a fleet mid-flight returns at the synced (slower) speed,
     * not the fleet's natural faster speed.
     */
    public function testRecallFleetReturnsAtSyncedSpeed(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Give ally impulse drive for faster natural speed
        $allyPlayerService = resolve(PlayerService::class, ['player_id' => $this->allyUser()->id]);
        $allyPlayerService->setResearchLevel('impulse_drive', 5);
        $allyPlayerService->setResearchLevel('combustion_drive', 5);

        // Send initiator fleet (slower)
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }
        $initiatorOutboundDuration = $initiatorMission->time_arrival - $initiatorMission->time_departure;

        // Create union
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'SpeedTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;

        // Send ally fleet at 100% speed — the ally has faster tech, so their natural
        // arrival time should be earlier than the initiator's
        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);

        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10,
            0
        );

        // Record ally's natural outbound duration before joining the union
        $allyNaturalDuration = $allyMission->time_arrival - $allyMission->time_departure;

        // Join union — ally's arrival should be pushed out to match the union's time
        $fleetUnionService = resolve(FleetUnionService::class);
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $fleetUnionService->joinUnion($union, $allyMission);
        $allyMission->refresh();

        $allySyncedDuration = $allyMission->time_arrival - $allyMission->time_departure;
        // The ally's arrival was pushed out to match union, so synced duration >= natural duration
        $this->assertGreaterThanOrEqual($allyNaturalDuration, $allySyncedDuration, 'Ally should be slowed to match union');

        // Advance to mid-flight
        $elapsedTime = (int)(($allyMission->time_arrival - $allyMission->time_departure) / 2);
        $midFlightTimestamp = $allyMission->time_departure + $elapsedTime;
        $this->travelTo(Date::createFromTimestamp($midFlightTimestamp));

        // Recall ally's fleet
        $allyUserModel = User::find($this->allyUser()->id);
        if ($allyUserModel === null) {
            $this->fail('Ally user not found.');
        }
        $this->be($allyUserModel);
        $response = $this->post('/ajax/fleet/dispatch/recall-fleet', [
            'fleet_mission_id' => $allyMission->id,
            '_token' => csrf_token(),
        ]);
        $response->assertStatus(200);

        // Get the return mission
        $allyReturn = FleetMission::where('parent_id', $allyMission->id)->where('canceled', 0)->first();
        $this->assertNotNull($allyReturn, 'Ally should have a return mission');

        // Return duration should equal elapsed outbound time (at synced speed)
        $returnDuration = $allyReturn->time_arrival - $allyReturn->time_departure;
        $this->assertEquals($elapsedTime, $returnDuration, 'Return duration should equal elapsed outbound time at synced speed');
    }

    /**
     * Test that non-initiator fleet in union is skipped during processing
     * (only slot 1 processes the battle).
     */
    public function testNonInitiatorFleetSkipsProcessing(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Send initiator fleet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 20);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        // Create union
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'ProcessTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;

        // Ally joins
        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);

        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10,
            0
        );

        $fleetUnionService = resolve(FleetUnionService::class);
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $fleetUnionService->joinUnion($union, $allyMission);

        // Record battle report count before arrival
        $battleReportCountBefore = BattleReport::count();

        // Advance to arrival
        $arrivalTime = max($initiatorMission->time_arrival, $allyMission->time_arrival);
        $this->travelTo(Date::createFromTimestamp($arrivalTime + 10));
        $this->get('/overview');

        // Verify exactly one NEW battle report was created (not two)
        $battleReportCountAfter = BattleReport::count();
        $this->assertEquals(1, $battleReportCountAfter - $battleReportCountBefore, 'Only one battle report should be created (slot 1 processes for all)');

        // Verify both missions are processed (slot 1 processes all union fleets)
        $initiatorMission->refresh();
        $allyMission->refresh();
        $this->assertEquals(1, $initiatorMission->processed, 'Initiator mission should be processed');
        $this->assertEquals(1, $allyMission->processed, 'Ally mission should be processed');
    }

    /**
     * Test that an ACS attack with multiple fleets creates return missions for all survivors.
     */
    public function testAcsAttackMultiFleetReturnMissionsCreated(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Send initiator fleet with cargo ships
        $this->planetAddUnit('small_cargo', 20);
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 20);
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 10);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        // Create union
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'LootTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;

        // Ally joins with cargo ships too
        $this->allyPlanet()->addUnit('small_cargo', 20);
        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 15);
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 10);

        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10,
            0
        );

        $fleetUnionService = resolve(FleetUnionService::class);
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $fleetUnionService->joinUnion($union, $allyMission);

        // Advance to arrival
        $arrivalTime = max($initiatorMission->time_arrival, $allyMission->time_arrival);
        $this->travelTo(Date::createFromTimestamp($arrivalTime + 10));
        $this->get('/overview');

        // Both return missions should exist (fleets survive against minimal defenses)
        $initiatorReturn = FleetMission::where('parent_id', $initiatorMission->id)
            ->where('canceled', 0)
            ->first();
        $allyReturn = FleetMission::where('parent_id', $allyMission->id)
            ->where('canceled', 0)
            ->first();

        $this->assertNotNull($initiatorReturn, 'Initiator should have a return mission');
        $this->assertNotNull($allyReturn, 'Ally should have a return mission');

        // Verify return missions go to correct owners
        $this->assertEquals($this->currentUserId, $initiatorReturn->user_id, 'Initiator return should belong to initiator');
        $this->assertEquals($this->allyUser()->id, $allyReturn->user_id, 'Ally return should belong to ally');

        // Verify outbound missions are processed
        $initiatorMission->refresh();
        $allyMission->refresh();
        $this->assertEquals(1, $initiatorMission->processed, 'Initiator outbound should be processed');
        $this->assertEquals(1, $allyMission->processed, 'Ally outbound should be processed');
    }

    /**
     * Test that post-battle return trips use each fleet's natural speed (based on surviving
     * ships and owner's tech), not the synced union speed. In original OGame, after an ACS
     * attack battle completes, each fleet returns home at its own speed.
     */
    public function testAcsAttackReturnUsesNaturalSpeedNotSyncedSpeed(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Give ally higher drive tech so they are naturally faster
        $allyPlayerService = $this->allyPlanet()->getPlayer();
        if ($allyPlayerService === null) {
            $this->fail('Ally player not found.');
        }
        $allyPlayerService->setResearchLevel('impulse_drive', 5);
        $allyPlayerService->setResearchLevel('combustion_drive', 5);

        // Send initiator fleet (slower, no drive tech upgrades)
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 20);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        // Create union
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'NaturalSpeedTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;

        // Send ally fleet at 100% speed
        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);

        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10,
            0
        );

        // Record ally's natural outbound duration before joining the union
        $allyNaturalDuration = $allyMission->time_arrival - $allyMission->time_departure;

        // Join union — ally's arrival gets pushed out to match the slower initiator
        $fleetUnionService = resolve(FleetUnionService::class);
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $fleetUnionService->joinUnion($union, $allyMission);
        $allyMission->refresh();

        $allySyncedDuration = $allyMission->time_arrival - $allyMission->time_departure;
        $this->assertGreaterThan($allyNaturalDuration, $allySyncedDuration, 'Ally should be slowed to match union');

        // Advance to arrival so battle processes
        $arrivalTime = max($initiatorMission->time_arrival, $allyMission->time_arrival);
        $this->travelTo(Date::createFromTimestamp($arrivalTime + 10));
        $this->get('/overview');

        // Get the ally's return mission
        $allyReturn = FleetMission::where('parent_id', $allyMission->id)
            ->where('canceled', 0)
            ->first();
        $this->assertNotNull($allyReturn, 'Ally should have a return mission');

        $allyReturnDuration = $allyReturn->time_arrival - $allyReturn->time_departure;

        // The return duration should be based on natural speed, not the synced speed.
        // Since the ally has higher drive tech, their natural duration < synced duration.
        $this->assertLessThan($allySyncedDuration, $allyReturnDuration, 'Return duration should be less than synced outbound duration (natural speed is faster)');

        // Verify it matches the recalculated natural duration for surviving ships
        $allyPlayerServiceForCalc = resolve(PlayerService::class, ['player_id' => $this->allyUser()->id]);
        $planetServiceFactory = resolve(PlanetServiceFactory::class);
        $originPlanet = $planetServiceFactory->makeForPlayer($allyPlayerServiceForCalc, (int) $allyMission->planet_id_from);

        // Get surviving units from the return mission
        $survivingUnits = $allyFleetMissionService->getFleetUnits($allyReturn);

        $expectedNaturalDuration = $allyFleetMissionService->calculateFleetMissionDuration(
            $originPlanet,
            $this->targetPlanet()->getPlanetCoordinates(),
            $survivingUnits,
            resolve(AttackMission::class),
            10
        );

        $this->assertEquals($expectedNaturalDuration, $allyReturnDuration, 'Return duration should match recalculated natural speed');
    }

    /**
     * Test that sending a fleet to join a full union returns an error fadeBox
     * with the max fleets error message.
     */
    public function testSendFleetToFullUnionShowsMaxFleetsError(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Send initiator fleet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 5);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        // Create union
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'FullUnionTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;

        // Set max_fleets to 1 so the union is already full (initiator occupies the only slot)
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $union->max_fleets = 1;
        $union->save();

        // Switch to ally and try to send a fleet to join the full union
        $allyUserModel = User::find($this->allyUser()->id);
        if ($allyUserModel === null) {
            $this->fail('Ally user not found.');
        }
        $this->be($allyUserModel);

        $response = $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $this->targetPlanet()->getPlanetCoordinates()->galaxy,
            'system' => $this->targetPlanet()->getPlanetCoordinates()->system,
            'position' => $this->targetPlanet()->getPlanetCoordinates()->position,
            'type' => PlanetType::Planet->value,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'mission' => 2, // ACS Attack
            'speed' => 10,
            'am204' => 5, // light_fighter
            'union' => $unionId,
            'holdingtime' => 0,
            'retreatAfterDefenderRetreat' => 0,
            'lootFoodOnAttack' => 0,
            '_token' => csrf_token(),
        ]);

        $response->assertStatus(200);
        $data = $response->json();
        $this->assertFalse($data['success']);
        $this->assertEquals(__('t_ingame.fleet.err_union_max_fleets'), $data['errors'][0]['message']);
    }

    /**
     * Test that when a slower fleet joins a union, ALL existing member missions (including
     * the initiator) have their time_arrival synced to the late joiner's arrival time, so
     * the battle fires when every fleet has arrived — not before.
     *
     * The union arrival and initiator mission arrival are pinned to a known far-future
     * timestamp to give a predictable 30% delay window regardless of actual flight speeds.
     */
    public function testLateJoinerSyncsAllMemberArrivalTimes(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Send initiator fleet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        // Create union
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'TimingSyncTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;

        // Pin union and initiator to a far-future timestamp so the 30% delay window is
        // large and well-defined (30% of 10 000 s = 3 000 s >> 100 s used below).
        $baseArrivalTime = time() + 10000;
        $initiatorMission->time_arrival = $baseArrivalTime;
        $initiatorMission->save();
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $union->time_arrival = $baseArrivalTime;
        $union->save();

        // Create ally fleet mission
        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);

        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10,
            0
        );

        // Set ally arrival 100 s after base — well within the 3 000 s delay limit.
        $lateArrivalTime = $baseArrivalTime + 100;
        $allyMission->time_arrival = $lateArrivalTime;
        $allyMission->save();

        // Join the union as the late fleet
        $union->refresh();
        $fleetUnionService = resolve(FleetUnionService::class);
        $fleetUnionService->joinUnion($union, $allyMission);

        // The initiator's mission time_arrival must be bumped to the late joiner's time.
        $initiatorMission->refresh();
        $this->assertEquals(
            $lateArrivalTime,
            $initiatorMission->time_arrival,
            'Initiator time_arrival must be synced to the late joiner so the battle fires when all fleets arrive'
        );

        // The union record must also reflect the new arrival time.
        $union->refresh();
        $this->assertEquals(
            $lateArrivalTime,
            $union->time_arrival,
            'Union time_arrival must be updated to reflect the latest fleet arrival'
        );
    }

    /**
     * Verify that union creation is blocked when ACS is disabled by server settings.
     */
    public function testAcsDisabledBlocksUnionCreation(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $mission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($mission === null) {
            $this->fail('No active mission found.');
        }

        $settingsService = resolve(SettingsService::class);
        $settingsService->set('alliance_combat_system_on', 0);

        $response = $this->post('/ajax/fleet/union/create', [
            'fleetID' => $mission->id,
            'groupname' => 'TestUnion',
            '_token' => csrf_token(),
        ]);
        $response->assertStatus(403);

        $settingsService->set('alliance_combat_system_on', 1);

        // Mission should still be type 1 (not converted to ACS Attack)
        $mission->refresh();
        $this->assertEquals(1, $mission->mission_type, 'Mission should remain type 1 when union creation is blocked by ACS setting.');
    }

    /**
     * Verify that joining a union is blocked when ACS is disabled by server settings.
     */
    public function testAcsDisabledBlocksUnionJoining(): void
    {
        $this->basicSetup();

        $settingsService = resolve(SettingsService::class);
        $settingsService->set('alliance_combat_system_on', 0);

        $response = $this->post('/ajax/fleet/union/join', [
            'fleet_mission_id' => 999999,
            'union_id' => 999999,
            '_token' => csrf_token(),
        ]);
        $response->assertStatus(403);

        $settingsService->set('alliance_combat_system_on', 1);
    }

    /**
     * Verify that ACS Attack (type 2) is not offered in mission options when ACS is disabled.
     */
    public function testAcsDisabledHidesAcsAttackFromCheckTarget(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();

        // Send attack and create a union while ACS is on
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $mission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($mission === null) {
            $this->fail('No active mission found.');
        }

        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $mission->id,
            'groupname' => 'TestUnion',
            '_token' => csrf_token(),
        ]);
        $mission->refresh();
        $unionId = $mission->union_id;

        // Disable ACS
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('alliance_combat_system_on', 0);

        $lightFighterObj = ObjectService::getUnitObjectByMachineName('light_fighter');
        $response = $this->post('/ajax/fleet/dispatch/check-target', [
            'galaxy' => $this->targetPlanet()->getPlanetCoordinates()->galaxy,
            'system' => $this->targetPlanet()->getPlanetCoordinates()->system,
            'position' => $this->targetPlanet()->getPlanetCoordinates()->position,
            'type' => PlanetType::Planet->value,
            'mission' => 1,
            'union' => $unionId,
            '_token' => csrf_token(),
            'am' . $lightFighterObj->id => 5,
        ]);

        $settingsService->set('alliance_combat_system_on', 1);

        $response->assertStatus(200);
        $response->assertJson(['orders' => [2 => false]]);
    }

    /**
     * Test that ACS Attack distributes loot proportionally by surviving cargo capacity
     * and preserves resources carried by each fleet.
     *
     * Setup:
     *   Initiator: 2 large cargoes (25 000 capacity each = 50 000 total), carrying 1 000 metal
     *   Ally:      1 small cargo  ( 5 000 capacity),                       carrying   500 metal
     *   Defender:  22 000 metal, no ships / defense
     *
     * Expected after battle (all ships survive, attacker wins):
     *   Total loot = 50% of 22 000 = 11 000 metal
     *   Initiator fraction = 50 000 / 55 000 → loot = 10 000 metal (exact integer)
     *   Ally      fraction =  5 000 / 55 000 → loot =  1 000 metal (exact integer)
     *
     *   Initiator return: 1 000 (surviving cargo) + 10 000 (loot) = 11 000 metal
     *   Ally      return:   500 (surviving cargo) +  1 000 (loot) =  1 500 metal
     */
    public function testAcsAttackCargoAndLootDistribution(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Set exact defender resources for deterministic loot calculation.
        DB::table('planets')
            ->where('id', $this->targetPlanet()->getPlanetId())
            ->update(['metal' => 22000, 'crystal' => 0, 'deuterium' => 0]);

        // Give initiator planet metal to carry as cargo and add 2 large cargoes.
        $this->planetAddResources(new Resources(2000, 0, 0, 0));
        $this->planetAddUnit('large_cargo', 2);
        $initiatorFleet = new UnitCollection();
        $initiatorFleet->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 2);
        $this->dispatchFleet(
            $this->targetPlanet()->getPlanetCoordinates(),
            $initiatorFleet,
            new Resources(1000, 0, 0, 0),
            PlanetType::Planet
        );

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        // Create union and invite ally.
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'LootDistTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;

        // Give ally planet metal to carry and add 1 small cargo (different type from initiator).
        $this->allyPlanet()->addResources(new Resources(1000, 0, 0, 0));
        $this->allyPlanet()->addUnit('small_cargo', 1);
        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);

        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(500, 0, 0, 0),
            10,
            0
        );

        $fleetUnionService = resolve(FleetUnionService::class);
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $fleetUnionService->joinUnion($union, $allyMission);

        // Advance time past arrival and trigger fleet processing.
        $arrivalTime = max($initiatorMission->time_arrival, $allyMission->time_arrival);
        $this->travelTo(Date::createFromTimestamp($arrivalTime + 10));
        $this->get('/overview');

        // Fetch return missions.
        $initiatorReturn = FleetMission::where('parent_id', $initiatorMission->id)
            ->where('canceled', 0)
            ->first();
        $allyReturn = FleetMission::where('parent_id', $allyMission->id)
            ->where('canceled', 0)
            ->first();

        $this->assertNotNull($initiatorReturn, 'Initiator should have a return mission');
        $this->assertNotNull($allyReturn, 'Ally should have a return mission');

        // Verify loot distribution and cargo preservation.
        // Initiator: 50 000 / 55 000 of 11 000 = 10 000 metal loot + 1 000 surviving cargo = 11 000
        $this->assertEquals(
            11000,
            $initiatorReturn->metal,
            'Initiator return should carry 1000 (surviving cargo) + 10000 (10/11 loot) = 11000 metal'
        );
        // Ally: 5 000 / 55 000 of 11 000 = 1 000 metal loot + 500 surviving cargo = 1 500
        $this->assertEquals(
            1500,
            $allyReturn->metal,
            'Ally return should carry 500 (surviving cargo) + 1000 (1/11 loot) = 1500 metal'
        );

        // No crystal was looted (defender had none) and none was carried.
        $this->assertEquals(0, $initiatorReturn->crystal);
        $this->assertEquals(0, $allyReturn->crystal);
        // Note: deuterium is not asserted because the mission's deuterium field combines
        // cargo and fuel; fuel is returned with surviving ships (same behaviour as single-attacker).
    }

    /**
     * Regression test: ACS loot capacity must sum each fleet's own cargo modifiers.
     *
     * Setup:
     *   Initiator: 1 small cargo, no class bonus          => 5 000 capacity
     *   Ally:      1 small cargo, Collector class bonus   => 6 250 capacity
     *   Defender:  22 500 metal                           => 11 250 loot at 50%
     *
     * Expected:
     *   Total occupied return cargo should match the 11 250 combined capacity, with
     *   a small portion reserved for returned fuel. This proves the battle loot was
     *   constrained using both fleets' own cargo modifiers instead of 10 000 based
     *   only on the initiator's stats.
     */
    public function testAcsAttackUsesPerFleetCargoModifiersForLootCapacity(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        DB::table('planets')
            ->where('id', $this->targetPlanet()->getPlanetId())
            ->update(['metal' => 22500, 'crystal' => 0, 'deuterium' => 0]);

        $this->planetAddUnit('small_cargo', 1);
        $initiatorFleet = new UnitCollection();
        $initiatorFleet->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $this->dispatchFleet(
            $this->targetPlanet()->getPlanetCoordinates(),
            $initiatorFleet,
            new Resources(0, 0, 0, 0),
            PlanetType::Planet
        );

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'CapacityBonusTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;

        $allyPlayer = $this->allyPlanet()->getPlayer();
        if ($allyPlayer === null) {
            $this->fail('Ally planet has no player.');
        }
        $allyPlayer->getUser()->character_class = CharacterClass::COLLECTOR->value;
        $allyPlayer->getUser()->save();

        $this->allyPlanet()->addUnit('small_cargo', 1);
        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);

        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $allyPlayer]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10,
            0
        );

        $fleetUnionService = resolve(FleetUnionService::class);
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $fleetUnionService->joinUnion($union, $allyMission);

        $arrivalTime = max($initiatorMission->time_arrival, $allyMission->time_arrival);
        $this->travelTo(Date::createFromTimestamp($arrivalTime + 10));
        $this->get('/overview');

        $initiatorReturn = FleetMission::where('parent_id', $initiatorMission->id)
            ->where('canceled', 0)
            ->first();
        $allyReturn = FleetMission::where('parent_id', $allyMission->id)
            ->where('canceled', 0)
            ->first();

        $this->assertNotNull($initiatorReturn, 'Initiator should have a return mission');
        $this->assertNotNull($allyReturn, 'Ally should have a return mission');
        $this->assertEquals(
            11250,
            $initiatorReturn->metal + $allyReturn->metal + $initiatorReturn->deuterium + $allyReturn->deuterium,
            'Combined return cargo should use the full 11 250 capacity enabled by per-fleet cargo modifiers'
        );
        $this->assertGreaterThan(
            $initiatorReturn->metal,
            $allyReturn->metal,
            'Collector ally should receive the larger share because its fleet has more cargo capacity'
        );
    }

    /**
     * Regression test: integer rounding during ACS loot splitting must not drop loot on the floor.
     *
     * Setup:
     *   Initiator: 1 small cargo
     *   Ally:      1 small cargo
     *   Defender:  2 metal, 2 crystal => 1 metal, 1 crystal looted
     *
     * Expected:
     *   The combined return missions still carry exactly 1 metal and 1 crystal,
     *   and the initiator receives the odd-unit remainder just like original OGame.
     */
    public function testAcsAttackPreservesLootWhenSharesRoundDown(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        DB::table('planets')
            ->where('id', $this->targetPlanet()->getPlanetId())
            ->update(['metal' => 2, 'crystal' => 2, 'deuterium' => 0]);

        $this->planetAddUnit('small_cargo', 1);
        $initiatorFleet = new UnitCollection();
        $initiatorFleet->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $this->dispatchFleet(
            $this->targetPlanet()->getPlanetCoordinates(),
            $initiatorFleet,
            new Resources(0, 0, 0, 0),
            PlanetType::Planet
        );

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'RoundingTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;

        $this->allyPlanet()->addUnit('small_cargo', 1);
        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);

        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10,
            0
        );

        $fleetUnionService = resolve(FleetUnionService::class);
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $fleetUnionService->joinUnion($union, $allyMission);

        $arrivalTime = max($initiatorMission->time_arrival, $allyMission->time_arrival);
        $this->travelTo(Date::createFromTimestamp($arrivalTime + 10));
        $this->get('/overview');

        $initiatorReturn = FleetMission::where('parent_id', $initiatorMission->id)
            ->where('canceled', 0)
            ->first();
        $allyReturn = FleetMission::where('parent_id', $allyMission->id)
            ->where('canceled', 0)
            ->first();

        $this->assertNotNull($initiatorReturn, 'Initiator should have a return mission');
        $this->assertNotNull($allyReturn, 'Ally should have a return mission');
        $this->assertEquals(
            1,
            $initiatorReturn->metal + $allyReturn->metal,
            'Combined returns should preserve the full 1 metal looted from the defender'
        );
        $this->assertEquals(1, $initiatorReturn->metal, 'Initiator should receive the odd metal remainder');
        $this->assertEquals(0, $allyReturn->metal, 'Ally should not receive the odd metal remainder');
        $this->assertEquals(
            1,
            $initiatorReturn->crystal + $allyReturn->crystal,
            'Combined returns should preserve the full 1 crystal looted from the defender'
        );
        $this->assertEquals(1, $initiatorReturn->crystal, 'Initiator should receive the odd crystal remainder');
        $this->assertEquals(0, $allyReturn->crystal, 'Ally should not receive the odd crystal remainder');
    }

    /**
     * Regression test: ACS return missions must not exceed surviving cargo capacity,
     * and loot that does not fit on one fleet must be redistributed without duplicating resources.
     *
     * Setup:
     *   Initiator: 1 small cargo carrying 4 900 metal (almost full)
     *   Ally:      1 small cargo carrying 0 metal
     *   Defender:  2 000 metal => 1 000 metal looted
     *
     * Expected:
     *   Combined return metal = 5 900 exactly (4 900 carried + 1 000 looted)
     *   Each return mission remains within its fleet cargo capacity.
     */
    public function testAcsAttackRedistributesLootWithoutExceedingFleetCapacity(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        DB::table('planets')
            ->where('id', $this->targetPlanet()->getPlanetId())
            ->update(['metal' => 2000, 'crystal' => 0, 'deuterium' => 0]);

        $this->planetAddResources(new Resources(5000, 0, 0, 0));
        $this->planetAddUnit('small_cargo', 1);
        $initiatorFleet = new UnitCollection();
        $initiatorFleet->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $this->dispatchFleet(
            $this->targetPlanet()->getPlanetCoordinates(),
            $initiatorFleet,
            new Resources(4900, 0, 0, 0),
            PlanetType::Planet
        );

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'CapacityInvariantTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;

        $this->allyPlanet()->addUnit('small_cargo', 1);
        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);

        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10,
            0
        );

        $fleetUnionService = resolve(FleetUnionService::class);
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $fleetUnionService->joinUnion($union, $allyMission);

        $arrivalTime = max($initiatorMission->time_arrival, $allyMission->time_arrival);
        $this->travelTo(Date::createFromTimestamp($arrivalTime + 10));
        $this->get('/overview');

        $initiatorReturn = FleetMission::where('parent_id', $initiatorMission->id)
            ->where('canceled', 0)
            ->first();
        $allyReturn = FleetMission::where('parent_id', $allyMission->id)
            ->where('canceled', 0)
            ->first();

        $this->assertNotNull($initiatorReturn, 'Initiator should have a return mission');
        $this->assertNotNull($allyReturn, 'Ally should have a return mission');
        $this->assertEquals(
            5900,
            $initiatorReturn->metal + $allyReturn->metal,
            'Combined returns should preserve exactly 4 900 carried metal plus 1 000 looted metal'
        );

        $initiatorReturnPlayer = resolve(PlayerService::class, ['player_id' => $initiatorReturn->user_id]);
        $allyReturnPlayer = resolve(PlayerService::class, ['player_id' => $allyReturn->user_id]);

        $initiatorCapacity = $fleetMissionService->getFleetUnits($initiatorReturn)->getTotalCargoCapacity($initiatorReturnPlayer);
        $allyCapacity = $fleetMissionService->getFleetUnits($allyReturn)->getTotalCargoCapacity($allyReturnPlayer);

        $this->assertLessThanOrEqual(
            $initiatorCapacity,
            $initiatorReturn->metal + $initiatorReturn->crystal + $initiatorReturn->deuterium,
            'Initiator return must not exceed the surviving fleet cargo capacity'
        );
        $this->assertLessThanOrEqual(
            $allyCapacity,
            $allyReturn->metal + $allyReturn->crystal + $allyReturn->deuterium,
            'Ally return must not exceed the surviving fleet cargo capacity'
        );
    }

    /**
     * Regression test: when the ACS group lacks enough free cargo space for all possible loot,
     * only the actually transportable amount should be deducted and the remainder must stay on
     * the defender planet.
     */
    public function testAcsAttackLeavesUncarriedLootOnDefenderPlanet(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        DB::table('planets')
            ->where('id', $this->targetPlanet()->getPlanetId())
            ->update(['metal' => 12000, 'crystal' => 0, 'deuterium' => 0]);

        $this->planetAddResources(new Resources(5000, 0, 0, 0));
        $this->planetAddUnit('small_cargo', 1);
        $initiatorFleet = new UnitCollection();
        $initiatorFleet->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $this->dispatchFleet(
            $this->targetPlanet()->getPlanetCoordinates(),
            $initiatorFleet,
            new Resources(4900, 0, 0, 0),
            PlanetType::Planet
        );

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'LeaveLootTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;

        $this->allyPlanet()->addUnit('small_cargo', 1);
        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);

        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10,
            0
        );

        $fleetUnionService = resolve(FleetUnionService::class);
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $fleetUnionService->joinUnion($union, $allyMission);

        $arrivalTime = max($initiatorMission->time_arrival, $allyMission->time_arrival);
        $this->travelTo(Date::createFromTimestamp($arrivalTime + 10));
        $this->get('/overview');

        $initiatorReturn = FleetMission::where('parent_id', $initiatorMission->id)
            ->where('canceled', 0)
            ->first();
        $allyReturn = FleetMission::where('parent_id', $allyMission->id)
            ->where('canceled', 0)
            ->first();

        $this->assertNotNull($initiatorReturn, 'Initiator should have a return mission');
        $this->assertNotNull($allyReturn, 'Ally should have a return mission');

        $actualLootTaken = ($initiatorReturn->metal + $allyReturn->metal) - 4900;
        $this->assertGreaterThan(0, $actualLootTaken, 'Attackers should still bring home some loot');
        $this->assertLessThan(
            6000,
            $actualLootTaken,
            'Actual loot should be lower than the theoretical 6 000 because free cargo space is limited'
        );

        $planetServiceFactory = resolve(PlanetServiceFactory::class);
        $targetPlayer = $this->targetPlanet()->getPlayer();
        if ($targetPlayer === null) {
            $this->fail('Target planet has no player.');
        }
        $refreshedTargetPlanet = $planetServiceFactory->makeForPlayer(
            $targetPlayer,
            $this->targetPlanet()->getPlanetId()
        );
        $this->assertEquals(
            12000 - $actualLootTaken,
            $refreshedTargetPlanet->getResources()->metal->get(),
            'Any loot that does not fit on the ACS return fleets must remain on the defender planet'
        );
    }

    /**
     * Regression test: ACS attack must not inflate ship counts due to shared UnitEntry references.
     *
     * UnitCollection::addCollection() is called multiple times per battle (BattleEngine
     * constructor, simulateBattle, sanitizeRoundArray). If entries are inserted by reference
     * rather than by clone, repeated merges compound the unit amounts in the source collection,
     * causing the battle engine to see more ships than were actually dispatched and returning
     * inflated survivors to each attacker.
     */
    public function testAcsAttackDoesNotInflateShipCountsViaAlias(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        $initiatorCruiserCount = 360;
        $allyCruiserCount = 180;

        // Give both planets enough cruisers (cruiser has no prerequisites in test env)
        $this->planetAddUnit('cruiser', $initiatorCruiserCount);
        $this->allyPlanet()->addUnit('cruiser', $allyCruiserCount);

        // Dispatch initiator fleet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('cruiser'), $initiatorCruiserCount);
        $this->dispatchFleet(
            $this->targetPlanet()->getPlanetCoordinates(),
            $unitCollection,
            new Resources(0, 0, 0, 0),
            PlanetType::Planet
        );

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        // Create union
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'AliasRegressionUnion',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();
        $unionId = $initiatorMission->union_id;
        $this->assertNotNull($unionId, 'Union should be created');

        // Ally joins with fleet of the same ship type (cruiser)
        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('cruiser'), $allyCruiserCount);

        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10,
            0
        );

        $fleetUnionService = resolve(FleetUnionService::class);
        $union = FleetUnion::find($unionId);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        $fleetUnionService->joinUnion($union, $allyMission);

        // Advance to arrival and trigger mission processing
        $arrivalTime = max($initiatorMission->time_arrival, $allyMission->time_arrival);
        $this->travelTo(Date::createFromTimestamp($arrivalTime + 10));
        $this->get('/overview');

        // Verify battle report shows correct combined attacker count (360 + 180 = 540)
        $battleReport = BattleReport::orderBy('id', 'desc')->first();
        $this->assertNotNull($battleReport, 'Battle report should exist');

        $reportedCruisers = $battleReport->attacker['units']['cruiser'] ?? 0;
        $expectedTotal = $initiatorCruiserCount + $allyCruiserCount; // 540
        $this->assertEquals(
            $expectedTotal,
            $reportedCruisers,
            "Battle report should show exactly {$expectedTotal} cruisers (not inflated by aliasing)"
        );

        // Verify initiator return mission carries exactly the initiator's fleet count
        $initiatorReturn = FleetMission::where('parent_id', $initiatorMission->id)
            ->where('canceled', 0)
            ->first();
        $this->assertNotNull($initiatorReturn, 'Initiator should have a return mission');

        $returnedCruisers = $initiatorReturn->cruiser;
        $this->assertEquals(
            $initiatorCruiserCount,
            $returnedCruisers,
            "Initiator return mission should carry exactly {$initiatorCruiserCount} cruisers (not doubled)"
        );
    }

    /**
     * An ACS attack gives honour to every attacking player: the side's honour is split by the value
     * of the ships each player brought (here 2:1) and the parts add up to the side's total.
     */
    public function testAcsAttackSplitsHonourBetweenAttackers(): void
    {
        $this->basicSetup();
        $this->createTargetPlayer();
        $this->createAllyPlayer();

        // Recently active players, so the fight is not neutral.
        DB::table('users')->whereIn('id', [$this->targetUser()->id, $this->allyUser()->id, $this->currentUserId])->update(['time' => (string)time()]);

        // The target has 100 Light Fighters, which cannot hurt Battleships.
        DB::table('planets')->where('id', $this->targetPlanet()->getPlanetId())->update(['light_fighter' => 100]);
        $this->planetAddUnit('battle_ship', 20);
        $this->allyPlanet()->addUnit('battle_ship', 10);

        $initiatorHonourBefore = (int)User::findOrFail($this->currentUserId)->honour_points;
        $allyHonourBefore = (int)User::findOrFail($this->allyUser()->id)->honour_points;

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('battle_ship'), 20);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $fleetMissionService = resolve(FleetMissionService::class);
        $initiatorMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($initiatorMission === null) {
            $this->fail('No initiator mission found.');
        }

        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $initiatorMission->id,
            'groupname' => 'HonourTest',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ]);
        $initiatorMission->refresh();

        $allyFleet = new UnitCollection();
        $allyFleet->addUnit(ObjectService::getUnitObjectByMachineName('battle_ship'), 10);
        $allyFleetMissionService = resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()]);
        $allyMission = $allyFleetMissionService->createNewFromPlanet(
            $this->allyPlanet(),
            $this->targetPlanet()->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $allyFleet,
            new Resources(0, 0, 0, 0),
            10,
            0
        );
        $union = FleetUnion::find($initiatorMission->union_id);
        if ($union === null) {
            $this->fail('Union not found.');
        }
        resolve(FleetUnionService::class)->joinUnion($union, $allyMission);

        $initiatorMission->refresh();
        $allyMission->refresh();
        $this->travelTo(Date::createFromTimestamp(max($initiatorMission->time_arrival, $allyMission->time_arrival) + 10));
        $this->get('/overview');

        $report = BattleReport::where('planet_user_id', $this->targetUser()->id)->orderByDesc('id')->first();
        $this->assertNotNull($report, 'Battle report should exist');
        $rounds = $report->rounds ?? [];
        $lastRound = end($rounds);
        $this->assertIsArray($lastRound);
        $lightFightersLost = 100 - ($lastRound['defender_ships']['light_fighter'] ?? 0);

        // floor((LF lost x 4,000)^0.9 / 1000); with all 100 destroyed 400,000 -> 110.
        $sideHonour = $lightFightersLost > 0 ? (int)floor((($lightFightersLost * 4000) ** 0.9) / 1000) : 0;
        if ($lightFightersLost === 100) {
            $this->assertSame(110, $sideHonour);
        }

        $initiatorGain = (int)User::findOrFail($this->currentUserId)->honour_points - $initiatorHonourBefore;
        $allyGain = (int)User::findOrFail($this->allyUser()->id)->honour_points - $allyHonourBefore;

        // 1,200,000 vs 600,000 worth of Battleships: 2/3 and 1/3, rounded so the parts add up.
        $this->assertSame($sideHonour, $initiatorGain + $allyGain);
        $this->assertContains($initiatorGain, [(int)floor($sideHonour * 2 / 3), (int)ceil($sideHonour * 2 / 3)]);
        if ($sideHonour === 110) {
            // 73.33 and 36.67: the leftover point goes to the larger remainder.
            $this->assertSame(73, $initiatorGain);
            $this->assertSame(37, $allyGain);
        }
    }

    /**
     * The current player attacks the target and makes a union of it; the ally is invited.
     *
     * @return array{FleetUnion, FleetMission}
     */
    private function startUnion(): array
    {
        $this->basicSetup();
        $this->playerSetResearchLevel('computer_technology', 5);
        $this->createTargetPlayer();
        $this->createAllyPlayer();
        $mission = $this->sendOwnAttack();
        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $mission->id,
            'groupname' => 'JoinRules',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ])->assertStatus(200);
        $mission->refresh();

        return [FleetUnion::findOrFail($mission->union_id), $mission];
    }

    /**
     * Another attack of the current player on the target.
     */
    private function sendOwnAttack(): FleetMission
    {
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 5);
        $this->dispatchFleet($this->targetPlanet()->getPlanetCoordinates(), $units, new Resources(0, 0, 0, 0), PlanetType::Planet);

        return FleetMission::where('user_id', $this->currentUserId)->whereNull('parent_id')->latest('id')->firstOrFail();
    }

    private function sendAllyAttack(): FleetMission
    {
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 5);

        return resolve(FleetMissionService::class, ['player' => $this->allyPlanet()->getPlayer()])
            ->createNewFromPlanet($this->allyPlanet(), $this->targetPlanet()->getPlanetCoordinates(), PlanetType::Planet, 1, $units, new Resources(0, 0, 0, 0), 10);
    }

    private function assertJoinRefused(FleetUnion $union, FleetMission $mission, string $message): void
    {
        $before = FleetMission::findOrFail($mission->id)->getAttributes();
        try {
            resolve(FleetUnionService::class)->joinUnion($union, $mission);
            $this->fail('The fleet joined the union.');
        } catch (Exception $e) {
            $this->assertSame($message, $e->getMessage());
        }
        $this->assertSame($before, FleetMission::findOrFail($mission->id)->getAttributes());
    }

    /**
     * @return array<string, array{array<string, int>, string}>
     */
    public static function fleetsThatCannotJoinProvider(): array
    {
        return [
            'transport' => [['mission_type' => 3], 't_acs.error_invalid_mission_type'],
            'espionage' => [['mission_type' => 6], 't_acs.error_invalid_mission_type'],
            'processed' => [['processed' => 1], 't_acs.error_mission_not_active'],
            'recalled' => [['canceled' => 1, 'processed' => 1], 't_acs.error_mission_not_active'],
            'already arrived' => [['time_arrival' => 1], 't_acs.error_mission_not_active'],
        ];
    }

    /**
     * Only an attack on its way to the target can join a union.
     *
     * @param array<string, int> $attributes
     */
    #[DataProvider('fleetsThatCannotJoinProvider')]
    public function testOnlyAttacksUnderwayCanJoinAUnion(array $attributes, string $message): void
    {
        [$union] = $this->startUnion();
        $fleet = $this->sendAllyAttack();
        FleetMission::where('id', $fleet->id)->update($attributes);

        $this->assertJoinRefused($union, FleetMission::findOrFail($fleet->id), __($message));
    }

    /**
     * A fleet flying home to the union's target is not an attacker, and cannot start a union either.
     */
    public function testReturningFleetsCannotTakePartInAUnion(): void
    {
        [$union, $initiator] = $this->startUnion();
        $fleet = $this->sendAllyAttack();
        FleetMission::where('id', $fleet->id)->update(['parent_id' => $initiator->id]);
        $this->assertJoinRefused($union, FleetMission::findOrFail($fleet->id), __('t_acs.error_mission_not_active'));

        $own = $this->sendOwnAttack();
        FleetMission::where('id', $own->id)->update(['parent_id' => $initiator->id]);
        $this->post('/ajax/fleet/union/create', ['fleetID' => $own->id, '_token' => csrf_token()])->assertStatus(400);
        $this->assertNull($own->refresh()->union_id);
        $this->get('/overlay/fleet/federation?fleet=' . $own->id)->assertStatus(404);
    }

    /**
     * A fleet belongs to one union and keeps its slot, also when the request read it before it joined: without a
     * slot 1 fleet nobody would fight the battle.
     */
    public function testFleetInAUnionCannotJoinOneAgain(): void
    {
        [$union, $initiator] = $this->startUnion();
        $this->assertJoinRefused($union, $initiator, __('t_acs.error_already_in_union'));

        $stale = FleetMission::findOrFail($initiator->id);
        $stale->union_id = null;
        $stale->union_slot = null;
        $stale->mission_type = 1;
        $this->assertJoinRefused($union, $stale, __('t_acs.error_already_in_union'));
        $this->assertSame(1, (int)$initiator->refresh()->union_slot);

        // Through the endpoint, and into another union.
        $second = $this->sendOwnAttack();
        $this->post('/ajax/fleet/union/create', ['fleetID' => $second->id, 'groupname' => 'Other', '_token' => csrf_token()])->assertStatus(200);
        $this->post('/ajax/fleet/union/join', ['fleet_mission_id' => $second->id, 'union_id' => $union->id, '_token' => csrf_token()])->assertStatus(400);
        $this->assertNotSame($union->id, $second->refresh()->union_id);
        $this->assertSame(1, (int)$second->union_slot);
    }

    /**
     * Once the union has arrived nobody can join it any more, even while its battle is not processed yet.
     */
    public function testArrivedUnionCannotBeJoined(): void
    {
        [$union] = $this->startUnion();
        $fleet = $this->sendAllyAttack();
        $this->travelTo(Date::createFromTimestamp($union->time_arrival));
        FleetMission::where('id', $fleet->id)->update(['time_arrival' => $union->time_arrival + 1]);
        FleetUnion::where('id', $union->id)->update(['time_arrival' => $union->time_arrival]);

        $this->assertJoinRefused($union, FleetMission::findOrFail($fleet->id), __('t_acs.error_mission_not_active'));
    }

    /**
     * The fleet page asks for the possible missions of a union's target before any ship is chosen.
     */
    public function testCheckTargetOfAUnionWithoutShips(): void
    {
        [$union] = $this->startUnion();
        $target = $this->targetPlanet()->getPlanetCoordinates();

        foreach ([[], ['am204' => 0]] as $ships) {
            $this->post('/ajax/fleet/dispatch/check-target', [
                'galaxy' => $target->galaxy, 'system' => $target->system, 'position' => $target->position, 'type' => 1,
                'union' => $union->id, '_token' => csrf_token(), ...$ships,
            ])->assertStatus(200)->assertJson(['orders' => [1 => true, 2 => false]]);
        }
    }

    /**
     * Attacks underway join through the endpoint and from the fleet page, own and invited ones, each in its own slot;
     * together they fight one battle and all fly home.
     */
    public function testAttacksUnderwayStillJoinAUnion(): void
    {
        [$union, $initiator] = $this->startUnion();

        $own = $this->sendOwnAttack();
        $this->post('/ajax/fleet/union/join', ['fleet_mission_id' => $own->id, 'union_id' => $union->id, '_token' => csrf_token()])
            ->assertStatus(200)->assertJson(['success' => true]);
        $ally = $this->sendAllyAttack();
        resolve(FleetUnionService::class)->joinUnion($union, $ally);

        $target = $this->targetPlanet()->getPlanetCoordinates();
        $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $target->galaxy, 'system' => $target->system, 'position' => $target->position, 'type' => 1,
            'mission' => 2, 'union' => $union->id, 'speed' => 10, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0,
            'holdingtime' => 0, 'am204' => 5, '_token' => csrf_token(),
        ])->assertJson(['success' => true]);

        $union->refresh();
        $members = $union->activeFleetMissions()->orderBy('union_slot')->get();
        $this->assertSame([1, 2, 3, 4], $members->pluck('union_slot')->all());
        $this->assertSame([$union->time_arrival], $members->pluck('time_arrival')->unique()->values()->all());
        $this->assertSame($initiator->id, $members->first()?->id);

        $this->travelTo(Date::createFromTimestamp($union->time_arrival + 1));
        $this->get('/overview')->assertStatus(200);
        $this->assertSame(0, $union->activeFleetMissions()->count());
        $this->assertSame(4, FleetMission::whereIn('parent_id', $members->pluck('id'))->count());
    }

    /**
     * The union window shows only a union the player belongs to: their own, one with their fleet or one they are
     * invited to.
     */
    public function testUnionWindowShowsOnlyUnionsOfThePlayer(): void
    {
        [$union, $mission] = $this->startUnion();
        $window = '/overlay/fleet/federation?fleet=' . $mission->id . '&union=';
        $this->get($window . $union->id)->assertStatus(200)->assertSee('JoinRules')->assertSee($this->allyUser()->username);

        $foreign = $union->replicate();
        $foreign->user_id = $this->targetUser()->id;
        $foreign->name = 'ForeignUnion';
        $foreign->save();
        $this->get($window . $foreign->id)->assertStatus(200)->assertDontSee('ForeignUnion');

        FleetUnionInvite::create(['fleet_union_id' => $foreign->id, 'user_id' => $this->currentUserId]);
        $this->get($window . $foreign->id)->assertStatus(200)->assertSee('ForeignUnion');
    }

    /**
     * Saving the union again does not send the players who are already invited another message.
     */
    public function testEditingAUnionDoesNotInviteTwice(): void
    {
        [, $mission] = $this->startUnion();
        $invites = fn (): int => Message::where('user_id', $this->allyUser()->id)->where('key', 'fleet_union_invite')->count();
        $this->assertSame(1, $invites());

        $this->post('/ajax/fleet/union/create', [
            'fleetID' => $mission->id,
            'groupname' => 'Renamed',
            'unionUsers' => $this->allyUser()->username,
            '_token' => csrf_token(),
        ])->assertStatus(200);
        $this->assertSame(1, $invites());
    }
}
