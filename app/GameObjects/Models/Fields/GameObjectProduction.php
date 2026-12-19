<?php

namespace OGame\GameObjects\Models\Fields;

use Closure;
use OGame\Contracts\Lifeforms;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\Models\{
    ProductionIndex,
    Resources,
};
use OGame\Services\{
    AllianceClassService,
    CharacterClassService,
    ItemActivationService,
    PlanetService,
    PlayerService,
};

class GameObjectProduction
{
    /**
     * Maximum total crawler production bonus (50%), applied after the class multiplier and the
     * overload setting. Confidence: wiki.
     */
    public const CRAWLER_BONUS_CAP = 0.5;

    /**
     * Metal production formula in \Closure format.
     * The function is given two arguments and expects a float return value,
     *      which represents the Metal production amount.
     * Arguments:
     *   1. GameObjectProduction $gameObjectProduction
     *   2. int $level
     *
     * @var ?Closure
     */
    public ?Closure $metal_formula = null;

    /**
     * Crystal production formula in \Closure format.
     * The function is given two arguments and expects a float return value,
     *      which represents the Crystal production amount.
     * Arguments:
     *   1. GameObjectProduction $gameObjectProduction
     *   2. int $level
     *
     * @var ?Closure
     */
    public ?Closure $crystal_formula = null;

    /**
     * Deuterium production formula in \Closure format.
     * The function is given two arguments and expects a float return value,
     *      which represents the Deuterium production amount.
     * Arguments:
     *   1. GameObjectProduction $gameObjectProduction
     *   2. int $level
     *
     * @var ?Closure
     */
    public ?Closure $deuterium_formula = null;

    /**
     * Energy production formula in \Closure format.
     * The function is given two arguments and expects a float return value,
     *      which represents the Energy production amount.
     * Arguments:
     *   1. GameObjectProduction $gameObjectProduction
     *   2. int $level
     *
     * @var ?Closure
     */
    public ?Closure $energy_formula = null;

    /**
     * The planet the object production calculation applies to
     *
     * @var PlanetService
     */
    public PlanetService $planetService;

    /**
     * The player the $planetService belongs to
     *
     * @var PlayerService
     */
    public PlayerService $playerService;

    /**
     * The character class service for bonus calculations
     *
     * @var CharacterClassService|null
     */
    public ?CharacterClassService $characterClassService = null;

    /**
     * The lifeform service for lifeform building and research bonuses (resolved when not set)
     *
     * @var Lifeforms|null
     */
    public Lifeforms|null $lifeformService = null;

    /**
     * The Universe speed, set by a server admin.
     *
     * @var int
     */
    public int $universe_speed = 1;

    /**
     * The player's plasma technology level.
     *
     * @var int
     */
    private int $plasma_technology_level = 0;

    /**
     * Energy bonus shares of the calculate() call in progress: every bonus step reads them, and they do not change
     * within one calculation. Null outside calculate().
     *
     * @var array{engineer: float, character_class: float, commanding_staff: float, alliance_class: float, lifeform_buildings: float, lifeform_research: float, items: float}|null
     */
    private array|null $energyBonusSharesMemo = null;

    /**
     * Whether a calculate() call is in progress (the energy bonus shares are kept for its duration only).
     *
     * @var bool
     */
    private bool $calculating = false;

    /**
     * Calculates the production index, a listing of production values from each source.
     *
     * Rounding follows live OGame:
     * - a mine's base production `k * L * 1.1^L * speed * (1 + position bonus) * setting` is truncated once,
     *   split here into the mine row (truncated without the position bonus) and the planet slot row (the rest);
     * - resource bonuses (plasma, officers, class, crawlers) are added unrounded on that truncated base;
     * - energy sources are floored after the setting; consumption is floored (rounded down);
     * - energy bonuses are added unrounded on the floored source, the planet total is floored once;
     * - the production factor scales positive resource production only, not the fusion reactor's burn.
     *
     * @param int $level
     *  The building level
     *
     * @param float $building_percentage
     *  The production setting of the building set by the player (0..1, crawlers up to 1.5)
     *
     * @param float $production_factor
     *  The planet's energy production factor (0..1). Scales positive resource production only.
     *
     * @return ProductionIndex
     */
    public function calculate(int $level, float $building_percentage = 1, float $production_factor = 1): ProductionIndex
    {
        $productionIndex = new ProductionIndex();

        if (empty($this->planetService) || empty($this->playerService)) {
            return $productionIndex;
        }

        $this->energyBonusSharesMemo = null;
        $this->calculating = true;
        try {
            $this->calculateSteps($productionIndex, $level, $building_percentage, $production_factor);
        } finally {
            $this->calculating = false;
            $this->energyBonusSharesMemo = null;
        }

        return $productionIndex;
    }

