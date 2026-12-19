<?php

namespace Modules\Lifeform\Tests\Feature;

use Exception;
use Illuminate\Support\Facades\Artisan;
use Modules\Lifeform\Services\LifeformService;
use OGame\Contracts\Lifeforms;
use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\Services\NullLifeforms;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Lifeform XP per player and species (+0.1% per level on lifeform research effects, capped at level 100) and the
 * effect sums the hook work builds on.
 */
class LifeformXpTest extends IsolatedAccountTestCase
{
    private LifeformService $lifeformService;
    private PlayerService $player;

    protected function setUp(): void
    {
        parent::setUp();

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->lifeformService = resolve(LifeformService::class);
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $this->player = $player;
    }

    public function testXpIsStoredPerSpecies(): void
    {
        $this->assertSame(0, $this->lifeformService->getXpLevel($this->player, LifeformSpecies::Rocktal));

        $this->lifeformService->setXpLevel($this->player, LifeformSpecies::Rocktal, 37);
        $this->lifeformService->setXpLevel($this->player, LifeformSpecies::Mechas, 100);

        $fresh = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $this->assertSame(37, $this->lifeformService->getXpLevel($fresh, LifeformSpecies::Rocktal));
        $this->assertSame(100, $this->lifeformService->getXpLevel($fresh, LifeformSpecies::Mechas));
        $this->assertSame(0, $this->lifeformService->getXpLevel($fresh, LifeformSpecies::Humans));

        $this->assertEqualsWithDelta(0.037, $this->lifeformService->xpFactor($fresh, LifeformSpecies::Rocktal), 1e-12);
        $this->assertEqualsWithDelta(0.1, $this->lifeformService->xpFactor($fresh, LifeformSpecies::Mechas), 1e-12);
        $this->assertSame(0.0, $this->lifeformService->xpFactor($fresh, LifeformSpecies::None));
    }

    public function testXpLevelMustBeWithinZeroAndHundred(): void
    {
        $this->expectException(Exception::class);
        $this->lifeformService->setXpLevel($this->player, LifeformSpecies::Kaelesh, 101);
    }

    public function testResearchEffectsSumOverPlanetsWithTheXpOfEachPlanetsSpecies(): void
    {
        $this->assertNotNull($this->secondPlanetService);

        // Planet 1: Rock'tal, Depth Sounding 10 (metal +0.08% per level), Rock'tal XP 50.
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12207, 10);
        // Catalyser Technology level on planet 1 is not in a Rock'tal slot: inactive.
        $this->planetService->setLifeformLevel(13201, 9);
        $this->lifeformService->setXpLevel($this->player, LifeformSpecies::Rocktal, 50);

        // Planet 2: Mechas, Automated Transport Lines 5 (all resources +0.06% per level), Mecha XP 0.
        $this->secondPlanetService->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->secondPlanetService->setLifeformLevel(13206, 5);

        $player = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);

        // 0.0008 * 10 * 1.05 + 0.0006 * 5 * 1.00
        $this->assertEqualsWithDelta(0.0114, $this->lifeformService->sumResearchEffect($player, LifeformEffectType::MetalProduction), 1e-12);
        $this->assertEqualsWithDelta(0.003, $this->lifeformService->sumResearchEffect($player, LifeformEffectType::CrystalProduction), 1e-12);
        $this->assertEqualsWithDelta(0.003, $this->lifeformService->sumResearchEffect($player, LifeformEffectType::DeuteriumProduction), 1e-12);

        // The Lifeform module disabled: core's NullLifeforms.
        $this->app->bind(Lifeforms::class, NullLifeforms::class);
        $this->assertSame(0.0, $this->lifeformService->sumResearchEffect($player, LifeformEffectType::MetalProduction));
    }

    public function testTargetedResearchEffects(): void
    {
        // Improved Stellarator 4: plasma technology cost -0.15% per level.
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12209, 4);

        $plasma = ObjectService::getObjectByMachineName('plasma_technology')->id;
        $player = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $this->assertEqualsWithDelta(0.006, $this->lifeformService->sumResearchEffect($player, LifeformEffectType::CostReduction, $plasma), 1e-12);
        $this->assertSame(0.0, $this->lifeformService->sumResearchEffect($player, LifeformEffectType::CostReduction, 113));
    }

    public function testBuildingEffectsAreLocalAndOnlyForTheActiveSpecies(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12106, 5);

        $this->assertEqualsWithDelta(0.1, $this->lifeformService->sumBuildingEffect($this->planetService, LifeformEffectType::MetalProduction), 1e-12);
        $this->assertNotNull($this->secondPlanetService);
        $this->assertSame(0.0, $this->lifeformService->sumBuildingEffect($this->secondPlanetService, LifeformEffectType::MetalProduction));

        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->assertSame(0.0, $this->lifeformService->sumBuildingEffect($this->planetService, LifeformEffectType::MetalProduction));
    }

    public function testAdminCommandSetsXp(): void
    {
        $this->assertSame(0, Artisan::call('ogamex:admin:set-lifeform-xp', ['username' => $this->currentUsername, 'species' => 'rocktal', 'level' => 42]));
        $this->assertSame(0, Artisan::call('ogamex:admin:set-lifeform-xp', ['username' => $this->currentUsername, 'species' => '3', 'level' => 7]));
        $this->assertSame(1, Artisan::call('ogamex:admin:set-lifeform-xp', ['username' => $this->currentUsername, 'species' => 'rocktal', 'level' => 150]));

        $player = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $this->assertSame(42, $this->lifeformService->getXpLevel($player, LifeformSpecies::Rocktal));
        $this->assertSame(7, $this->lifeformService->getXpLevel($player, LifeformSpecies::Mechas));
    }
}
