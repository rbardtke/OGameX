<?php

namespace Modules\CombatSimulator\Tests\Feature;

use OGame\Services\ModuleSlotService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * The simulator with the Lifeform and Orion modules off: the page works, without lifeform bonuses or anomaly waves.
 */
class CombatSimulatorWithoutLifeformAndOrionTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    /**
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['CombatSimulator' => true, 'Lifeform' => false, 'Orion' => false];
    }

    protected function setUp(): void
    {
        ModuleSlotService::resetSlots();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        ModuleSlotService::resetSlots();
        parent::tearDown();
    }

    public function testPageWorksWithoutLifeformAndOrion(): void
    {
        $this->planetAddUnit('light_fighter', 5);

        $response = $this->get(route('combatsimulator.index'))->assertOk();
        $response->assertSee('Lifeform bonuses')->assertDontSee('name="anomaly_wave"', false);

        $data = $response->viewData('simulatorData');
        $this->assertSame([], $data['waves']);
        $this->assertSame(0.0, $data['own']['lifeform']['class_booster']);
        $this->assertSame('{}', json_encode($data['own']['lifeform']['units']));
        $this->assertSame(5, $data['own']['ships']->light_fighter);
    }
}
