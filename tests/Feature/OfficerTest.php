<?php

namespace Tests\Feature;

use Exception;
use Illuminate\Support\Facades\Date;
use OGame\Enums\Officer;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\AllianceClassService;
use OGame\Services\BuildingQueueService;
use OGame\Services\ObjectService;
use OGame\Services\OfficerHireService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Per-user officer state with expiry, and the admin setter on the developer shortcuts page.
 */
class OfficerTest extends IsolatedAccountTestCase
{
    protected bool $hireCommander = false;

    private function makeAdmin(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $user->assignRole('admin');
        $this->actingAs($user);
    }

    private function player(): PlayerService
    {
        return resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
    }

    public function testOfficersInactiveByDefault(): void
    {
        $player = $this->player();

        foreach (Officer::cases() as $officer) {
            $this->assertFalse($player->hasOfficer($officer));
            $this->assertNull($player->getOfficerExpiry($officer));
        }
        $this->assertFalse($player->hasCommandingStaff());
    }

    public function testOfficerActiveUntilExpiry(): void
    {
        $player = $this->player();
        $player->setOfficerUntil(Officer::GEOLOGIST, Date::now()->addHour());

        $this->assertTrue($player->hasGeologist());
        $this->assertFalse($player->hasEngineer());

        $this->travel(59)->minutes();
        $this->assertTrue($this->player()->hasGeologist());

        $this->travel(2)->minutes();
        $this->assertFalse($this->player()->hasGeologist());
    }

    public function testCommandingStaffNeedsAllFiveOfficers(): void
    {
        $player = $this->player();
        foreach ([Officer::COMMANDER, Officer::ADMIRAL, Officer::ENGINEER, Officer::GEOLOGIST] as $officer) {
            $player->setOfficerUntil($officer, Date::now()->addDay());
        }
        $this->assertFalse($player->hasCommandingStaff());

        $player->setOfficerUntil(Officer::TECHNOCRAT, Date::now()->addDay());
        $this->assertTrue($player->hasCommandingStaff());

        $player->setOfficerUntil(Officer::ADMIRAL, null);
        $this->assertFalse($player->hasCommandingStaff());
    }

    public function testAdminCanHireAndDismissOfficers(): void
    {
        $this->makeAdmin();

        $response = $this->post(route('admin.developershortcuts.update'), [
            '_token' => csrf_token(),
            'officer_engineer' => '1',
            'officer_days' => 7,
        ]);
        $response->assertRedirect();

        $player = $this->player();
        $this->assertTrue($player->hasEngineer());
        $this->assertFalse($player->hasGeologist());
        $this->assertEquals(Date::now()->addDays(7)->timestamp, $player->getOfficerExpiry(Officer::ENGINEER)?->timestamp);

        $this->post(route('admin.developershortcuts.update'), [
            '_token' => csrf_token(),
            'officer_all' => '1',
            'officer_days' => 3,
        ])->assertRedirect();
        $this->assertTrue($this->player()->hasCommandingStaff());

        $this->post(route('admin.developershortcuts.update'), [
            '_token' => csrf_token(),
            'officer_engineer' => '1',
            'officer_days' => 0,
        ])->assertRedirect();
        $player = $this->player();
        $this->assertFalse($player->hasEngineer());
        $this->assertTrue($player->hasGeologist());
    }

    public function testHiringEngineerRecalculatesPlanetEnergy(): void
    {
        $this->makeAdmin();
        $this->planetSetObjectLevel('solar_plant', 10);

        $planet = $this->player()->planets->current();
        $planet->updateResourceProductionStats();
        $energyWithout = $planet->energyProduction()->get();

        $this->post(route('admin.developershortcuts.update'), [
            '_token' => csrf_token(),
            'officer_engineer' => '1',
            'officer_days' => 7,
        ])->assertRedirect();

        // Solar plant 10: floor(20 * 10 * 1.1^10) = 518; Engineer +10%: floor(518 * 1.1) = 569.
        $this->assertEquals(518, $energyWithout);
        $this->assertEquals(569, $this->player()->planets->current()->energyProduction()->get());
    }

    public function testAdmiralAndCommandingStaffAddFleetSlots(): void
    {
        $player = $this->player();
        $base = $player->getFleetSlotsMax();

        $player->setOfficerUntil(Officer::ADMIRAL, Date::now()->addDay());
        $this->assertSame($base + 2, $this->player()->getFleetSlotsMax());

        foreach ([Officer::COMMANDER, Officer::ENGINEER, Officer::GEOLOGIST, Officer::TECHNOCRAT] as $officer) {
            $player->setOfficerUntil($officer, Date::now()->addDay());
        }
        $this->assertSame($base + 3, $this->player()->getFleetSlotsMax());
    }

