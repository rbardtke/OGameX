<?php

namespace Modules\AdminPanel\Tests\Feature;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Date;
use Modules\AdminPanel\Support\ItemPicker;
use OGame\Enums\Officer;
use OGame\Models\DarkMatterTransaction;
use OGame\Models\User;
use OGame\Services\ItemService;
use OGame\Services\ModuleSlotService;
use OGame\Services\UniverseRewardsService;
use Tests\IsolatedAccountTestCase;

/**
 * The Admin Panel module: admin-only pages, player search and actions, the Dark Matter log and its links.
 */
class AdminPanelTest extends IsolatedAccountTestCase
{
    private string $statusesFile;

    /**
     * Enable the module in a throwaway status file before the application boots (see the HelloWorld module test).
     */
    public function createApplication(): Application
    {
        $trackedFile = dirname(__DIR__, 4) . '/tests/modules_statuses.json';
        $statuses = json_decode((string)file_get_contents($trackedFile), true);
        $statuses['AdminPanel'] = true;

        $this->statusesFile = sys_get_temp_dir() . '/modules_statuses_' . uniqid('', true) . '.json';
        file_put_contents($this->statusesFile, json_encode($statuses, JSON_PRETTY_PRINT));
        putenv('MODULES_STATUSES_FILE=' . $this->statusesFile);
        $_ENV['MODULES_STATUSES_FILE'] = $_SERVER['MODULES_STATUSES_FILE'] = $this->statusesFile;

        return parent::createApplication();
    }

    protected function setUp(): void
    {
        ModuleSlotService::resetSlots();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        ModuleSlotService::resetSlots();
        if (is_file($this->statusesFile)) {
            unlink($this->statusesFile);
        }
        putenv('MODULES_STATUSES_FILE');
        $_ENV['MODULES_STATUSES_FILE'] = $_SERVER['MODULES_STATUSES_FILE'] = 'tests/modules_statuses.json';
        parent::tearDown();
    }

    private function makeAdmin(): void
    {
        $this->artisan('ogamex:admin:assign-role', ['username' => $this->currentUsername]);
        // Log in again so the request sees the new role.
        $this->actingAs(User::findOrFail($this->currentUserId));
    }

    public function testOnlyAdminsCanOpenThePanel(): void
    {
        $this->get(route('adminpanel.dashboard'))->assertStatus(302);

        $this->makeAdmin();
        $this->get(route('adminpanel.dashboard'))->assertOk()->assertSee('Admin Panel')->assertSee('Players');
    }

    public function testPanelIsLinkedFromTheAdminBarAndModulesPage(): void
    {
        $this->makeAdmin();
        $this->get('/overview')->assertSee(route('adminpanel.dashboard'), false);
        $this->get(route('admin.modules.index'))->assertSee(route('adminpanel.dashboard'), false);
    }

    public function testPlayerSearchAndPage(): void
    {
        $this->makeAdmin();
        $other = User::factory()->create(['username' => 'PanelTarget' . uniqid()]);

        $this->get(route('adminpanel.players', ['q' => $other->username]))->assertOk()->assertSee($other->username);
        $this->get(route('adminpanel.players.show', $other->id))->assertOk()->assertSee($other->email);
    }

    public function testAdjustDarkMatterAndOfficers(): void
    {
        $this->makeAdmin();
        $other = User::factory()->create();
        $start = (int)$other->fresh()?->dark_matter;

        $this->post(route('adminpanel.players.darkmatter', $other->id), ['_token' => csrf_token(), 'amount' => 5000, 'reason' => 'gift'])
            ->assertRedirect(route('adminpanel.players.show', $other->id));
        $this->assertSame($start + 5000, (int)$other->fresh()?->dark_matter);
        $this->post(route('adminpanel.players.darkmatter', $other->id), ['_token' => csrf_token(), 'amount' => -2500]);
        $this->assertSame($start + 2500, (int)$other->fresh()?->dark_matter);
        $this->assertSame(2, DarkMatterTransaction::where('user_id', $other->id)->where('type', 'admin_adjustment')->count());

        // Removing more than the player has is refused.
        $this->post(route('adminpanel.players.darkmatter', $other->id), ['_token' => csrf_token(), 'amount' => -($start + 999999)])->assertSessionHas('error');
        $this->assertSame($start + 2500, (int)$other->fresh()?->dark_matter);

        $this->post(route('adminpanel.players.officers', $other->id), ['_token' => csrf_token(), 'officer' => 'all', 'days' => 7]);
        $fresh = $other->fresh();
        foreach (Officer::cases() as $officer) {
            $this->assertEquals(Date::now()->addDays(7)->timestamp, $fresh?->{$officer->expiryColumn()}?->timestamp);
        }
        $this->post(route('adminpanel.players.officers', $other->id), ['_token' => csrf_token(), 'officer' => 'geologist', 'days' => 0]);
        $this->assertNull($other->fresh()?->officer_geologist_until);
    }

    public function testDarkMatterLog(): void
    {
        $this->makeAdmin();
        $other = User::factory()->create(['dark_matter' => 0]);
        $this->post(route('adminpanel.players.darkmatter', $other->id), ['_token' => csrf_token(), 'amount' => 777, 'reason' => 'log check']);

        $this->get(route('adminpanel.darkmatter', ['type' => 'admin_adjustment', 'player' => $other->username]))
            ->assertOk()->assertSee($other->username)->assertSee('+777')->assertSee('log check');
    }

