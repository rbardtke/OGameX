<?php

namespace Tests\Feature;

use OGame\GameConstants\DirectiveConstants;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Models\UserDirectiveChapter;
use OGame\Services\DirectiveService;
use OGame\Services\SettingsService;
use Tests\AccountTestCase;

/**
 * Directives (live's guided tasks): Directive I – A Sound Economy, behind the admin setting.
 */
class DirectivesTest extends AccountTestCase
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
        $this->assertSame(0, $directives->collectableCount($this->currentUserId));
        $this->get('/ajax/directives/collect-chapter?ajax=1&chapterId=1')->assertSee('"success":false', false);
        $this->assertCount(13, DirectiveConstants::CHAPTERS[1]['tasks']);
    }
}