    public function testTechnocratAndCommandingStaffAddEspionageLevels(): void
    {
        $classes = resolve(AllianceClassService::class);
        $player = $this->player();
        $base = $classes->getEffectiveEspionageLevel($player);

        $player->setOfficerUntil(Officer::TECHNOCRAT, Date::now()->addDay());
        $this->assertSame($base + 2, $classes->getEffectiveEspionageLevel($this->player()));

        foreach ([Officer::COMMANDER, Officer::ADMIRAL, Officer::ENGINEER, Officer::GEOLOGIST] as $officer) {
            $player->setOfficerUntil($officer, Date::now()->addDay());
        }
        $this->assertSame($base + 3, $classes->getEffectiveEspionageLevel($this->player()));
    }

    public function testHeaderAndOfficersPageShowHiredOfficers(): void
    {
        $response = $this->get('/overview');
        $response->assertOk();
        $this->assertStringNotContainsString('tooltipHTML on geologist', (string)$response->getContent());
        $response->assertSee('<div id="officers" class=" fright">', false);

        $this->player()->setOfficerUntil(Officer::GEOLOGIST, Date::now()->addDay());
        $response = $this->get('/overview');
        $response->assertSee('tooltipHTML on geologist', false);
        $response->assertSee('<div id="officers" class="one fright">', false);
        $response->assertSee('openDetail=5', false);

        $player = $this->player();
        foreach ([Officer::COMMANDER, Officer::ADMIRAL, Officer::ENGINEER, Officer::TECHNOCRAT] as $officer) {
            $player->setOfficerUntil($officer, Date::now()->addDay());
        }
        $this->get('/overview')->assertSee('<div id="officers" class="all fright">', false);
        $this->get('/premium')->assertOk()->assertSee(Date::now()->addDay()->format('d.m.y H:i'))->assertSee('<li class="allOfficers on">', false);
    }

    public function testBuildingQueueNeedsCommander(): void
    {
        $this->planetAddResources(new Resources(1_000_000, 1_000_000, 1_000_000, 0));
        $queue = resolve(BuildingQueueService::class);
        $planet = $this->player()->planets->current();
        $metal = ObjectService::getObjectByMachineName('metal_mine')->id;
        $crystal = ObjectService::getObjectByMachineName('crystal_mine')->id;

        // Without the Commander only the building under construction fits.
        $queue->add($planet, $metal);
        $this->assertTrue($queue->retrieveQueue($planet)->isQueueFull());
        try {
            $queue->add($planet, $crystal);
            $this->fail('A second building was queued without the Commander.');
        } catch (Exception $e) {
            $this->assertSame('Maximum number of items already in queue.', $e->getMessage());
        }

        // With the Commander the queue holds 5.
        $this->player()->setOfficerUntil(Officer::COMMANDER, Date::now()->addDay());
        $planet = $this->player()->planets->current();
        $queue->add($planet, $crystal);
        $this->assertCount(2, $queue->retrieveQueue($planet)->queue);
        $this->assertFalse($queue->retrieveQueue($planet)->isQueueFull());
    }

    public function testResearchQueueNeedsCommander(): void
    {
        $this->planetSetObjectLevel('research_lab', 5);
        $this->planetAddResources(new Resources(1_000_000, 1_000_000, 1_000_000, 0));
        $queue = resolve(ResearchQueueService::class);
        $player = $this->player();
        $planet = $player->planets->current();

        $queue->add($player, $planet, ObjectService::getObjectByMachineName('energy_technology')->id);
        $this->assertTrue($queue->retrieveQueue($planet)->isQueueFull());

        $player->setOfficerUntil(Officer::COMMANDER, Date::now()->addDay());
        $player = $this->player();
        $planet = $player->planets->current();
        $this->assertFalse($queue->retrieveQueue($planet)->isQueueFull());
        $queue->add($player, $planet, ObjectService::getObjectByMachineName('computer_technology')->id);
        $this->assertCount(2, $queue->retrieveQueue($planet)->queue);
    }