    /**
     * The steps of calculate(); the energy bonus shares are computed at most once.
     *
     * @param ProductionIndex $productionIndex
     * @param int $level
     * @param float $building_percentage
     * @param float $production_factor
     * @return void
     */
    private function calculateSteps(ProductionIndex $productionIndex, int $level, float $building_percentage, float $production_factor): void
    {
        $this->calculateMine($productionIndex, $level, $building_percentage);
        $this->calculatePlasmaTech($productionIndex);
        $this->calculateEngineer($productionIndex);
        $this->calculateGeologist($productionIndex);
        $this->calculateCharacterClass($productionIndex);
        $this->calculateAllianceClass($productionIndex);
        $this->calculateCrawlerProduction($productionIndex);
        $this->calculateCommandingStaff($productionIndex);
        $this->calculateItems($productionIndex);
        $this->calculateLifeformBuildings($productionIndex);
        $this->calculateLifeformResearch($productionIndex);
        $this->applyProductionFactor($productionIndex, $production_factor);
        $this->calculateTotal($productionIndex);
    }

    /**
     * Energy multiplier applied to floored energy sources: 1 + Engineer + Commanding Staff + class bonus + lifeform
     * buildings (Disruption Chamber, High-Performance Transformer) + lifeform research (Volcanic Batteries).
     *
     * @return float
     */
    public function getEnergyMultiplier(): float
    {
        return 1 + array_sum($this->getEnergyBonusShares());
    }

    /**
     * Energy production bonus shares by source.
     *
     * @return array{engineer: float, character_class: float, commanding_staff: float, alliance_class: float, lifeform_buildings: float, lifeform_research: float, items: float}
     */
    private function getEnergyBonusShares(): array
    {
        if ($this->energyBonusSharesMemo !== null) {
            return $this->energyBonusSharesMemo;
        }

        $shares = ['engineer' => 0.0, 'character_class' => 0.0, 'commanding_staff' => 0.0, 'alliance_class' => 0.0, 'lifeform_buildings' => 0.0, 'lifeform_research' => 0.0, 'items' => 0.0];

        if ($this->playerService->hasEngineer()) {
            $shares['engineer'] = 0.1;
        }

        if ($this->characterClassService) {
            $energyBonus = $this->characterClassService->getEnergyProductionBonus($this->playerService->getUser(), $this->getClassEnhancement());
            if ($energyBonus > 1.0) {
                // Collector energy bonus. Confidence: unverified (the live energy rounding is only checked without it).
                $shares['character_class'] = $energyBonus - 1.0;
            }
        }

        if ($this->playerService->hasCommandingStaff()) {
            $shares['commanding_staff'] = 0.02;
        }

        // Alliance class Traders: +5% energy on the same base as the officers (live).
        $shares['alliance_class'] = app(AllianceClassService::class)->getEnergyBonus($this->playerService->getUser());

        // Disruption Chamber +1.5% and High-Performance Transformer +1% per level (local), Volcanic Batteries
        // +0.25% per level (empire-wide research). Confidence: live.
        $shares['lifeform_buildings'] = $this->getLifeformService()->sumBuildingEffect($this->planetService, LifeformEffectType::EnergyProduction);
        $shares['lifeform_research'] = $this->getLifeformService()->sumResearchEffect($this->playerService, LifeformEffectType::EnergyProduction);

        // Energy Booster on this planet (assumed to join the same sum as the other energy bonuses).
        $shares['items'] = resolve(ItemActivationService::class)->energyShare($this->playerService->getId(), $this->planetService->getPlanetId(), $this->playerService->getReferenceTime());

        if ($this->calculating) {
            $this->energyBonusSharesMemo = $shares;
        }

        return $shares;
    }

    /**
     * Truncate towards zero.
     *
     * @param float $value
     * @return float
     */
    private static function truncate(float $value): float
    {
        return $value < 0 ? ceil($value) : floor($value);
    }

