<?php

namespace Modules\Lifeform\Tests\Feature;

use Modules\Lifeform\Services\LifeformQueueService;
use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\Models\Resources;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Lifeform tiles open the game's technology details panel (lifeform.details) and its button queues the next level
 * (lifeform.ajaxbuild), as on the other build pages.
 */
class LifeformDetailsPanelTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetAddResources(new Resources(100000000, 100000000, 100000000, 0));
    }

    public function testPagesUseTheDetailsPanel(): void
    {
        foreach (['/lifeform', '/lifeform/research'] as $page) {
            $this->get($page)->assertStatus(200)
                ->assertSee('id="technologydetails_wrapper"', false)
                ->assertSee('technology hasDetails', false)
                ->assertSee(route('lifeform.details'), false)
                ->assertSee(route('lifeform.ajaxbuild'), false);
        }
    }

    public function testDetailsOfABuildingAndAResearch(): void
    {
        $building = LifeformSpecies::Rocktal->buildingId(1);
        $json = $this->get('/ajax/lifeform/details?technology=' . $building)->assertStatus(200)->json();
        $this->assertSame('technologydetails', $json['target']);
        $html = $json['content']['technologydetails'];
        $this->assertStringContainsString('id="technologydetails"', $html);
        $this->assertStringContainsString('lifeformTech' . $building, $html);
        $this->assertStringContainsString('class="upgrade"', $html);
        $this->assertStringContainsString('resource metal icon', $html);

        $research = LifeformSpecies::Rocktal->researchId(1);
        $json = $this->get('/ajax/lifeform/details?technology=' . $research)->assertStatus(200)->json();
        $this->assertStringContainsString('lifeformTech' . $research, $json['content']['technologydetails']);
    }

    public function testUnknownTechnologyFails(): void
    {
        $json = $this->get('/ajax/lifeform/details?technology=1')->assertStatus(200)->json();
        $this->assertSame('failure', $json['status']);
    }

    public function testPanelButtonQueuesTheNextLevel(): void
    {
        $building = LifeformSpecies::Rocktal->buildingId(1);
        $json = $this->post('/ajax/lifeform/build', ['_token' => csrf_token(), 'technologyId' => $building, 'amount' => 1])->json();
        $this->assertSame('success', $json['status']);

        $item = resolve(LifeformQueueService::class)->getCurrentItem($this->planetService, LifeformQueueKind::Building);
        $this->assertNotNull($item);
        $this->assertSame($building, $item->object_id);
        $this->assertSame(1, $item->object_level_target);
    }
}
