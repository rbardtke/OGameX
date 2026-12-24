<?php

namespace Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use OGame\GameConstants\DirectiveConstants;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Models\UserDirectiveChapter;
use OGame\Models\UserDirectiveTask;
use OGame\Services\DirectiveService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Directives (live's guided tasks): Directive I – A Sound Economy, behind the admin setting.
 */
class DirectivesTest extends IsolatedAccountTestCase
{
    private function enable(bool $scale = false): void
    {
        $settings = resolve(SettingsService::class);
        $settings->set('directives_enabled', 1);
        $settings->set('directives_scale_economy', $scale ? 1 : 0);
    }

    public function testOffByDefault(): void
    {
        $this->get('/overlay/directives')->assertStatus(404);
        $this->get('/overview')->assertStatus(200)->assertDontSee('id="ipimenucomponent"', false);
    }

    /**
     * The overview lists Directive I's tasks; opening it completes Welcome Cadet!, whose 500 Dark Matter can be
     * collected once.
     */
    public function testOverviewAndWelcomeCadet(): void
    {
        $this->enable();
        $this->get('/overview')->assertStatus(200)->assertSee('id="ipimenucomponent"', false);

        $this->get('/overlay/directives')->assertStatus(200)
            ->assertSee('Directive I – A Sound Economy')
            ->assertSee('Welcome Cadet!')
            ->assertSee('Storage and capacity')
            ->assertSee('Open the mission overview')
            ->assertSee('data-taskid="5001" data-state="completed"', false)
            ->assertSee('Claim All');

        $dm = (int)User::where('id', $this->currentUserId)->value('dark_matter');
        $this->get('/ajax/directives/collect-task?ajax=1&taskId=5001')->assertStatus(200)->assertSee('"success":true', false);
        $this->assertSame($dm + 500, (int)User::where('id', $this->currentUserId)->value('dark_matter'));

        // Collected once only.
        $this->get('/ajax/directives/collect-task?ajax=1&taskId=5001')->assertSee('"success":false', false);
        $this->get('/overlay/directives')->assertSee('data-taskid="5001" data-state="collected"', false);
    }

    /**
     * A building level completes its mission; the reward goes to the current planet, times the economy speed when
     * the admin setting asks for it.
     */
    public function testBuildingMissionAndEconomyScaling(): void
    {
        $this->enable(true);
        resolve(SettingsService::class)->set('economy_speed', 4);
        $this->planetSetObjectLevel('metal_mine', 1);

        $this->get('/overlay/directives')->assertSee('data-taskid="5002" data-state="completed"', false);
        $metal = (float)Planet::where('id', $this->planetService->getPlanetId())->value('metal');
        $this->get('/ajax/directives/collect-task?ajax=1&taskId=5002')->assertSee('"success":true', false);
        $this->assertEqualsWithDelta($metal + 200, (float)Planet::where('id', $this->planetService->getPlanetId())->value('metal'), 1.0);
    }

    /**
     * Setting the Metal Mine to 90% on the Resources settings page does the Resource settings mission; 100%
     * afterwards does Further increase Metal Mine production. Tasks not done can be tracked.
     */
    public function testProductionSettingsAndTracking(): void
    {
        $this->enable();
        $this->get('/ajax/directives/track?ajax=1&taskId=5005')->assertSee('"title":"Set the performance of your Metal Mine to 90%"', false);
        $this->get('/overview')->assertSee('Set the performance of your Metal Mine to 90%');

        $this->post(route('resources.settingsUpdate'), ['_token' => csrf_token(), 'last1' => 9]);
        $this->get('/overlay/directives')
            ->assertSee('data-taskid="5005" data-state="completed"', false)
            ->assertSee('data-taskid="5007" data-state="none"', false);
        $this->post(route('resources.settingsUpdate'), ['_token' => csrf_token(), 'last1' => 10]);
        $this->get('/overlay/directives')->assertSee('data-taskid="5007" data-state="completed"', false);
    }

    /**
     * Directive II – The First Ship: opening the Small Cargo tech tree, research and ship missions, an alliance,
     * renaming the home planet and sending a buddy request.
     */
    public function testDirectiveTwoMissions(): void
    {
        $this->enable();
        $this->get('/overlay/directives?chapter=2')->assertStatus(200)
            ->assertSee('Directive II – The First Ship')
            ->assertSee('Open the tech tree for Small Cargos')
            ->assertSee('Research Combustion Drive to level 2')
            ->assertSee('Produce 1x Small Cargo')
            ->assertSee('data-taskid="5014" data-state="none"', false)
            ->assertSee('data-taskid="5021" data-state="none"', false);

        // Small Cargo: object 202.
        $this->get('/ajax/techtree?object_id=202&tab=1')->assertStatus(200);
        $this->playerSetResearchLevel('energy_technology', 1);
        $this->planetAddUnit('small_cargo', 1);
        $this->post('ajax/planet-abandon/rename', ['_token' => csrf_token(), 'newPlanetName' => 'Homeworld']);
        $receiver = $this->createForeignPlanet()->getPlayer();
        $this->assertNotNull($receiver);
        $this->post('/buddies/send-request', ['_token' => csrf_token(), 'receiver_id' => $receiver->getId()])->assertJson(['success' => true]);

        $this->get('/overlay/directives?chapter=2')
            ->assertSee('data-taskid="5014" data-state="completed"', false)
            ->assertSee('data-taskid="5016" data-state="completed"', false)
            ->assertSee('data-taskid="5017" data-state="none"', false)
            ->assertSee('data-taskid="5020" data-state="completed"', false)
            ->assertSee('data-taskid="5022" data-state="completed"', false)
            ->assertSee('data-taskid="5023" data-state="completed"', false)
            ->assertSee('/img/objects/units/small_cargo_small.jpg', false);
    }

    /**
     * Directive III – Knowledge Is Power: tearing a building down, recalling a fleet, a fleet with resources to
     * position 16 and spying on a player are missions; live's labels Track Mission and Collect reward.
     */
    public function testDirectiveThreeMissions(): void
    {
        $this->enable();
        $this->get('/overlay/directives?chapter=3')->assertStatus(200)
            ->assertSee('Directive III – Knowledge Is Power')
            ->assertSee('Tear down Fusion Reactor')
            ->assertSee('Send a “Travel” mission with resources to position 16')
            ->assertSee('Track Mission')
            ->assertSee('Collect reward');

        // A fleet sent and recalled.
        $this->planetAddUnit('small_cargo', 1);
        $this->planetAddResources(new \OGame\Models\Resources(0, 0, 10000, 0));
        $target = $this->createForeignPlanet()->getPlanetCoordinates();
        $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $target->galaxy, 'system' => $target->system, 'position' => $target->position,
            'type' => 1, 'mission' => 3, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0,
            'holdingtime' => 0, 'speed' => 10, 'am202' => 1, '_token' => csrf_token(),
        ])->assertJson(['success' => true]);
        $mission = \OGame\Models\FleetMission::where('user_id', $this->currentUserId)->latest('id')->firstOrFail();
        resolve(\OGame\Services\FleetMissionService::class)->cancelMission($mission);

        $directives = resolve(DirectiveService::class);
        $directives->recordEvent($this->currentUserId, 'teardown', 'fusion_plant');
        $directives->recordEvent($this->currentUserId, 'spy_player');
        $this->get('/overlay/directives?chapter=3')
            ->assertSee('data-taskid="5026" data-state="completed"', false)
            ->assertSee('data-taskid="5030" data-state="completed"', false)
            ->assertSee('data-taskid="5031" data-state="none"', false)
            ->assertSee('data-taskid="5032" data-state="completed"', false);
    }

    /**
     * Directive IV – Deep Space: founding and renaming a colony and building on it; the colony task pays a Colony
     * Ship.
     */
    public function testDirectiveFourColony(): void
    {
        $this->enable();
        $colony = $this->createPlanetAtSafeCoordinate($this->currentUserId);
        $colony->setObjectLevel(1, 2);

        $this->get('/overlay/directives?chapter=4')->assertStatus(200)
            ->assertSee('Directive IV – Deep Space')
            ->assertSee('Upgrade Metal Mine on a colonised planet to level 2')
            ->assertSee('Complete an expedition with Small Cargo ships')
            ->assertSee('/img/objects/units/colony_ship_small.jpg', false)
            ->assertSee('data-taskid="5038" data-state="completed"', false);

        $before = (int)Planet::where('id', $this->planetService->getPlanetId())->value('colony_ship');
        $this->get('/ajax/directives/collect-task?ajax=1&taskId=5038')->assertSee('"success":true', false)->assertSee('Colony Ship: 1');
        $this->assertSame($before + 1, (int)Planet::where('id', $this->planetService->getPlanetId())->value('colony_ship'));

        // Renaming the colony.
        $this->get('/overview?cp=' . $colony->getPlanetId());
        $this->post('ajax/planet-abandon/rename', ['_token' => csrf_token(), 'newPlanetName' => 'Colony']);
        $this->get('/overlay/directives?chapter=4')->assertSee('data-taskid="5039" data-state="completed"', false);
    }

    /**
     * Directive V – Securing the Borders: defences count like ships; live's mission texts name Weapons and Shielding
     * Technology.
     */
    public function testDirectiveFive(): void
    {
        $this->enable();
        $this->planetAddUnit('rocket_launcher', 1);
        $this->playerSetResearchLevel('weapon_technology', 1);
        $this->get('/overlay/directives?chapter=5')->assertStatus(200)
            ->assertSee('Directive V – Securing the Borders')
            ->assertSee('Produce 1x Rocket Launcher')
            ->assertSee('Research Weapons Technology to level 1')
            ->assertSee('Research Shielding Technology to level 1')
            ->assertSee('data-taskid="5043" data-state="completed"', false)
            ->assertSee('data-taskid="5050" data-state="completed"', false)
            ->assertSee('data-taskid="5052" data-state="none"', false);
    }

    /**
     * Directive VII – Further Tips: a Recycler, recycling, a character class and the merchant. Directive VIII (Orion)
     * is not listed while Orion is off.
     */
    public function testDirectiveSevenAndOrionGate(): void
    {
        $this->enable();
        $this->planetAddUnit('recycler', 1);
        $directives = resolve(DirectiveService::class);
        $directives->recordEvent($this->currentUserId, 'recycle');
        $directives->recordEvent($this->currentUserId, 'merchant');

        $this->get('/overlay/directives?chapter=7')->assertStatus(200)
            ->assertSee('Directive VII – Further Tips')
            ->assertSee('Earn resources by recycling a debris field')
            ->assertSee('data-taskid="5067" data-state="completed"', false)
            ->assertSee('data-taskid="5068" data-state="completed"', false)
            ->assertSee('data-taskid="5070" data-state="completed"', false);

        $this->assertArrayNotHasKey(8, $directives->chapters());
        $this->get('/overlay/directives?chapter=8')->assertSee('Directive I – A Sound Economy');
    }

    /**
     * Directive VI – Alien Life: lifeform missions, and artefacts found on discovery missions counted up to 200.
     */
    public function testDirectiveSixLifeforms(): void
    {
        $this->enable();
        $directives = resolve(DirectiveService::class);
        $this->assertArrayHasKey(6, $directives->chapters());
        $directives->recordEvent($this->currentUserId, 'artefacts_found', '', 150);
        $this->get('/overlay/directives?chapter=6')->assertStatus(200)
            ->assertSee('Directive VI – Alien Life')
            ->assertSee('Upgrade the Biosphere Farm lifeform building to level 22')
            ->assertSee('Find 200 Artefacts on discovery missions')
            ->assertSee('data-taskid="5064" data-state="none"', false);
        $directives->recordEvent($this->currentUserId, 'artefacts_found', '', 50);
        $this->get('/overlay/directives?chapter=6')->assertSee('data-taskid="5064" data-state="completed"', false);
    }

    /**
     * Claim All needs every task done; it pays the tasks not collected and the directive's reward.
     */
    public function testClaimAll(): void
    {
        $this->enable();
        $this->get('/ajax/directives/collect-chapter?ajax=1&chapterId=1')->assertSee('"success":false', false);

        foreach (['metal_mine' => 7, 'crystal_mine' => 5, 'deuterium_synthesizer' => 5, 'solar_plant' => 20, 'metal_store' => 1, 'crystal_store' => 1, 'deuterium_store' => 1] as $building => $level) {
            $this->planetSetObjectLevel($building, $level);
        }
        $directives = resolve(DirectiveService::class);
        $directives->recordEvent($this->currentUserId, 'percent', 'metal_mine', 90);
        $directives->recordEvent($this->currentUserId, 'percent', 'metal_mine', 100);

        $dm = (int)User::where('id', $this->currentUserId)->value('dark_matter');
        $this->get('/overlay/directives')->assertStatus(200);
        $this->get('/ajax/directives/collect-chapter?ajax=1&chapterId=1')->assertSee('"success":true', false);

        // Welcome Cadet!'s 500 and the directive's 1,000 Dark Matter.
        $this->assertSame($dm + 1500, (int)User::where('id', $this->currentUserId)->value('dark_matter'));
        $this->assertTrue(UserDirectiveChapter::where('user_id', $this->currentUserId)->where('chapter_id', 1)->exists());
        $this->assertSame(0, $directives->collectableCount($this->currentUserId, 1));
        $this->get('/ajax/directives/collect-chapter?ajax=1&chapterId=1')->assertSee('"success":false', false);
        $this->assertCount(13, DirectiveConstants::CHAPTERS[1]['tasks']);
    }

    /**
     * Two first events of a task at the same time: the one that comes second finds the row it wanted to create.
     */
    public function testFirstEventWhileAnotherOneCreatesTheRow(): void
    {
        $this->enable();
        $queries = 0;
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            // The first query loads the player's rows, the second one looks for the row of the task.
            if (str_contains($query->sql, 'user_directive_tasks') && ++$queries === 2) {
                DB::table('user_directive_tasks')->insert(['user_id' => $this->currentUserId, 'task_id' => 5001, 'done_actions' => '[7]']);
            }
        });

        resolve(DirectiveService::class)->recordEvent($this->currentUserId, 'open_overview');

        $row = UserDirectiveTask::where('user_id', $this->currentUserId)->where('task_id', 5001)->sole();
        $this->assertSame([0, 7], $row->done_actions);
    }
}
