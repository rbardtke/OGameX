<?php

namespace Modules\Lifeform\Tests\Feature\Orion;

use Modules\Lifeform\Services\LifeformService;
use Modules\Orion\Services\AnomalyScannerService;
use OGame\Enums\CharacterClass;
use OGame\Enums\LifeformSpecies;
use OGame\Models\User;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * The Interstellar Anomaly Scanner's listed rewards with a lifeform class enhancement.
 */
class LifeformAnomalyScannerTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    /**
     * Needs the Orion module as well (off by default).
     *
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['Orion' => true];
    }

    private AnomalyScannerService $scanner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scanner = resolve(AnomalyScannerService::class);
    }

    /**
     * Listed rewards include the Control Centre and the class bonus, multiplied (live). A General with class
     * enhancement 1.18% (Mechan General Enhancement 5 at Mecha XP 96, High-Performance Transformer 15, Chip Mass
     * Production 10) and +48% Crystal Finishing sees a 2-wave PvP Delivery: Crystal at 5.408 × 1.48 × 2.0118
     * = 16.10 crystal per Lithium; live listed 15.98 and 16.29 for General PvP Delivery: Crystal offers at about
     * these levels.
     */
    public function testListedRewardsIncludeControlCentreAndClassBonus(): void
    {
        $this->enableOrion();
        $settings = resolve(SettingsService::class);
        $settings->set('lifeform_population_required', 0);
        User::where('id', $this->currentUserId)->update(['character_class' => CharacterClass::GENERAL->value]);
        $this->planetSetObjectLevel('crystal_finishing_station', 240);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        foreach ([13218 => 5, 13107 => 15, 13111 => 10] as $id => $level) {
            $this->planetService->setLifeformLevel($id, $level);
        }
        resolve(LifeformService::class)->setXpLevel($this->player(), LifeformSpecies::Mechas, 96);

        $claimCost = 1_000_000;
        $base = $this->scanner->getPossibleRewards($claimCost, 2, 'delivery_crystal', true, false);
        $shown = $this->scanner->getShownRewards($this->player(), $base, true);

        $this->assertEqualsWithDelta(5.408, $base->crystal->get() / $claimCost, 0.001);
        $this->assertEqualsWithDelta(16.10, $shown->crystal->get() / $claimCost, 0.01);
        $this->assertGreaterThan(15.98, $shown->crystal->get() / $claimCost);
        $this->assertLessThan(16.29, $shown->crystal->get() / $claimCost);
    }

    private function enableOrion(): void
    {
        $settings = resolve(SettingsService::class);
        $settings->set('economy_speed', 1);
    }

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $player->getUser()->refresh();

        return $player;
    }
}
