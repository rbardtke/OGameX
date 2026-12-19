<?php

namespace Modules\Lifeform\Tests\Feature;

use Modules\Lifeform\GameObjects\LifeformBuildingObjects;
use Modules\Lifeform\GameObjects\LifeformResearchObjects;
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

    public function testTechTreeAndMoreDetails(): void
    {
        // A Rock'tal building with requirements: the panel has the tech tree button and the tree lists them.
        $building = LifeformSpecies::Rocktal->buildingId(12);
        $html = $this->get('/ajax/lifeform/details?technology=' . $building)->json()['content']['technologydetails'];
        $this->assertStringContainsString('technology_tree', $html);
        $this->assertStringContainsString(e(route('lifeform.techtree', ['tab' => 1, 'object_id' => $building])), $html);
        $this->assertStringContainsString(e(route('lifeform.techtree', ['tab' => 2, 'object_id' => $building])), $html);

        $tree = $this->get('/ajax/lifeform/techtree?tab=1&object_id=' . $building)->assertStatus(200);
        $tree->assertSee('id="technologytree"', false)->assertSee('lifeformTech' . LifeformSpecies::Rocktal->buildingId(1), false);

        $this->get('/ajax/lifeform/techtree?tab=2&object_id=' . $building)->assertStatus(200)->assertSee('technologyinformation', false);

        // Lifeform research: more details, no tech tree.
        $research = LifeformSpecies::Rocktal->researchId(1);
        $html = $this->get('/ajax/lifeform/details?technology=' . $research)->json()['content']['technologydetails'];
        $this->assertStringNotContainsString('technology_tree', $html);
        $this->assertStringContainsString(e(route('lifeform.techtree', ['tab' => 2, 'object_id' => $research])), $html);
        $this->get('/ajax/lifeform/techtree?tab=2&object_id=' . $research)->assertStatus(200);
    }

    public function testDescriptionsComeFromTheTranslationKeys(): void
    {
        // The short description is filled in; the long one is not (no text, not the key).
        $first = LifeformBuildingObjects::get()[0];
        $this->assertSame(__('t_lifeforms.descriptions.' . $first->machine_name . '.description'), $first->description);
        $this->assertNotSame('', $first->description);
        $this->assertSame('', $first->description_long);

        app('translator')->addLines([
            't_lifeforms.descriptions.' . $first->machine_name . '.description' => 'Short text.',
            't_lifeforms.descriptions.' . $first->machine_name . '.description_long' => 'Long text.',
        ], 'en');
        $object = LifeformBuildingObjects::get()[0];
        $this->assertSame('Short text.', $object->description);
        $this->assertSame('Long text.', $object->description_long);

        $research = LifeformResearchObjects::get()[0];
        $this->assertNotSame('', $research->description);
        $this->assertStringNotContainsString('t_lifeforms.', $research->description);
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
