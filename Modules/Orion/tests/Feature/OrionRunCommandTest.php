<?php

namespace Modules\Orion\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\SettingsService;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * The dev fast-forward run of Orion (ogamex:dev:orion-run).
 */
class OrionRunCommandTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    /**
     * The Orion module's tests run with the module enabled (it is off by default).
     *
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['Orion' => true];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $settings = resolve(SettingsService::class);
        $settings->set('economy_speed', 1);

        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        $this->planetAddUnit('large_cargo', 3000);
        $this->planetAddResources(new Resources(0, 0, 50_000_000, 0));
        // Six offers a scan, so a delivery the cargo fleet can do turns up quickly.
        User::where('id', $this->currentUserId)->update(['lithium' => 1_000_000, 'orion_extra_scan_results' => 3]);
    }

    /**
     * One mission is played to its end: Lithium paid for the scans and claims only, the rewards delivered,
     * the fleet home, and everything dated before now.
     */
    public function testRunPlaysAMissionAndCommits(): void
    {
        $crystalBefore = (float)Planet::where('id', $this->planetService->getPlanetId())->value('crystal');
        $metalBefore = (float)Planet::where('id', $this->planetService->getPlanetId())->value('metal');

        $exit = Artisan::call('ogamex:dev:orion-run', ['username' => (string)User::where('id', $this->currentUserId)->value('username'), '--max-missions' => 1, '--pvp-share' => 0, '--max-rescans' => 60, '--max-empty-scans' => 60, '--commit' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('Committed.', $output, $output);
        $this->assertStringContainsString('Missions: 1 ', $output, $output);

        $anomaly = Anomaly::where('user_id', $this->currentUserId)->firstOrFail();
        $now = (int)Date::now()->timestamp;
        $this->assertLessThanOrEqual($now, $anomaly->last_wave_at);
        $this->assertNotNull($anomaly->removed_at);
        $this->assertSame(0, FleetMission::where('user_id', $this->currentUserId)->where('processed', 0)->count());
        $this->assertSame(3000, (int)Planet::where('id', $this->planetService->getPlanetId())->value('large_cargo'));
        $this->assertLessThan(1_000_000, (int)User::where('id', $this->currentUserId)->value('lithium'));
        $planet = Planet::where('id', $this->planetService->getPlanetId())->firstOrFail();
        $this->assertGreaterThan($metalBefore + $crystalBefore, (float)$planet->metal + (float)$planet->crystal + (float)$planet->deuterium - 50_000_000);
    }

    /**
     * Without --commit, and with --dry-run in any case, a run reports and rolls everything back.
     *
     * @param array<string, bool> $options
     */
    #[TestWith([[]])]
    #[TestWith([['--commit' => true, '--dry-run' => true]])]
    public function testRunIsOnlySavedOnRequest(array $options): void
    {
        $exit = Artisan::call('ogamex:dev:orion-run', ['username' => (string)User::where('id', $this->currentUserId)->value('username'), '--max-missions' => 1, '--pvp-share' => 0] + $options);
        $output = Artisan::output();

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('Dry run: rolled back.', $output);
        $this->assertStringContainsString('Orion fast-forward report', $output);
        $this->assertSame(1_000_000, (int)User::where('id', $this->currentUserId)->value('lithium'));
        $this->assertSame(0, Anomaly::where('user_id', $this->currentUserId)->count());
        $this->assertSame(3000, (int)Planet::where('id', $this->planetService->getPlanetId())->value('large_cargo'));
    }

    /**
     * A production server refuses the run without --force, before anything of the account is touched.
     */
    public function testProductionServerNeedsForce(): void
    {
        $this->app['env'] = 'production';
        $username = (string)User::where('id', $this->currentUserId)->value('username');
        $options = ['username' => $username, '--max-missions' => 1, '--pvp-share' => 0];
        $updated = Planet::where('id', $this->planetService->getPlanetId())->value('time_last_update');
        $this->travel(1)->hours();

        $this->assertSame(1, Artisan::call('ogamex:dev:orion-run', $options + ['--commit' => true]));
        $this->assertStringContainsString('--force', Artisan::output());
        $this->assertSame($updated, Planet::where('id', $this->planetService->getPlanetId())->value('time_last_update'));
        $this->assertSame(1_000_000, (int)User::where('id', $this->currentUserId)->value('lithium'));

        $this->assertSame(0, Artisan::call('ogamex:dev:orion-run', $options + ['--force' => true]));
        $this->assertStringContainsString('rolled back', Artisan::output());
    }
}
