<?php

namespace Tests\Unit;

use OGame\Contracts\Lifeforms;
use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\Models\ProductionIndex;
use OGame\Models\User;
use OGame\Services\LifeformsBridge;
use OGame\Services\NullLifeforms;
use Tests\UnitTestCase;

/**
 * NullLifeforms returns the neutral value of every Lifeforms method (core without lifeforms).
 */
class NullLifeformsTest extends UnitTestCase
{
    public function testNeutralValues(): void
    {
        $lifeforms = new NullLifeforms();
        $planet = $this->planetService;
        $player = $this->playerService;
        $user = new User();

        $this->assertFalse($lifeforms->enabled());
        $this->assertSame(LifeformSpecies::None, $lifeforms->getSpecies($planet));
        $this->assertSame(0, $lifeforms->getBuildingLevel($planet, 11101));
        $this->assertSame(0, $lifeforms->getBuildingLevel($planet, 11101, false));
        $this->assertSame(0, $lifeforms->getResearchLevel($planet, 11201));
        $this->assertSame(0, $lifeforms->getResearchLevel($planet, 11201, false));

        $this->assertSame(0.0, $lifeforms->getClassEnhancement($player));
        $this->assertSame(0.0, $lifeforms->getExpeditionSpeedBonus($player));
        $this->assertSame(0.0, $lifeforms->sumResearchEffect($player, LifeformEffectType::MetalProduction));
        $this->assertSame(0.0, $lifeforms->sumResearchEffect($player, LifeformEffectType::ShipWeapon, 204, true));
        $this->assertSame(0.0, $lifeforms->sumBuildingEffect($planet, LifeformEffectType::EnergyProduction));
        $this->assertSame(0.0, $lifeforms->sumBuildingEffect($planet, LifeformEffectType::CostReduction, 1, true));
        $this->assertSame(0.0, $lifeforms->getShipFuelReduction($player, 202));
        $this->assertSame(0.0, $lifeforms->getCostReduction($planet, 1));
        $this->assertSame(0.0, $lifeforms->getBuildingTimeReduction($player, 33));
        $this->assertSame(0.0, $lifeforms->getResearchTimeReduction($player, 113));
        $this->assertSame(0.0, $lifeforms->getShipTimeReduction($planet));
        $this->assertSame(0, $lifeforms->getPlanetBuildingEnergyConsumption($planet));
        $this->assertSame(0.0, $lifeforms->getEnergyConsumptionReduction($planet));

        $this->assertSame(['buildings' => 0.0, 'research' => 0.0], $lifeforms->getPlayerPointsCost($player));
        $this->assertSame(0, $lifeforms->getDiscoveryPoints($player));

        $lifeforms->processQueues($planet);
        $lifeforms->refundFood($planet, 100.0);
        $lifeforms->forgetPlayerCaches($player);
        $this->assertSame(0.0, $lifeforms->settlePopulation($planet, 1.0));

        $this->assertSame(0.0, $lifeforms->getPopulation($planet));
        $this->assertSame(0.0, $lifeforms->getFood($planet));
        $this->assertSame(0.0, $lifeforms->getFoodStorage($planet));
        $this->assertSame(0.0, $lifeforms->getLivingSpace($planet));
        $this->assertSame(0.0, $lifeforms->getFoodProductionPerHour($planet));
        $this->assertSame(0.0, $lifeforms->getFoodPerLifeformPerHour($planet));

        $this->assertSame(LifeformSpecies::None, $lifeforms->grantXp($player, $planet, 1000));
        $this->assertSame(0, $lifeforms->grantArtefacts(1, 500));
        $this->assertFalse($lifeforms->artefactShopActive());
        $this->assertFalse($lifeforms->reduceQueueTime($planet, LifeformQueueKind::Building, 3600, 0));
        $this->assertFalse($lifeforms->reduceQueueTime($planet, LifeformQueueKind::Research, 3600, 0));
        $this->assertSame(0, $lifeforms->mechaShipyardSlots($planet));

        $this->assertFalse($lifeforms->discoveryUnlocked($player));
        $this->assertSame('', $lifeforms->discoveryCounter($user));
        $this->assertSame(['used' => 0, 'total' => 0], $lifeforms->discoveryAllowance($user));
        $this->assertSame([], $lifeforms->galaxyDiscoveryMissions($player, $planet, 1, 1, range(1, 15)));

        $this->assertNull($lifeforms->getResourceBar($planet));
        $this->assertNull($lifeforms->getOverviewBoxes($planet));
        $this->assertSame([], $lifeforms->getProductionRows($planet, new ProductionIndex(), 1.0));
    }

    /**
     * The lifeform provider's binding replaces core's NullLifeforms fallback.
     */
    public function testContainerResolvesBridge(): void
    {
        $this->assertInstanceOf(LifeformsBridge::class, app(Lifeforms::class));
    }
}