    public function testHireOfficerWithDarkMatter(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $user->dark_matter = 200_000;
        $user->save();

        $this->post(route('premium.hire'), ['_token' => csrf_token(), 'officer' => 'geologist', 'duration' => 'week', 'detail' => 5])
            ->assertRedirect(route('premium.index', ['openDetail' => 5]));
        $player = $this->player();
        $this->assertTrue($player->hasGeologist());
        $this->assertSame(200_000 - 12_500, $player->getDarkMatter());
        $this->assertEquals(Date::now()->addDays(7)->timestamp, $player->getOfficerExpiry(Officer::GEOLOGIST)?->timestamp);

        // A second hire adds to the running period.
        $this->post(route('premium.hire'), ['_token' => csrf_token(), 'officer' => 'geologist', 'duration' => 'week', 'detail' => 5]);
        $this->assertEquals(Date::now()->addDays(14)->timestamp, $this->player()->getOfficerExpiry(Officer::GEOLOGIST)?->timestamp);

        // Not enough Dark Matter: nothing changes.
        $this->post(route('premium.hire'), ['_token' => csrf_token(), 'officer' => 'commanding_staff', 'duration' => 'three_months', 'detail' => 12])
            ->assertSessionHas('error');
        $this->assertFalse($this->player()->hasCommandingStaff());
        $this->assertSame(200_000 - 25_000, $this->player()->getDarkMatter());

        // The Commanding Staff hires all five.
        $this->post(route('premium.hire'), ['_token' => csrf_token(), 'officer' => 'commanding_staff', 'duration' => 'week', 'detail' => 12]);
        $player = $this->player();
        $this->assertTrue($player->hasCommandingStaff());
        $this->assertSame(200_000 - 25_000 - 31_500, $player->getDarkMatter());
        $this->assertEquals(Date::now()->addDays(21)->timestamp, $player->getOfficerExpiry(Officer::GEOLOGIST)?->timestamp);
        $this->assertEquals(Date::now()->addDays(7)->timestamp, $player->getOfficerExpiry(Officer::ADMIRAL)?->timestamp);

        $this->get(route('premium.index', ['openDetail' => 5]))->assertOk()->assertSee('officerHireDetail5', false)->assertSee('1 Week for<br>12,500<br>Dark Matter', false)->assertSee('Still active for more than 21 days');
    }

    public function testHireUsesTheAdminPrice(): void
    {
        resolve(SettingsService::class)->set(OfficerHireService::settingKey('admiral', 'week'), 7777);
        $user = User::findOrFail($this->currentUserId);
        $user->dark_matter = 10_000;
        $user->save();

        $this->get(route('premium.index'))->assertSee('1 Week for<br>7,777<br>Dark Matter', false);
        $this->post(route('premium.hire'), ['_token' => csrf_token(), 'officer' => 'admiral', 'duration' => 'week', 'detail' => 3]);
        $this->assertTrue($this->player()->hasAdmiral());
        $this->assertSame(10_000 - 7_777, $this->player()->getDarkMatter());
    }

    /**
     * A hire adds to what the officer has now, not to what the player had when the request started: two hires at the
     * same moment give both periods, and the Dark Matter one of them paid is gone for the other.
     */
    public function testHireAddsToWhatAnotherRequestHired(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $user->dark_matter = 20_000;
        $user->save();
        $hire = resolve(OfficerHireService::class);
        [$first, $second, $third] = [$this->player(), $this->player(), $this->player()];

        $hire->hire($first, 'admiral', 'week');
        $hire->hire($second, 'admiral', 'week');
        $this->assertEquals(Date::now()->addDays(14)->timestamp, $this->player()->getOfficerExpiry(Officer::ADMIRAL)?->timestamp);
        $this->assertEquals(Date::now()->addDays(14)->timestamp, $second->getOfficerExpiry(Officer::ADMIRAL)?->timestamp);
        $this->assertSame(10_000, $second->getDarkMatter());

        try {
            $hire->hire($third, 'geologist', 'week');
            $this->fail('The Dark Matter is spent.');
        } catch (Exception $e) {
            $this->assertSame(__('t_ingame.premium.hire_not_enough_dm'), $e->getMessage());
        }
        $this->assertFalse($this->player()->hasGeologist());
        $this->assertSame(10_000, $this->player()->getDarkMatter());
    }

    /**
     * The hire form is sent once per page: a second click on the button does nothing.
     */
    public function testHireFormIsSentOnce(): void
    {
        $this->get(route('premium.index'))->assertOk()->assertSee('if (hireSent) { return; }', false);
    }
}