    /**
     * Calculates the mine's own production (mine and planet slot rows) and its energy source or consumption.
     *
     * @param ProductionIndex $productionIndex
     * @param int $level
     * @param float $building_percentage
     * @return void
     */
    private function calculateMine(ProductionIndex $productionIndex, int $level, float $building_percentage = 1): void
    {
        $positionBonus = $this->planetService->getProductionForPositionBonuses(
            $this->planetService->getPlanetCoordinates()->position
        );

        $formulas = [
            'metal' => $this->metal_formula,
            'crystal' => $this->crystal_formula,
            'deuterium' => $this->deuterium_formula,
        ];

        foreach ($formulas as $resource => $formula) {
            if (!$formula) {
                continue;
            }

            $raw = $formula->__invoke($this, $level) * $building_percentage * $this->universe_speed;

            // Live OGame truncates the base once, position bonus included. The mine row keeps the part
            // without the position bonus, the planet slot row the rest, so that mine + slot = base.
            // Confidence: live at 100%; the setting inside the truncation below 100% is unverified.
            $mine = self::truncate($raw);
            $base = self::truncate($raw * $positionBonus[$resource]);

            $productionIndex->mine->{$resource}->set($mine);
            $productionIndex->planet_slot->{$resource}->set($base - $mine);
        }

        if ($this->energy_formula) {
            // Energy sources are floored after the setting; consumption is floored as well (rounded down,
            // not up). Confidence: live.
            $energy = $this->energy_formula->__invoke($this, $level) * $building_percentage;
            $productionIndex->mine->energy->set(self::truncate($energy));
        }
    }

    /**
     * Truncated base production of a resource (mine + planet slot), or 0 if this object does not produce it.
     *
     * @param ProductionIndex $productionIndex
     * @param string $resource
     * @return float
     */
    private function getBase(ProductionIndex $productionIndex, string $resource): float
    {
        if ($productionIndex->mine->{$resource}->get() <= 0) {
            return 0;
        }

        return $productionIndex->mine->{$resource}->get() + $productionIndex->planet_slot->{$resource}->get();
    }

    /**
     * Sets a bonus row to share * base for each resource, unrounded.
     *
     * @param ProductionIndex $productionIndex
     * @param Resources $row
     * @param float $metalShare
     * @param float $crystalShare
     * @param float $deuteriumShare
     * @return void
     */
    private function setResourceBonus(ProductionIndex $productionIndex, Resources $row, float $metalShare, float $crystalShare, float $deuteriumShare): void
    {
        $row->metal->set($this->getBase($productionIndex, 'metal') * $metalShare);
        $row->crystal->set($this->getBase($productionIndex, 'crystal') * $crystalShare);
        $row->deuterium->set($this->getBase($productionIndex, 'deuterium') * $deuteriumShare);
    }

    /**
     * Sets a bonus row's energy to share * floored energy source, unrounded.
     *
     * @param ProductionIndex $productionIndex
     * @param Resources $row
     * @param float $share
     * @return void
     */
    private function setEnergyBonus(ProductionIndex $productionIndex, Resources $row, float $share): void
    {
        // Do not apply the bonus to consumption.
        if ($share > 0 && $productionIndex->mine->energy->get() > 0) {
            $row->energy->set($productionIndex->mine->energy->get() * $share);
        }
    }

    /**
     * Calculates Plasma Technology's production bonus amount.
     *
     * @param ProductionIndex $productionIndex
     * @return void
     */
    private function calculatePlasmaTech(ProductionIndex $productionIndex): void
    {
        $this->plasma_technology_level = $this->playerService->getResearchLevel('plasma_technology');

        $this->setResourceBonus(
            $productionIndex,
            $productionIndex->plasma_technology,
            0.01 * $this->plasma_technology_level,
            0.0066 * $this->plasma_technology_level,
            0.0033 * $this->plasma_technology_level
        );
    }

    /**
     * Calculates Engineer bonus (energy).
     *
     * @param ProductionIndex $productionIndex
     * @return void
     */
    private function calculateEngineer(ProductionIndex $productionIndex): void
    {
        $this->setEnergyBonus($productionIndex, $productionIndex->engineer, $this->getEnergyBonusShares()['engineer']);
    }

