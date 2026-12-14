<?php

namespace Tests\Feature\Orion;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use OGame\GameConstants\OrionConstants;
use OGame\Models\Anomaly;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * The dev fast-forward run of Orion (ogamex:dev:orion-run).
 */
class OrionRunCommandTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $settings = resolve(SettingsService::class);
        $settings->set('orion_enabled', 1);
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

        $exit = Artisan::call('ogamex:dev:orion-run', ['username' => (string)User::where('id', $this->currentUserId)->value('username'), '--max-missions' => 1, '--pvp-share' => 0, '--max-rescans' => 60, '--max-empty-scans' => 60]);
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
     * A dry run reports and rolls everything back.
     */
    public function testDryRunChangesNothing(): void
    {
        $exit = Artisan::call('ogamex:dev:orion-run', ['username' => (string)User::where('id', $this->currentUserId)->value('username'), '--max-missions' => 1, '--pvp-share' => 0, '--dry-run' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('Dry run: rolled back.', $output);
        $this->assertStringContainsString('Orion fast-forward report', $output);
        $this->assertSame(1_000_000, (int)User::where('id', $this->currentUserId)->value('lithium'));
        $this->assertSame(0, Anomaly::where('user_id', $this->currentUserId)->count());
        $this->assertSame(3000, (int)Planet::where('id', $this->planetService->getPlanetId())->value('large_cargo'));
    }
}
