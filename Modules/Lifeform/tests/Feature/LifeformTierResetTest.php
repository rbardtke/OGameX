<?php

namespace Modules\Lifeform\Tests\Feature;

use Exception;
use Illuminate\Support\Facades\Date;
use Modules\Lifeform\Models\LifeformQueue;
use Modules\Lifeform\Services\LifeformQueueService;
use Modules\Lifeform\Services\LifeformService;
use OGame\Enums\LifeformSpecies;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\Models\Resources;
use OGame\Models\User;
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

        // Live: while tier 1 has an empty slot, tier 2 gives no bonus.
        $this->planetService->setLifeformLevel(12207, 3);
        $this->assertSame(0, $this->lifeforms->getResearchLevel($this->planetService, 12207));

        // Own species: free; level comes back. Tier 2 works again once tier 1 is full.
        $this->lifeforms->pickResearch($this->planetService, 1, 12201);
        $this->assertSame(7, $this->lifeforms->getResearchLevel($this->planetService, 12201));
        foreach (range(2, 6) as $slot) {
            $this->lifeforms->pickResearch($this->planetService, $slot, 12200 + $slot);
        }
        $this->assertSame(3, $this->lifeforms->getResearchLevel($this->planetService, 12207));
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
     * Restoring after a slot was filled again brings the previous picks back, but the cooldown stays.
     */
    public function testRestoreAfterARefillKeepsTheCooldown(): void
    {
        $start = (int)Date::now()->timestamp;
        $this->lifeforms->resetTier($this->planetService, 1);
        $this->lifeforms->pickResearch($this->planetService, 1, null);
        $this->lifeforms->restoreTier($this->planetService, 1);

        $this->assertSame(12201, $this->lifeforms->getSlotPick($this->planetService, LifeformSpecies::Rocktal, 1));
        $this->assertSame($start + 6 * 8 * 3600, $this->lifeforms->freeResetAt($this->planetService, 1));
        $this->expectExceptionMessage(__('t_lifeforms.error.reset_cooldown'));
        $this->lifeforms->resetTier($this->planetService, 1);
    }

    /**
     * A free reset blocks the next free one for 8 / 16 / 24 hours per selected technology; a Dark Matter reset (admin
     * price) works during the cooldown and starts none; restoring undoes the cooldown.
     */
    public function testFreeResetCooldownAndPaidReset(): void
    {
        resolve(SettingsService::class)->set('lifeform_reset_dark_matter', 5000);
        $this->setUser(['dark_matter' => 6000]);
        $start = (int)Date::now()->timestamp;
        $this->lifeforms->resetTier($this->planetService, 1);
        $this->assertSame($start + 6 * 8 * 3600, $this->lifeforms->freeResetAt($this->planetService, 1));

        // Restoring undoes the cooldown.
        $this->lifeforms->restoreTier($this->planetService, 1);
        $this->assertSame(0, $this->lifeforms->freeResetAt($this->planetService, 1));

        // Free reset again, refill two slots; a second free reset is refused, the paid one works.
        $this->lifeforms->resetTier($this->planetService, 1);
        $this->lifeforms->pickResearch($this->planetService, 1, 12201);
        $this->lifeforms->pickResearch($this->planetService, 2, 12202);
        try {
            $this->lifeforms->resetTier($this->planetService, 1);
            $this->fail('A free reset during the cooldown must be refused.');
        } catch (Exception $e) {
            $this->assertSame(__('t_lifeforms.error.reset_cooldown'), $e->getMessage());
        }
        $this->lifeforms->resetTier($this->planetService, 1, true);
        $this->assertSame(1000, (int)$this->user()->dark_matter);
        $this->assertSame(0, $this->lifeforms->getSlotPick($this->planetService, LifeformSpecies::Rocktal, 1));
        $this->assertSame($start + 6 * 8 * 3600, $this->lifeforms->freeResetAt($this->planetService, 1));

        // Not enough Dark Matter for another paid reset.
        $this->lifeforms->pickResearch($this->planetService, 1, 12201);
        try {
            $this->lifeforms->resetTier($this->planetService, 1, true);
            $this->fail('A paid reset without enough Dark Matter must be refused.');
        } catch (Exception $e) {
            $this->assertSame(__('t_lifeforms.error.reset_dark_matter'), $e->getMessage());
        }

        // After the cooldown the reset is free again; tier 2 counts 16 hours per technology.
        $this->travelTo(Date::createFromTimestamp($start + 6 * 8 * 3600 + 1));
        $this->lifeforms->resetTier($this->planetService, 1);
        $this->assertSame(1000, (int)$this->user()->dark_matter);
        $now = (int)Date::now()->timestamp;
        $this->lifeforms->resetTier($this->planetService, 2);
        $this->assertSame($now + 6 * 16 * 3600, $this->lifeforms->freeResetAt($this->planetService, 2));
    }

    /**
     * Without an admin price there is no paid reset.
     */
    public function testNoPaidResetWithoutPrice(): void
    {
        resolve(SettingsService::class)->set('lifeform_reset_dark_matter', 0);
        $this->lifeforms->resetTier($this->planetService, 1);
        $this->lifeforms->pickResearch($this->planetService, 1, 12201);
        $this->expectExceptionMessage(__('t_lifeforms.error.reset_paid_unavailable'));
        $this->lifeforms->resetTier($this->planetService, 1, true);
    }

    /**
     * Research of the tier in progress is cancelled by a reset and its resources returned.
     */
    public function testResetCancelsTierResearch(): void
    {
        $this->planetService->addResources(new Resources(10000000, 10000000, 10000000, 0));
        $this->planetService->setLifeformLevel(12101, 1);
        $this->planetService->setLifeformLevel(12103, 1);
        resolve(LifeformQueueService::class)->add($this->planetService, 12201);
        $queue = fn (): int => LifeformQueue::query()->where('planet_id', $this->planetService->getPlanetId())->where('object_id', 12201)
            ->where('canceled', 0)->where('processed', 0)->count();
        $this->assertSame(1, $queue());
        $metal = $this->planetService->metal()->get();
        $this->lifeforms->resetTier($this->planetService, 1);
        $this->assertSame(0, $queue());
        $this->assertGreaterThan($metal, $this->planetService->metal()->get());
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

    /**
     * While a tier has an empty slot, the research of the tiers after it gives no bonuses; that of the tiers before it
     * and of its own filled slots does.
     */
    public function testTiersAfterAnEmptySlotGiveNoBonuses(): void
    {
        foreach ([12201 => 7, 12207 => 10, 12213 => 4] as $research => $level) {
            $this->planetService->setLifeformLevel($research, $level);
        }
        $this->assertSame([12201, 12207, 12213], $this->researchWithBonuses());
        $this->assertEqualsWithDelta(0.008, $this->metalBonus(), 1e-12);

        $this->lifeforms->resetTier($this->planetService, 1);
        $this->assertSame([], $this->researchWithBonuses());
        $this->assertSame(0.0, $this->metalBonus());

        foreach (range(1, 5) as $slot) {
            $this->lifeforms->pickResearch($this->planetService, $slot, 12200 + $slot);
        }
        $this->assertSame([12201], $this->researchWithBonuses());

        $this->lifeforms->pickResearch($this->planetService, 6, 12206);
        $this->assertSame([12201, 12207, 12213], $this->researchWithBonuses());
        $this->assertEqualsWithDelta(0.008, $this->metalBonus(), 1e-12);

        $this->lifeforms->resetTier($this->planetService, 2);
        $this->assertSame([12201], $this->researchWithBonuses());
    }

    /**
     * A planet whose population only fills tier 1 keeps the bonuses of tier 1.
     */
    public function testOnlyTierOneUnlockedKeepsItsBonuses(): void
    {
        resolve(SettingsService::class)->set('lifeform_population_required', 1);
        $this->planetService->setLifeformLevel(12201, 7);
        $this->planetService->setLifeformLevel(12207, 10);
        $this->planetService->setLifeformPopulationAndFood(2000000, 0);

        $this->assertSame([12201], $this->researchWithBonuses());
    }

    /**
     * @return array<int, int>
     */
    private function researchWithBonuses(): array
    {
        $research = array_keys($this->lifeforms->getResearchWeights(resolve(PlayerServiceFactory::class)->make($this->currentUserId, true)));
        // The levels shown on the planet follow the same rule.
        $this->assertSame($research, array_keys(array_filter($this->lifeforms->getActiveResearchLevels($this->planetService))));

        return $research;
    }

    private function metalBonus(): float
    {
        return $this->lifeforms->sumResearchEffect(resolve(PlayerServiceFactory::class)->make($this->currentUserId, true), LifeformEffectType::MetalProduction);
    }
}