    /**
     * Calculates Geologist bonus (+10% mine production).
     *
     * @param ProductionIndex $productionIndex
     * @return void
     */
    private function calculateGeologist(ProductionIndex $productionIndex): void
    {
        if (!$this->playerService->hasGeologist()) {
            return;
        }

        $this->setResourceBonus($productionIndex, $productionIndex->geologist, 0.1, 0.1, 0.1);
    }

    /**
     * Calculates Character Class bonus
     * - Collector: +25% mines, +10% energy
     *
     * @param ProductionIndex $productionIndex
     * @return void
     */
    private function calculateCharacterClass(ProductionIndex $productionIndex): void
    {
        if (!$this->characterClassService) {
            return;
        }

        $mineBonus = $this->characterClassService->getMineProductionBonus($this->playerService->getUser(), $this->getClassEnhancement());
        if ($mineBonus > 1.0) {
            $share = $mineBonus - 1.0;
            $this->setResourceBonus($productionIndex, $productionIndex->character_class, $share, $share, $share);
        }

        $this->setEnergyBonus($productionIndex, $productionIndex->character_class, $this->getEnergyBonusShares()['character_class']);
    }

    /**
     * Calculates the alliance class bonus: Traders +5% mine production and +5% energy, on the same truncated base as
     * Geologist and Commanding Staff (reproduces a live resource settings page exactly).
     *
     * @param ProductionIndex $productionIndex
     * @return void
     */
    private function calculateAllianceClass(ProductionIndex $productionIndex): void
    {
        $share = app(AllianceClassService::class)->getProductionBonus($this->playerService->getUser());
        if ($share > 0) {
            $this->setResourceBonus($productionIndex, $productionIndex->alliance_class, $share, $share, $share);
        }

        $this->setEnergyBonus($productionIndex, $productionIndex->alliance_class, $this->getEnergyBonusShares()['alliance_class']);
    }

    /**
     * Calculates Crawler production bonus (resources only, not energy consumption)
     * Crawlers provide production bonus based on:
     * - Number of crawlers on planet
     * - Mine levels (determines max usable crawlers)
     * - Each crawler provides 0.02% bonus per resource type
     * - Collector class gets +50% crawler bonus
     * - The total bonus is capped at 50%
     *
     * Note: Energy consumption is calculated separately in getCrawlerEnergyConsumption()
     * to avoid counting it multiple times when this is called for each mine.
     *
     * @param ProductionIndex $productionIndex
     * @return void
     */
    private function calculateCrawlerProduction(ProductionIndex $productionIndex): void
    {
        // Get number of crawlers on planet
        $crawlerCount = $this->planetService->getObjectAmount('crawler');

        if ($crawlerCount <= 0) {
            return;
        }

        // Get crawler percentage setting (0-10, where 10 = 100%)
        $crawlerPercentage = $this->planetService->getBuildingPercent('crawler') / 10;

        // Calculate maximum usable crawlers based on mine levels
        $maxCrawlers = $this->getMaxUsableCrawlers();

        // Use the lesser of actual crawlers or max usable crawlers
        $effectiveCrawlers = min($crawlerCount, $maxCrawlers);

        if ($effectiveCrawlers <= 0) {
            return;
        }

        // Base crawler bonus: each crawler provides 0.02% bonus
        $crawlerBaseBonus = $effectiveCrawlers * 0.0002 * $crawlerPercentage;

        // Apply character class multiplier (Collector: +50% crawler effectiveness)
        if ($this->characterClassService) {
            $user = $this->playerService->getUser();
            $crawlerMultiplier = $this->characterClassService->getCrawlerBonusMultiplier($user, $this->getClassEnhancement());
            $crawlerBaseBonus *= $crawlerMultiplier;
        }

        // The total crawler bonus is capped at 50%.
        $crawlerBaseBonus = min(self::CRAWLER_BONUS_CAP, $crawlerBaseBonus);

        $this->setResourceBonus($productionIndex, $productionIndex->crawler, $crawlerBaseBonus, $crawlerBaseBonus, $crawlerBaseBonus);
    }