    public function testClassicPagesOpenInThePanelAndSaveBackToIt(): void
    {
        $this->makeAdmin();
        foreach (array_keys(\Modules\AdminPanel\Support\ClassicPages::available()) as $page) {
            $this->get(route('adminpanel.page', ['page' => $page]))->assertOk();
        }

        $response = $this->post(route('admin.rules.update'), [
            '_token' => csrf_token(),
            '_panel_page' => 'rules',
            'rules_content' => 'Panel rules',
            'legal_content' => '',
            'privacy_policy_content' => '',
            'terms_content' => '',
            'contact_content' => '',
        ]);
        $response->assertRedirect(route('adminpanel.page', ['page' => 'rules']));
        $this->get(route('adminpanel.page', ['page' => 'rules']))->assertSee('Panel rules');

        // Without the panel field the classic page keeps its own redirect.
        $this->post(route('admin.rules.update'), ['_token' => csrf_token(), 'rules_content' => 'x'])
            ->assertRedirect(route('admin.rules.index'));
    }

    public function testServerSettingsPageShowsAdminsPlayAsNormalPlayers(): void
    {
        $this->makeAdmin();
        $this->get(route('adminpanel.page', ['page' => 'server-settings']))->assertOk()
            ->assertSee(__('t_ingame.admin.admins_play_as_normal_players'))
            ->assertSee('name="admins_play_as_normal_players"', false);
    }

    public function testRewardPagesUseSearchablePickersInsteadOfFullItemLists(): void
    {
        $this->makeAdmin();
        $tier = resolve(UniverseRewardsService::class)->config()['tiers'][0];
        $reward = $tier['rewards'][0];

        $page = $this->get(route('adminpanel.page', ['page' => 'universe-rewards']))->assertOk();
        // One option list for the page, no dropdown with every item in each row.
        $page->assertSee('<script type="application/json" id="picker-rewards">', false);
        $page->assertSee('<script type="application/json" id="picker-targets">', false);
        $page->assertDontSee('<option value="item:', false);
        // Each row keeps its saved choice in the field the form sends.
        $page->assertSee('name="tiers[0][rewards][0][reward]" value="' . $reward['kind'] . ':' . $reward['ref'] . '"', false);

        // Commanding Staff rows and days can be added in the browser.
        $page->assertSee('<template id="tplStaffRow">', false)->assertSee('<template id="tplDay">', false)
            ->assertSee('name="day_count" value="7"', false)->assertSee('name="tiers[__T__][staff][__R__][reward]"', false);

        $shop = $this->get(route('adminpanel.page', ['page' => 'artefact-shop']))->assertOk();
        $shop->assertSee('<template id="tplBonusRow">', false)->assertSee('name="tiers[0][bonus][0][ref]"', false);
        $shop->assertSee('<script type="application/json" id="picker-items">', false);
        $shop->assertSee('data-picker="items"', false);
        $this->assertSame(0, substr_count((string)$shop->getContent(), '<option'));
    }

    public function testItemPickerOptionsCarryCategoryAndPicture(): void
    {
        $ref = resolve(ItemService::class)->refs()[0];
        $options = ItemPicker::fromRewards(['dark_matter:' => 'Dark Matter', 'officer:commander' => 'Commander', 'item:' . $ref => 'Some item']);

        $this->assertSame('Officers', $options[1]['c']);
        $this->assertSame('item:' . $ref, $options[2]['v']);
        $this->assertStringStartsWith('/img/item-images/', $options[2]['i']);
        $this->assertSame(['dark_matter:' => 'Dark Matter', 'officer:commander' => 'Commander', 'item:' . $ref => 'Some item'], ItemPicker::labels($options));

        $objects = ItemPicker::fromObjects(['light_fighter' => 'Light Fighter', 'rocket_launcher' => 'Rocket Launcher', 'metal_mine' => 'Metal Mine']);
        $this->assertSame(['Ships', 'Defence', 'Buildings'], array_column($objects, 'c'));
    }

    public function testSwitchingThePanelOffLeadsToTheClassicModulesPage(): void
    {
        $this->makeAdmin();

        // Another module: back to the panel, as always.
        $this->post(route('admin.modules.toggle'), ['module' => 'HelloWorld', '_panel_page' => 'modules'])
            ->assertRedirect(route('adminpanel.page', ['page' => 'modules']));
        // The panel's own pages do not exist on the next request.
        $this->post(route('admin.modules.toggle'), ['module' => 'AdminPanel', '_panel_page' => 'modules'])
            ->assertRedirect(route('admin.modules.index'));
    }

    public function testServerSettingsErrorShowsInThePanel(): void
    {
        $this->makeAdmin();
        $page = route('adminpanel.page', ['page' => 'server-settings']);

        $this->from($page)->post(route('admin.serversettings.update'), ['_panel_page' => 'server-settings', 'battle_engine' => ''])->assertRedirect($page);
        $this->get($page)->assertOk()->assertSee('Battle Engine field is required');
    }

    public function testLongRewardsEventSendsItsTasksAsOneField(): void
    {
        $this->makeAdmin();
        $page = $this->get(route('adminpanel.page', ['page' => 'universe-rewards']))->assertOk();

        $page->assertSee("e.formData.set('days_json'", false)->assertSee('id="rewardsForm"', false);
        // Reset is a form of its own: it does not come after hundreds of other fields.
        $page->assertSee('form="rewardsResetForm"', false);
        $this->assertMatchesRegularExpression('~id="rewardsResetForm">\s*<input[^>]*name="_token"[^>]*>\s*<input[^>]*name="_panel_page" value="universe-rewards">\s*<input type="hidden" name="reset" value="1">\s*</form>~', (string)$page->getContent());
    }
}
