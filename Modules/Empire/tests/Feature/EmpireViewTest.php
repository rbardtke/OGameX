<?php

namespace Modules\Empire\Tests\Feature;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Date;
use OGame\Contracts\Orion;
use OGame\Enums\Officer;
use OGame\Factories\PlayerServiceFactory;
use OGame\Services\ModuleSlotService;
use Tests\IsolatedAccountTestCase;

/**
 * The Empire View: a Commander feature listing every planet (or moon) side by side, linked from the left menu.
 */
class EmpireViewTest extends IsolatedAccountTestCase
{
    private string $statusesFile;

    public function createApplication(): Application
    {
        $trackedFile = dirname(__DIR__, 4) . '/tests/modules_statuses.json';
        $statuses = json_decode((string)file_get_contents($trackedFile), true);
        $statuses['Empire'] = true;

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

    public function testEmpireViewNeedsTheCommander(): void
    {
        resolve(PlayerServiceFactory::class)->make($this->currentUserId, true)->setOfficerUntil(Officer::COMMANDER, null);

        $this->get(route('empire.index'))->assertOk()->assertSee('available with the Commander')->assertDontSee('Metal Storage');
    }

    public function testEmpireViewListsEveryPlanet(): void
    {
        $this->planetSetObjectLevel('metal_mine', 7);
        $this->planetSetObjectLevel('robot_factory', 3);
        $this->planetAddUnit('light_fighter', 12);
        $player = resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
        $player->setOfficerUntil(Officer::COMMANDER, Date::now()->addDay());

        $response = $this->get(route('empire.index'))->assertOk();
        foreach ($player->planets->allPlanets() as $planet) {
            $response->assertSee($planet->getPlanetName());
        }
        $response->assertSee('Empire View')->assertSee('Storage Space')
            ->assertSee('Metal Mine')->assertSee('Robotics Factory')->assertSee('Light Fighter');
        // The Control Centre section exists only while the Orion module provides its buildings.
        if (resolve(Orion::class)->enabled()) {
            $response->assertSee('Control Centre')->assertSee('Interstellar Anomaly Scanner');
        } else {
            $response->assertDontSee('Control Centre')->assertDontSee('Interstellar Anomaly Scanner');
        }
        $this->assertMatchesRegularExpression('#Light Fighter</td>\s*<td class="v[^"]*">12</td>#', (string)$response->getContent());

        // The game's left menu links to it.
        $this->get('/overview')->assertSee(route('empire.index'), false);
    }
}
