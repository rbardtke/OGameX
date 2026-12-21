<?php

namespace Modules\Orion\Tests\Feature;

use Modules\Orion\GameConstants\OrionConstants;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\DirectiveService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * Directive VIII – Orion: listed while Orion is on; the IAS page, its tabs and the scanner level count; the rewards
 * are Lithium.
 */
class OrionDirectivesTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    /**
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['Orion' => true];
    }

    public function testDirectiveEight(): void
    {
        resolve(SettingsService::class)->set('directives_enabled', 1);
        $this->assertArrayHasKey(8, resolve(DirectiveService::class)->chapters());

        Planet::where('id', $this->planetService->getPlanetId())->update([OrionConstants::IAS_MACHINE_NAME => 1]);
        $this->get('/orion?tab=scanner')->assertStatus(200);

        $this->get('/overlay/directives?chapter=8')->assertStatus(200)
            ->assertSee('Directive VIII – Orion')
            ->assertSee('Upgrade the Interstellar Anomaly Scanner (IAS) to level 1')
            ->assertSee('Upgrade the Interstellar Anomaly Scanner (IAS) to level 10 (2nd planet)')
            ->assertSee('data-taskid="5071" data-state="completed"', false)
            ->assertSee('data-taskid="5072" data-state="none"', false)
            // Explore Orion pays 5 Light Fighters.
            ->assertSee('/img/objects/units/light_fighter_small.jpg', false);

        $lithium = (int)User::where('id', $this->currentUserId)->value('lithium');
        $this->get('/ajax/directives/collect-task?ajax=1&taskId=5071')->assertSee('"success":true', false)->assertSee('Lithium: 1,420');
        $this->assertSame($lithium + 1420, (int)User::where('id', $this->currentUserId)->value('lithium'));
    }
}