    /**
     * Calculate crawler energy consumption
     * This is separate from production bonus to avoid counting energy multiple times.
     * Energy consumption: 50 energy per crawler at 100%, 100 energy at 150%
     *
     * @return int Negative value representing energy consumption
     */
    public function getCrawlerEnergyConsumption(): int
    {
        // Get number of crawlers on planet
        $crawlerCount = $this->planetService->getObjectAmount('crawler');

        if ($crawlerCount <= 0) {
            return 0;
        }

        // Get crawler percentage setting (0-10, where 10 = 100%)
        $crawlerPercentage = $this->planetService->getBuildingPercent('crawler') / 10;

        // Calculate maximum usable crawlers based on mine levels
        $maxCrawlers = $this->getMaxUsableCrawlers();

        // Use the lesser of actual crawlers or max usable crawlers
        $effectiveCrawlers = min($crawlerCount, $maxCrawlers);

        if ($effectiveCrawlers <= 0) {
            return 0;
        }

        // Crawlers consume energy: 50 energy per crawler at 100%
        // At overload (>100%), energy consumption scales: at 150% = 100 energy per crawler
        // Formula: base_energy * percentage + (percentage > 1 ? base_energy * (percentage - 1) : 0)
        $baseEnergy = 50;
        $energyConsumption = $baseEnergy * $crawlerPercentage;

        // Add extra energy cost for overload (>100%)
        if ($crawlerPercentage > 1.0) {
            $energyConsumption += $baseEnergy * ($crawlerPercentage - 1.0);
        }

        return -((int)floor($effectiveCrawlers * $energyConsumption));
    }

    /**
     * Calculate maximum usable crawlers based on mine levels.
     * Formula: max crawlers = floor((metal mine level + crystal mine level + deuterium mine level) * per level),
     * 8 per level, for a Collector with Geologist 8 * (1 + 10% * (1 + class enhancement)) (unverified).
     *
     * @return int
     */
    public function getMaxUsableCrawlers(): int
    {
        $metalMineLevel = $this->planetService->getObjectLevel('metal_mine');
        $crystalMineLevel = $this->planetService->getObjectLevel('crystal_mine');
        $deuteriumMineLevel = $this->planetService->getObjectLevel('deuterium_synthesizer');

        $perLevel = CharacterClassService::CRAWLERS_PER_MINE_LEVEL;
        if ($this->characterClassService) {
            $perLevel = $this->characterClassService->getCrawlersPerMineLevel($this->playerService->getUser(), $this->playerService->hasGeologist(), $this->getClassEnhancement());
        }

        // A tiny tolerance so that an exact whole number is not floored to one below.
        return (int)floor(($metalMineLevel + $crystalMineLevel + $deuteriumMineLevel) * $perLevel + 1e-9);
    }

    /**
     * Class enhancement of the player (lifeform slot-18 research), 0 without lifeforms.
     *
     * @return float
     */
    private function getClassEnhancement(): float
    {
        return $this->getLifeformService()->getClassEnhancement($this->playerService);
    }

    /**
     * Calculates Commanding Staff bonus (+2% mine production, +2% energy).
     * Commanding Staff is activated when a player has all officers activated
     *
     * @param ProductionIndex $productionIndex
     * @return void
     */
    private function calculateCommandingStaff(ProductionIndex $productionIndex): void
    {
        if (!$this->playerService->hasCommandingStaff()) {
            return;
        }

        $this->setResourceBonus($productionIndex, $productionIndex->commanding_staff, 0.02, 0.02, 0.02);
        $this->setEnergyBonus($productionIndex, $productionIndex->commanding_staff, $this->getEnergyBonusShares()['commanding_staff']);
    }

    /**
     * Scales positive resource production (mine, planet slot and all resource bonuses) by the production
     * factor. Energy and negative values (the fusion reactor's deuterium burn) are not scaled.
     *
     * @param ProductionIndex $productionIndex
     * @param float $production_factor
     * @return void
     */
    private function applyProductionFactor(ProductionIndex $productionIndex, float $production_factor): void
    {
        if ($production_factor >= 1) {
            return;
        }

        $rows = [
            $productionIndex->mine,
            $productionIndex->planet_slot,
            $productionIndex->plasma_technology,
            $productionIndex->engineer,
            $productionIndex->geologist,
            $productionIndex->character_class,
            $productionIndex->alliance_class,
            $productionIndex->crawler,
            $productionIndex->commanding_staff,
            $productionIndex->items,
            $productionIndex->lifeform_buildings,
            $productionIndex->lifeform_research,
        ];

        foreach ($rows as $row) {
            foreach (['metal', 'crystal', 'deuterium'] as $resource) {
                if ($row->{$resource}->get() > 0) {
                    $row->{$resource}->set($row->{$resource}->get() * $production_factor);
                }
            }
        }
    }

