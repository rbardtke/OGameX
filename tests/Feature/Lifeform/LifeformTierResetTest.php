<?php

namespace Tests\Feature\Lifeform;

use Exception;
use Illuminate\Support\Facades\Date;
use OGame\Enums\LifeformSpecies;
use OGame\Models\User;
use OGame\Services\LifeformService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Live research slots: a tier reset empties its slots (levels kept), they are chosen again (own species free, a
 * discovered species for artefacts, or random), and the old choice can be restored for an hour.
 */
class LifeformTierResetTest extends IsolatedAccountTestCase
{
    private LifeformService $lifeforms;

    protected function setUp(): void
    {
        parent::setUp();
        resolve(SettingsService::class)->set('lifeforms_enabled', 1);
        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->lifeforms = resolve(LifeformService::class);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
    }

    private function user(): User
    {
        return User::query()->findOrFail($this->currentUserId);
    }

    private function setUser(array $values): void
    {
        $user = $this->user();
        foreach ($values as $key => $value) {
            $user->$key = $value;
        }
        $user->save();
        $this->planetService->getPlayer()?->getUser()->refresh();
    }

    /**
     * Single slots cannot be swapped; a reset empties the tier and keeps the levels.
     */
    public function testResetEmptiesTheTierAndKeepsLevels(): void
    {
        $this->planetService->setLifeformLevel(12201, 7);
        try {
            $this->lifeforms->pickResearch($this->planetService, 1, 13201);
            $this->fail('A filled slot cannot be changed.');
        } catch (Exception $e) {
            $this->assertSame(__('t_lifeforms.error.slot_not_empty'), $e->getMessage());
        }

        $this->lifeforms->resetTier($this->planetService, 1);
        foreach (range(1, 6) as $slot) {
            $this->assertSame(0, $this->lifeforms->getSlotPick($this->planetService, LifeformSpecies::Rocktal, $slot));
        }
        $this->assertSame(12207, $this->lifeforms->getSlotPick($this->planetService, LifeformSpecies::Rocktal, 7));
        $this->assertSame(0, $this->lifeforms->getResearchLevel($this->planetService, 12201));
        $this->assertSame(7, $this->planetService->getLifeformLevel(12201));

        // Own species: free; level comes back.
        $this->lifeforms->pickResearch($this->planetService, 1, 12201);
        $this->assertSame(7, $this->lifeforms->getResearchLevel($this->planetService, 12201));
    }

    /**
     * Another species' research needs it to be discovered and costs 200 / 400 / 600 artefacts by tier.
     */
    public function testOtherSpeciesCostsArtefacts(): void
    {
        $this->setUser(['lifeforms_discovered' => [LifeformSpecies::Rocktal->value], 'artefacts' => 1000]);
        $this->lifeforms->resetTier($this->planetService, 1);
        try {
            $this->lifeforms->pickResearch($this->planetService, 1, 13201);
            $this->fail('Undiscovered species must be refused.');
        } catch (Exception $e) {
            $this->assertSame(__('t_lifeforms.error.species_not_discovered'), $e->getMessage());
        }

        $this->setUser(['lifeforms_discovered' => [LifeformSpecies::Rocktal->value, LifeformSpecies::Mechas->value], 'artefacts' => 1000]);
        $this->lifeforms->pickResearch($this->planetService, 1, 13201);
        $this->assertSame(800, (int)$this->user()->artefacts);
        $this->assertSame(13201, $this->lifeforms->getSlotPick($this->planetService, LifeformSpecies::Rocktal, 1));

        $this->setUser(['artefacts' => 100]);
        $this->expectException(Exception::class);
        $this->lifeforms->pickResearch($this->planetService, 2, 13202);
    }

    /**
     * A random pick draws a discovered species' research for the slot, free.
     */
    public function testRandomPick(): void
    {
        $this->setUser(['lifeforms_discovered' => [LifeformSpecies::Rocktal->value, LifeformSpecies::Kaelesh->value], 'artefacts' => 0]);
        $this->lifeforms->resetTier($this->planetService, 2);
        $this->lifeforms->pickResearch($this->planetService, 8, null);
        $this->assertContains($this->lifeforms->getSlotPick($this->planetService, LifeformSpecies::Rocktal, 8), [12208, 14208]);
        $this->assertSame(0, (int)$this->user()->artefacts);
    }

    /**
     * The previous choice can be restored within an hour, not after; an empty tier cannot be reset.
     */
    public function testRestoreWithinAnHour(): void
    {
        $this->lifeforms->placeResearch($this->planetService, 1, 13201);
        $this->lifeforms->resetTier($this->planetService, 1);
        $this->assertTrue($this->lifeforms->canRestoreTier($this->planetService, 1));
        $this->lifeforms->restoreTier($this->planetService, 1);
        $this->assertSame(13201, $this->lifeforms->getSlotPick($this->planetService, LifeformSpecies::Rocktal, 1));
        $this->assertSame(12202, $this->lifeforms->getSlotPick($this->planetService, LifeformSpecies::Rocktal, 2));

        $this->lifeforms->resetTier($this->planetService, 1);
        $this->travelTo(Date::now()->addMinutes(61));
        $this->assertFalse($this->lifeforms->canRestoreTier($this->planetService, 1));

        $this->expectException(Exception::class);
        $this->lifeforms->resetTier($this->planetService, 1);
    }

    /**
     * The research page shows the artefacts, empty slots with their choices, and Reset / Restore.
     */
    public function testResearchPage(): void
    {
        $this->setUser(['artefacts' => 3188]);
        $this->get('/lifeform/research')->assertStatus(200)->assertSee('Artefacts collected: 3,188/3,600');
        $this->post('/lifeform/reset-tier', ['_token' => csrf_token(), 'tier' => 1, 'return' => 'research'])->assertSessionMissing('error');
        $this->get('/lifeform/research')->assertStatus(200)
            ->assertSee(__('t_lifeforms.page.select_technology', ['slot' => 1]))
            ->assertSee(__('t_lifeforms.page.restore_tier'))
            ->assertSee(__('t_lifeforms.page.random_technology'));
    }
}
