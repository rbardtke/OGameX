<?php

namespace Modules\CombatSimulator\Tests\Feature;

use OGame\Models\EspionageReport;
use OGame\Services\ReportApiKeyService;
use Tests\IsolatedAccountTestCase;

/**
 * With the module switched off (the tests' default), the simulator, its report endpoint and its menu link are gone.
 * Reports keep their API keys.
 */
class CombatSimulatorDisabledTest extends IsolatedAccountTestCase
{
    public function testSimulatorIsGoneWhenDisabled(): void
    {
        $report = new EspionageReport();
        $report->planet_galaxy = 1;
        $report->planet_system = 1;
        $report->planet_position = 1;
        $report->planet_type = 1;
        $report->planet_user_id = $this->currentUserId;
        $report->player_info = ['player_id' => '1', 'player_name' => 'Nobody'];
        $report->resources = ['metal' => 0, 'crystal' => 0, 'deuterium' => 0, 'energy' => 0];
        $report->save();
        $key = (string)resolve(ReportApiKeyService::class)->espionageReportKey($report);
        $this->assertNotSame('', $key);

        $this->get('/simulator')->assertNotFound();
        $this->get('/simulator/report/' . $key)->assertNotFound();
        $this->get('/overview')->assertOk()->assertDontSee('/simulator', false);
    }
}