    /**
     * Lifeform service, resolved lazily when the caller did not set one.
     *
     * @return Lifeforms
     */
    private function getLifeformService(): Lifeforms
    {
        return $this->lifeformService ??= app(Lifeforms::class);
    }

    /**
     * Calculates the lifeform building bonus of this planet: e.g. Rock'tal Magma Forge, Crystal Refinery and
     * Deuterium Synthesiser +2% per level, Human High Energy Smelting and Fusion-Powered Production. Only the
     * planet's active species counts. Added to the other bonuses on the same truncated mine base (live).
     *
     * @param ProductionIndex $productionIndex
     * @return void
     */
    private function calculateLifeformBuildings(ProductionIndex $productionIndex): void
    {
        $lifeforms = $this->getLifeformService();

        $this->setResourceBonus(
            $productionIndex,
            $productionIndex->lifeform_buildings,
            $lifeforms->sumBuildingEffect($this->planetService, LifeformEffectType::MetalProduction),
            $lifeforms->sumBuildingEffect($this->planetService, LifeformEffectType::CrystalProduction),
            $lifeforms->sumBuildingEffect($this->planetService, LifeformEffectType::DeuteriumProduction)
        );
        $this->setEnergyBonus($productionIndex, $productionIndex->lifeform_buildings, $this->getEnergyBonusShares()['lifeform_buildings']);
    }

    /**
     * Calculates the lifeform research bonus: the empire-wide total of every production research (each planet's
     * levels scaled by 1 + XP + tech boost of that planet), added to the other bonuses on the same truncated
     * mine base (live).
     *
     * @param ProductionIndex $productionIndex
     * @return void
     */
    private function calculateLifeformResearch(ProductionIndex $productionIndex): void
    {
        $lifeforms = $this->getLifeformService();

        $this->setResourceBonus(
            $productionIndex,
            $productionIndex->lifeform_research,
            $lifeforms->sumResearchEffect($this->playerService, LifeformEffectType::MetalProduction),
            $lifeforms->sumResearchEffect($this->playerService, LifeformEffectType::CrystalProduction),
            $lifeforms->sumResearchEffect($this->playerService, LifeformEffectType::DeuteriumProduction)
        );
        $this->setEnergyBonus($productionIndex, $productionIndex->lifeform_research, $this->getEnergyBonusShares()['lifeform_research']);
    }

    /**
     * Calculates active item bonuses
     *
     * @param ProductionIndex $productionIndex
     * @return void
     */
    private function calculateItems(ProductionIndex $productionIndex): void
    {
        // Metal, crystal, deuterium and resource boosters on this planet join the additive bonus sum (live).
        $items = resolve(ItemActivationService::class);
        $userId = $this->playerService->getId();
        $planetId = $this->planetService->getPlanetId();
        $time = $this->playerService->getReferenceTime();
        $this->setResourceBonus(
            $productionIndex,
            $productionIndex->items,
            $items->productionShare($userId, $planetId, 'metal', $time),
            $items->productionShare($userId, $planetId, 'crystal', $time),
            $items->productionShare($userId, $planetId, 'deuterium', $time)
        );
        $this->setEnergyBonus($productionIndex, $productionIndex->items, $this->getEnergyBonusShares()['items']);
    }

    /**
     * Calculates total production, sum of all production + bonuses.
     *
     * @param ProductionIndex $productionIndex
     * @return void
     */
    private function calculateTotal(ProductionIndex $productionIndex): void
    {
        $productionIndex->total->add($productionIndex->basic);
        $productionIndex->total->add($productionIndex->mine);
        $productionIndex->total->add($productionIndex->plasma_technology);
        $productionIndex->total->add($productionIndex->planet_slot);
        $productionIndex->total->add($productionIndex->engineer);
        $productionIndex->total->add($productionIndex->geologist);
        $productionIndex->total->add($productionIndex->character_class);
        $productionIndex->total->add($productionIndex->alliance_class);
        $productionIndex->total->add($productionIndex->crawler);
        $productionIndex->total->add($productionIndex->commanding_staff);
        $productionIndex->total->add($productionIndex->items);
        $productionIndex->total->add($productionIndex->lifeform_buildings);
        $productionIndex->total->add($productionIndex->lifeform_research);
    }
}
