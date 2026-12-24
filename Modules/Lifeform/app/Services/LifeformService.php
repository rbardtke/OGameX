<?php

namespace Modules\Lifeform\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Lifeform\Models\LifeformQueue;
use Modules\Lifeform\Models\PlanetLifeformTierCooldown;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Abstracts\LifeformObject;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\GameObjects\Models\LifeformBuildingObject;
use OGame\GameObjects\Models\LifeformResearchObject;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Planet;
use OGame\Models\PlanetLifeformLevel;
use OGame\Models\PlanetLifeformResearchSlot;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Models\UserLifeformXp;
use OGame\Services\DarkMatterService;
use OGame\Services\DirectiveService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetLockService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use OGame\Services\UnitQueueService;

/**
 * Lifeform rules and queries: universe flag, species per planet, lifeform building and research levels.
 *
 * Stateless: per-planet levels are cached on the PlanetService instance (see PlanetService::getLifeformLevels()),
 * so this service is safe to resolve anywhere. This is the entry point for the production, energy, cost, time and
 * fleet hooks that read lifeform effects.
 *
 * @package OGame\Services
 */
class LifeformService
{
    /**
     * Highest lifeform XP level that counts (live).
     */
    /**
     * Artefacts to choose another discovered species' research for a slot, by tier. Live (Lifeforms FAQ).
     *
     * @var array<int, int>
     */
    public const array ARTEFACT_PICK_PRICES = [1 => 200, 2 => 400, 3 => 600];

    /** A reset tier's previous picks can be restored for this long. Live (Lifeforms FAQ): 60 minutes. */
    public const int RESTORE_SECONDS = 3600;

    /**
     * Cooldown of the next free reset per technology that was in the tier, by tier. Live: the cooldown depends on the
     * number of active techs; the hours are from a 2022 forum post.
     *
     * @var array<int, int>
     */
    public const array RESET_COOLDOWN_PER_TECH = [1 => 8 * 3600, 2 => 16 * 3600, 3 => 24 * 3600];

    public const XP_MAX_LEVEL = 100;

    /**
     * Effect bonus per XP level on every lifeform research of planets where that species is active: +0.1% per level
     * (live, read back from the lifeform bonuses page).
     */
    public const XP_BONUS_PER_LEVEL = 0.001;

    /**
     * Cap of the energy consumption reduction (no cap is known for the Disruption Chamber; the general 99% cap of
     * lifeform reductions is assumed). Confidence: unverified.
     */
    public const ENERGY_CONSUMPTION_REDUCTION_MAX = 0.99;

    /**
     * Cap of all lifeform cost discounts on one object together. Confidence: 3rd-party.
     */
    public const COST_REDUCTION_MAX = 0.99;

    /**
     * Cap of all lifeform time cuts on one object together (each cut also has its own cap). Confidence: serverData.
     */
    public const TIME_REDUCTION_MAX = 0.99;

    /**
     * sumResearchEffect() results per player, valid for the research weights they were summed from (a sum only
     * depends on the weights and its arguments).
     *
     * @var array<int, array{weights: array<int, float>, sums: array<string, float>}>
     */
    private array $researchEffectSums = [];

    public function __construct(private SettingsService $settingsService, private PlanetLockService $planetLockService)
    {
    }

    /**
     * Whether lifeforms are enabled in this universe.
     */
    public function isEnabled(): bool
    {
        return $this->settingsService->lifeformsEnabled();
    }

    /**
     * Whether a lifeform can live on this planet at all (planets only, not moons).
     */
    public function canHaveLifeform(PlanetService $planet): bool
    {
        return $planet->isPlanet();
    }

    /**
     * Active species of a planet (None if no species has been chosen, or for moons).
     */
    public function getSpecies(PlanetService $planet): LifeformSpecies
    {
        if (!$this->canHaveLifeform($planet)) {
            return LifeformSpecies::None;
        }

        return $planet->getLifeformSpecies();
    }

    /**
     * Level of a lifeform building on a planet.
     *
     * @param PlanetService $planet
     * @param int $object_id Lifeform building id (e.g. 12106 Magma Forge).
     * @param bool $active_only When true (default), buildings of a species other than the planet's active species
     *  count as level 0: their levels are kept (and count for points) but have no effect.
     * @return int
     */
    public function getBuildingLevel(PlanetService $planet, int $object_id, bool $active_only = true): int
    {
        if ($active_only && LifeformSpecies::fromObjectId($object_id) !== $this->getSpecies($planet)) {
            return 0;
        }

        return $planet->getLifeformLevel($object_id);
    }

    /**
     * Price of one level of a lifeform building or research, as the player pays it: the full price less the
     * lifeform cost discounts of the planet (see getCostReduction()). Points keep counting the full price
     * (GameObjectPrice / ObjectService::getObjectCumulativeCost()).
     *
     * @param PlanetService $planet
     * @param int $object_id
     * @param int $level
     * @return Resources
     */
    public function getPrice(PlanetService $planet, int $object_id, int $level): Resources
    {
        $object = ObjectService::getLifeformObjectById($object_id);

        return $object->price->forLevel($level, $this->getCostReduction($planet, $object_id));
    }

    /**
     * Lifeform cost discount (fraction) on an object built or researched on this planet, at most
     * COST_REDUCTION_MAX. Rule: 3rd-party, not checked against an in-game cost (Improved Stellarator matches the
     * live bonuses page). Only the planet's active species' buildings count; a building being upgraded counts at
     * its current level (Megalith on itself).
     *
     * - Mineral Research Centre: -0.5% per level on the planet's metal mine, crystal mine and deuterium synthesizer;
     * - Megalith: -1% per level on the planet's Rock'tal buildings;
     * - the species' research building: -0.25% per level from level 2 on lifeform research of the planet;
     * - Improved Stellarator (research, empire-wide, XP and tech boost scaled): -0.15% per level on plasma
     *   technology, at most 50%.
     *
     * @param PlanetService $planet
     * @param int $object_id
     * @return float
     */
    public function getCostReduction(PlanetService $planet, int $object_id): float
    {
        if (!$this->isEnabled()) {
            return 0.0;
        }

        $reduction = $this->sumBuildingEffect($planet, LifeformEffectType::CostReduction, $object_id, true);

        if (LifeformSpecies::fromObjectId($object_id) !== LifeformSpecies::None) {
            if (ObjectService::getLifeformObjectById($object_id) instanceof LifeformResearchObject) {
                $reduction += $this->sumBuildingEffect($planet, LifeformEffectType::LifeformResearchCostReduction, null, true);
            }
        } else {
            $player = $planet->getPlayer();
            if ($player !== null) {
                $reduction += $this->sumResearchEffect($player, LifeformEffectType::CostReduction, $object_id, true);
            }
        }

        return min(self::COST_REDUCTION_MAX, $reduction);
    }

    /**
     * Build time in seconds of one level of a lifeform building on a planet.
     *
     * Live: `L * base * factor^L / ((1 + robotics) * 2^nanite) / economy speed`, at least 1 second, rounded down
     * (public ogame-go tables and formula; matched to the second on a live timer, confidence live), less the
     * Megalith's cut on Rock'tal buildings (the live timer includes it).
     *
     * @param PlanetService $planet
     * @param int $object_id
     * @param int $level The level being built.
     * @return int
     */
    public function getBuildingConstructionTime(PlanetService $planet, int $object_id, int $level): int
    {
        $object = ObjectService::getLifeformBuildingObjectById($object_id);

        $robotics = $planet->getObjectLevel('robot_factory');
        $nanite = $planet->getObjectLevel('nano_factory');

        $seconds = $object->getBaseSeconds($level) / ((1 + $robotics) * 2 ** $nanite);
        $seconds /= max(1, $this->settingsService->economySpeed());
        $seconds *= 1 - $this->getLifeformBuildingTimeReduction($planet, $object_id);

        return (int)floor(max(1, $seconds));
    }

    /**
     * Research time in seconds of one level of a lifeform research on a planet.
     *
     * Live: `L * base * factor^L / economy speed`, at least 1 second, rounded down; no research lab divisor
     * (public ogame-go tables and formula; matched to the second on a live timer, confidence live), less the
     * research building and the research-time techs (see getLifeformResearchTimeReduction()).
     *
     * @param PlanetService $planet
     * @param int $object_id
     * @param int $level The level being researched.
     * @return int
     */
    public function getResearchTime(PlanetService $planet, int $object_id, int $level): int
    {
        $object = ObjectService::getLifeformResearchObjectById($object_id);

        $seconds = $object->getBaseSeconds($level) / max(1, $this->settingsService->economySpeed());
        $seconds *= 1 - $this->getLifeformResearchTimeReduction($planet, $object_id);

        return (int)floor(max(1, $seconds));
    }

    /**
     * Time cut (fraction) on a lifeform building of this planet: the Megalith -1% per level on Rock'tal buildings,
     * at most 50% (serverData; matched on a live timer). Overall cap TIME_REDUCTION_MAX.
     *
     * @param PlanetService $planet
     * @param int $object_id
     * @return float
     */
    public function getLifeformBuildingTimeReduction(PlanetService $planet, int $object_id): float
    {
        return min(self::TIME_REDUCTION_MAX, $this->sumBuildingEffect($planet, LifeformEffectType::BuildTimeReduction, $object_id, true));
    }

    /**
     * Time cut (fraction) on a lifeform research of this planet: the species' research building -2% per level (its
     * planet only, not XP scaled, cap 99%) plus the empire-wide research-time techs for all research (Research AI,
     * Improved Lab Technology, Neuro-Interface, Efficient Swarm Intelligence 0.1%, Robot Assistants 0.2% per
     * level, each XP and tech boost scaled and capped at 99%), together at most TIME_REDUCTION_MAX.
     * Confidence: serverData (one live timer reproduced to the second).
     *
     * @param PlanetService $planet
     * @param int $object_id
     * @return float
     */
    public function getLifeformResearchTimeReduction(PlanetService $planet, int $object_id): float
    {
        if (!$this->isEnabled()) {
            return 0.0;
        }

        $cut = $this->sumBuildingEffect($planet, LifeformEffectType::LifeformResearchTimeReduction, null, true);
        $player = $planet->getPlayer();
        if ($player !== null) {
            $cut += $this->sumResearchEffect($player, LifeformEffectType::ResearchTimeReduction, $object_id, true);
        }

        return min(self::TIME_REDUCTION_MAX, $cut);
    }

    /**
     * Lifeform time cut (fraction) on a normal research: the research-time techs for all research plus those for
     * this research only (e.g. Improved Stellarator on plasma, Supercomputer on astrophysics), each XP and tech
     * boost scaled and capped at 99%, together at most TIME_REDUCTION_MAX. It multiplies after the officer and
     * class cut (Technocrat and Discoverer add up first). Confidence: serverData; the order fits two live timers
     * within 1%.
     *
     * @param PlayerService $player
     * @param int $research_id
     * @return float
     */
    public function getResearchTimeReduction(PlayerService $player, int $research_id): float
    {
        return min(self::TIME_REDUCTION_MAX, $this->sumResearchEffect($player, LifeformEffectType::ResearchTimeReduction, $research_id, true));
    }

    /**
     * Lifeform time cut (fraction) on a normal building: research for the Terraformer (High-Performance
     * Terraformer, Plasma Terraformer), the Missile Silo (Optimised Silo Construction Method) and the Alliance
     * Depot (Depot AI), 0.2% per level each, XP and tech boost scaled, capped at 99% each and together.
     * Confidence: serverData.
     *
     * @param PlayerService $player
     * @param int $building_id
     * @return float
     */
    public function getBuildingTimeReduction(PlayerService $player, int $building_id): float
    {
        return min(self::TIME_REDUCTION_MAX, $this->sumResearchEffect($player, LifeformEffectType::BuildTimeReduction, $building_id, true));
    }

    /**
     * Time cut (fraction) on ships built on this planet (not defence): Automatised Assembly Centre -2% per level
     * (cap 99%), Ship Manufacturing Hall -1.5% per level (cap 70%), together at most TIME_REDUCTION_MAX.
     * Confidence: serverData.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getShipTimeReduction(PlanetService $planet): float
    {
        return min(self::TIME_REDUCTION_MAX, $this->sumBuildingEffect($planet, LifeformEffectType::ShipBuildTimeReduction, null, true));
    }

    /**
     * Energy used by a lifeform building at its current level on the planet, or 0 when its species is not
     * active there. Null when the live value is not known. Not yet added to the planet's consumption (energy hook).
     *
     * @param PlanetService $planet
     * @param LifeformBuildingObject $object
     * @return int|null
     */
    public function getBuildingEnergyConsumption(PlanetService $planet, LifeformBuildingObject $object): int|null
    {
        $level = $this->getBuildingLevel($planet, $object->id);
        if ($level === 0) {
            return 0;
        }

        return $object->getEnergyConsumption($level);
    }

    /**
     * Energy used by the lifeform buildings of the planet's active species, summed (buildings whose live value is
     * not known count as 0). 0 when lifeforms are off.
     *
     * @param PlanetService $planet
     * @return int
     */
    public function getPlanetBuildingEnergyConsumption(PlanetService $planet): int
    {
        if (!$this->isEnabled()) {
            return 0;
        }

        $species = $this->getSpecies($planet);
        if ($species === LifeformSpecies::None) {
            return 0;
        }

        $total = 0;
        for ($index = 1; $index <= LifeformSpecies::BUILDING_COUNT; $index++) {
            $total += $this->getBuildingEnergyConsumption($planet, ObjectService::getLifeformBuildingObjectById($species->buildingId($index))) ?? 0;
        }

        return $total;
    }

    /**
     * Reduction of the planet's whole energy consumption (Disruption Chamber -0.5% per level, live), at most
     * ENERGY_CONSUMPTION_REDUCTION_MAX.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getEnergyConsumptionReduction(PlanetService $planet): float
    {
        return min(self::ENERGY_CONSUMPTION_REDUCTION_MAX, $this->sumBuildingEffect($planet, LifeformEffectType::EnergyConsumptionReduction));
    }

    /**
     * Why a lifeform object cannot be queued on this planet right now, or null if it can.
     *
     * Sandbox rules: building requirements, population and the energy needed to build are not enforced.
     *
     * @param PlanetService $planet
     * @param LifeformObject $object
     * @return string|null User-facing message.
     */
    public function getQueueError(PlanetService $planet, LifeformObject $object): string|null
    {
        if (!$this->isEnabled()) {
            return __('t_lifeforms.error.disabled');
        }

        if (!$this->canHaveLifeform($planet)) {
            return __('t_lifeforms.error.not_a_planet');
        }

        if ($planet->getPlayer()?->isInVacationMode()) {
            return __('t_lifeforms.error.vacation_mode');
        }

        $species = $this->getSpecies($planet);
        if ($species === LifeformSpecies::None) {
            return __('t_lifeforms.error.no_species');
        }

        if ($object instanceof LifeformBuildingObject && $object->species !== $species) {
            return __('t_lifeforms.error.wrong_species');
        }

        if ($object instanceof LifeformResearchObject && $this->getSlotPick($planet, $species, $object->getSlot()) !== $object->id) {
            return __('t_lifeforms.error.research_not_in_slot');
        }

        // A research slot without the population of its tier is deactivated and cannot be researched.
        if ($object instanceof LifeformResearchObject) {
            $populationService = resolve(LifeformPopulationService::class);
            if (!$populationService->isSlotPopulated($populationService->getTierPopulations($planet), $object->getSlot())) {
                return __('t_lifeforms.error.population_too_low');
            }
        }

        return null;
    }

    /**
     * Research that sits in a slot of a species' slot set on this planet: the explicit pick, or the species' own
     * research for that slot.
     *
     * @param PlanetService $planet
     * @param LifeformSpecies $species
     * @param int $slot 1-18
     * @return int Research id.
     */
    public function getSlotPick(PlanetService $planet, LifeformSpecies $species, int $slot): int
    {
        return $planet->getLifeformResearchSlotPicks()[$species->value][$slot] ?? $species->researchId($slot);
    }

    /**
     * The 18 research of a species' slot set on this planet: slot => research id.
     *
     * @param PlanetService $planet
     * @param LifeformSpecies $species
     * @return array<int, int>
     */
    public function getSlotPicks(PlanetService $planet, LifeformSpecies $species): array
    {
        if ($species === LifeformSpecies::None) {
            return [];
        }

        $picks = [];
        for ($slot = 1; $slot <= LifeformSpecies::RESEARCH_SLOT_COUNT; $slot++) {
            $picks[$slot] = $this->getSlotPick($planet, $species, $slot);
        }

        return $picks;
    }

    /**
     * Levels of the research that is active on this planet (the active species' slot set): research id => level.
     * Empty when the planet has no species. This is what empire-wide lifeform research effects sum over.
     *
     * @param PlanetService $planet
     * @return array<int, int>
     */
    public function getActiveResearchLevels(PlanetService $planet): array
    {
        $populationService = resolve(LifeformPopulationService::class);
        $tiers = $populationService->getTierPopulations($planet);
        $levels = [];
        foreach ($this->slotsWithBonuses($this->getSlotPicks($planet, $this->getSpecies($planet))) as $slot => $objectId) {
            // A slot without the population of its tier is deactivated (its level is kept).
            if ($populationService->isSlotPopulated($tiers, $slot)) {
                $levels[$objectId] = $planet->getLifeformLevel($objectId);
            }
        }

        return $levels;
    }

    /**
     * The slots of a planet's slot set whose research counts, whatever its population. An empty slot (its tier was
     * reset) has none, and while a tier has an empty slot, the tiers after it give no bonuses.
     *
     * @param array<int, int> $picks Slot => research id (0: empty), of all 18 slots.
     * @return array<int, int> Slot => research id.
     */
    private function slotsWithBonuses(array $picks): array
    {
        $emptySlots = array_keys($picks, 0, true);
        $lastTier = $emptySlots === [] ? PHP_INT_MAX : LifeformSpecies::tierOfSlot(min($emptySlots));

        return array_filter($picks, fn (int $objectId, int $slot): bool => $objectId !== 0 && LifeformSpecies::tierOfSlot($slot) <= $lastTier, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Level of a lifeform research on a planet.
     *
     * @param PlanetService $planet
     * @param int $object_id
     * @param bool $active_only When true (default), research that is not in the active species' slot set counts as
     *  level 0: its level is kept (and counts for points) but has no effect.
     * @return int
     */
    public function getResearchLevel(PlanetService $planet, int $object_id, bool $active_only = true): int
    {
        if ($active_only) {
            return $this->getActiveResearchLevels($planet)[$object_id] ?? 0;
        }

        return $planet->getLifeformLevel($object_id);
    }

    /**
     * Put a research into an empty slot (live: slots are filled after their tier was reset; single slots cannot be
     * swapped). The planet species' own research is free; another discovered species' research costs 200 / 400 / 600
     * artefacts (tier 1 / 2 / 3). With $object_id null a random research of a discovered species is drawn, free
     * (assumed: live does not say what the gamble costs).
     *
     * @throws Exception
     */
    public function pickResearch(PlanetService $planet, int $slot, int|null $object_id): void
    {
        if ($object_id !== null && ObjectService::getLifeformResearchObjectById($object_id)->getSlot() !== $slot) {
            throw new Exception(__('t_lifeforms.error.wrong_slot'));
        }

        DB::transaction(function () use ($planet, $slot, $object_id) {
            $this->lockPlanet($planet);
            $species = $this->checkCanChangeSlots($planet);
            if ($this->getSlotPick($planet, $species, $slot) !== 0) {
                throw new Exception(__('t_lifeforms.error.slot_not_empty'));
            }
            $player = $planet->getPlayer();
            if ($player === null) {
                throw new Exception(__('t_lifeforms.error.no_species'));
            }
            $known = $this->discoveredSpecies($player);

            if ($object_id === null) {
                $candidates = array_values(array_filter(LifeformSpecies::playable(), fn (LifeformSpecies $s): bool => in_array($s->value, $known, true)));
                $object_id = $candidates[random_int(0, count($candidates) - 1)]->researchId($slot);
            } else {
                $object = ObjectService::getLifeformResearchObjectById($object_id);
                if ($object->species !== $species) {
                    if (!in_array($object->species->value, $known, true)) {
                        throw new Exception(__('t_lifeforms.error.species_not_discovered'));
                    }
                    $price = self::ARTEFACT_PICK_PRICES[LifeformSpecies::tierOfSlot($slot)];
                    $user = User::query()->whereKey($player->getId())->lockForUpdate()->firstOrFail();
                    if ((int)$user->artefacts < $price) {
                        throw new Exception(__('t_lifeforms.error.not_enough_artefacts'));
                    }
                    $user->artefacts = (int)$user->artefacts - $price;
                    $user->save();
                    // Directives: a lifeform research bought with artefacts.
                    resolve(DirectiveService::class)->recordEvent($player->getId(), 'artefact_tech');
                }
            }

            $planet->setLifeformResearchSlotPick($species, $slot, $object_id);
            $this->refreshAfterSlotChange($planet);
        });
    }

    /**
     * Put a research into a slot directly, without the reset/choice rules or costs (setup for tests and admin tools).
     * Not while the slot's current research is queued.
     *
     * @throws Exception
     */
    public function placeResearch(PlanetService $planet, int $slot, int $object_id): void
    {
        if (ObjectService::getLifeformResearchObjectById($object_id)->getSlot() !== $slot) {
            throw new Exception(__('t_lifeforms.error.wrong_slot'));
        }
        DB::transaction(function () use ($planet, $slot, $object_id) {
            $this->lockPlanet($planet);
            $species = $this->checkCanChangeSlots($planet);
            $current = $this->getSlotPick($planet, $species, $slot);
            if ($current === $object_id) {
                return;
            }
            $queued = LifeformQueue::where('planet_id', $planet->getPlanetId())->where('kind', LifeformQueueKind::Research->value)
                ->where('object_id', $current)->where('processed', 0)->where('canceled', 0)->exists();
            if ($queued) {
                throw new Exception(__('t_lifeforms.error.slot_busy'));
            }
            $planet->setLifeformResearchSlotPick($species, $slot, $object_id);
            $this->refreshAfterSlotChange($planet);
        });
    }

    /**
     * Reset a research tier (live): its six slots are emptied and picked again; the research levels are kept and research
     * of the tier in progress is cancelled (resources returned). The previous picks can be restored for an hour.
     * A free reset starts a cooldown for the next free one (8 / 16 / 24 hours per technology that was in the tier); a
     * paid reset (Dark Matter, admin setting) works at any time and starts none.
     *
     * @throws Exception
     */
    public function resetTier(PlanetService $planet, int $tier, bool $paid = false): void
    {
        $species = $this->getSpecies($planet);
        $now = (int)Date::now()->timestamp;
        $price = resolve(SettingsService::class)->lifeformResetDarkMatter();
        // Without a running cooldown every reset is free.
        $paid = $paid && $this->freeResetAt($planet, $tier) > $now;
        if (!$paid && $this->freeResetAt($planet, $tier) > $now) {
            throw new Exception(__('t_lifeforms.error.reset_cooldown'));
        }
        if ($paid && $price <= 0) {
            throw new Exception(__('t_lifeforms.error.reset_paid_unavailable'));
        }
        $picks = [];
        foreach ($this->tierSlots($tier) as $slot) {
            $picks[$slot] = $species === LifeformSpecies::None ? 0 : $this->getSlotPick($planet, $species, $slot);
        }
        if (array_filter($picks) === []) {
            throw new Exception(__('t_lifeforms.error.nothing_to_reset'));
        }
        if ($paid && (int)($planet->getPlayer()?->getUser()->dark_matter ?? 0) < $price) {
            throw new Exception(__('t_lifeforms.error.reset_dark_matter'));
        }

        // Research of the tier in progress or queued is cancelled; its resources are returned.
        $queueService = resolve(LifeformQueueService::class);
        foreach (LifeformQueue::where('planet_id', $planet->getPlanetId())->where('kind', LifeformQueueKind::Research->value)
            ->whereIn('object_id', array_values(array_filter($picks)))->where('processed', 0)->where('canceled', 0)
            ->orderBy('object_level_target')->get() as $item) {
            $queueService->cancel($planet, (int)$item->id);
        }

        DB::transaction(function () use ($planet, $tier, $paid, $price, $now) {
            $this->lockPlanet($planet);
            $species = $this->checkCanChangeSlots($planet);
            $picks = [];
            foreach ($this->tierSlots($tier) as $slot) {
                $picks[$slot] = $this->getSlotPick($planet, $species, $slot);
            }
            if (array_filter($picks) === []) {
                throw new Exception(__('t_lifeforms.error.nothing_to_reset'));
            }
            if ($paid) {
                $player = $planet->getPlayer();
                if ($player === null) {
                    throw new Exception(__('t_lifeforms.error.no_species'));
                }
                try {
                    resolve(DarkMatterService::class)->debit($player->getUser(), $price, DarkMatterTransactionType::LIFEFORM_RESET->value, 'Lifeform research tier ' . $tier . ' reset');
                } catch (Exception) {
                    throw new Exception(__('t_lifeforms.error.reset_dark_matter'));
                }
                PlanetLifeformTierCooldown::query()->where('planet_id', $planet->getPlanetId())->where('species', $species->value)
                    ->where('tier', $tier)->update(['previous_free_reset_at' => null]);
            } else {
                PlanetLifeformTierCooldown::updateOrCreate(
                    ['planet_id' => $planet->getPlanetId(), 'species' => $species->value, 'tier' => $tier],
                    [
                        'free_reset_at' => $now + count(array_filter($picks)) * self::RESET_COOLDOWN_PER_TECH[$tier],
                        'previous_free_reset_at' => $this->freeResetAt($planet, $tier),
                    ]
                );
            }
            foreach ($picks as $slot => $objectId) {
                if ($objectId === 0) {
                    continue;
                }
                PlanetLifeformResearchSlot::updateOrCreate(
                    ['planet_id' => $planet->getPlanetId(), 'species' => $species->value, 'slot' => $slot],
                    ['object_id' => 0, 'previous_object_id' => $objectId, 'reset_at' => $now]
                );
            }
            $planet->forgetLifeformResearchSlotPicks();
            $this->refreshAfterSlotChange($planet);
        });
    }

    /**
     * When the next free reset of a tier is possible (0: now).
     */
    public function freeResetAt(PlanetService $planet, int $tier): int
    {
        return (int)(PlanetLifeformTierCooldown::query()->where('planet_id', $planet->getPlanetId())
            ->where('species', $this->getSpecies($planet)->value)->where('tier', $tier)->value('free_reset_at') ?? 0);
    }

    /**
     * Whether a tier was reset less than an hour ago and its previous picks can be restored.
     */
    public function canRestoreTier(PlanetService $planet, int $tier): bool
    {
        $since = (int)Date::now()->timestamp - self::RESTORE_SECONDS;

        return PlanetLifeformResearchSlot::query()->where('planet_id', $planet->getPlanetId())->where('species', $this->getSpecies($planet)->value)
            ->whereIn('slot', $this->tierSlots($tier))->whereNotNull('previous_object_id')->where('reset_at', '>', $since)->exists();
    }

    /**
     * Restore a tier's picks from before its reset (within an hour, live). Artefacts paid since are not refunded, and
     * once a slot was filled again the reset counts as used: its cooldown stays.
     *
     * @throws Exception
     */
    public function restoreTier(PlanetService $planet, int $tier): void
    {
        DB::transaction(function () use ($planet, $tier) {
            $this->lockPlanet($planet);
            $species = $this->checkCanChangeSlots($planet);
            if (!$this->canRestoreTier($planet, $tier)) {
                throw new Exception(__('t_lifeforms.error.nothing_to_restore'));
            }
            $rows = PlanetLifeformResearchSlot::query()->where('planet_id', $planet->getPlanetId())->where('species', $species->value)
                ->whereIn('slot', $this->tierSlots($tier))->get();
            $queued = LifeformQueue::where('planet_id', $planet->getPlanetId())->where('kind', LifeformQueueKind::Research->value)
                ->whereIn('object_id', $rows->pluck('object_id')->filter()->all())->where('processed', 0)->where('canceled', 0)->exists();
            if ($queued) {
                throw new Exception(__('t_lifeforms.error.slot_busy'));
            }
            // A reset empties every slot of the tier.
            $refilled = $rows->contains(fn (PlanetLifeformResearchSlot $row): bool => (int)$row->object_id !== 0);
            foreach ($rows as $row) {
                if ($row->previous_object_id !== null) {
                    $row->object_id = (int)$row->previous_object_id;
                }
                $row->previous_object_id = null;
                $row->reset_at = null;
                $row->save();
            }
            // Undoing a free reset that was not used also undoes the cooldown it started (assumed).
            $cooldown = PlanetLifeformTierCooldown::query()->where('planet_id', $planet->getPlanetId())
                ->where('species', $species->value)->where('tier', $tier)->first();
            if ($cooldown !== null && $cooldown->previous_free_reset_at !== null) {
                if (!$refilled) {
                    $cooldown->free_reset_at = (int)$cooldown->previous_free_reset_at;
                }
                $cooldown->previous_free_reset_at = null;
                $cooldown->save();
            }
            $planet->forgetLifeformResearchSlotPicks();
            $this->refreshAfterSlotChange($planet);
        });
    }

    /**
     * Species the player has discovered. Until discoveries are tracked: the species of their planets and those they
     * have experience with.
     *
     * @param PlayerService $player
     * @param User|null $user The player's locked row, when the list is changed afterwards.
     * @return array<int, int>
     */
    public function discoveredSpecies(PlayerService $player, User|null $user = null): array
    {
        $user ??= $player->getUser();
        if (is_array($user->lifeforms_discovered)) {
            return array_values(array_map('intval', $user->lifeforms_discovered));
        }
        $known = [];
        foreach ($player->planets->allPlanets() as $planet) {
            if ($planet->getLifeformSpecies() !== LifeformSpecies::None) {
                $known[] = $planet->getLifeformSpecies()->value;
            }
        }
        foreach (LifeformSpecies::playable() as $species) {
            if ($player->getLifeformXpLevel($species) > 0) {
                $known[] = $species->value;
            }
        }

        return array_values(array_unique($known));
    }

    /**
     * @return array<int, int>
     */
    private function tierSlots(int $tier): array
    {
        return range(($tier - 1) * 6 + 1, $tier * 6);
    }

    /**
     * @throws Exception
     */
    private function checkCanChangeSlots(PlanetService $planet): LifeformSpecies
    {
        if (!$this->isEnabled()) {
            throw new Exception(__('t_lifeforms.error.disabled'));
        }
        if ($planet->getPlayer()?->isInVacationMode()) {
            throw new Exception(__('t_lifeforms.error.vacation_mode'));
        }
        $species = $this->getSpecies($planet);
        if ($species === LifeformSpecies::None) {
            throw new Exception(__('t_lifeforms.error.no_species'));
        }

        return $species;
    }

    /**
     * The slot set is empire-wide: production changes on every planet of the player.
     */
    private function refreshAfterSlotChange(PlanetService $planet): void
    {
        $player = $planet->getPlayer();
        if ($player !== null) {
            $player->forgetLifeformResearchWeights();
            $now = (int)Date::now()->timestamp;
            $this->refreshPlanetProduction($planet, $now);
            $this->refreshEmpireProduction($player, $now, $planet->getPlanetId());
        }
    }

    /**
     * Lock the planet row for the rest of the current transaction and reload the planet, so resources, levels,
     * slot picks and queue state are read fresh under the lock. Call inside DB::transaction().
     * Delegates to the core PlanetLockService.
     *
     * @param PlanetService $planet
     * @return void
     */
    public function lockPlanet(PlanetService $planet): void
    {
        $this->planetLockService->lock($planet);
    }

    /**
     * Lifeform XP level of a player for a species.
     *
     * @param PlayerService $player
     * @param LifeformSpecies $species
     * @return int
     */
    public function getXpLevel(PlayerService $player, LifeformSpecies $species): int
    {
        if ($species === LifeformSpecies::None) {
            return 0;
        }

        return $player->getLifeformXpLevel($species);
    }

    /**
     * Set the lifeform XP level of a player for a species (admin/dev setter; this sandbox has no lifeform
     * discovery missions to earn XP).
     *
     * @param PlayerService $player
     * @param LifeformSpecies $species
     * @param int $level 0-100
     * @return void
     * @throws Exception When species or level are out of range.
     */
    public function setXpLevel(PlayerService $player, LifeformSpecies $species, int $level): void
    {
        if ($species === LifeformSpecies::None) {
            throw new Exception(__('t_lifeforms.error.no_species'));
        }

        if ($level < 0 || $level > self::XP_MAX_LEVEL) {
            throw new Exception(__('t_lifeforms.error.xp_out_of_range', ['max' => self::XP_MAX_LEVEL]));
        }

        $player->setLifeformXpLevel($species, $level);

        // XP scales lifeform research on every planet of that species: recalculate production empire-wide.
        $this->refreshEmpireProduction($player, (int)Date::now()->timestamp);
    }

    /**
     * Add experience to a species: level L to L+1 needs 900 × (L+1) XP (live), up to the maximum level. Returns the
     * levels gained. Locks the user row: two finds can be processed at the same time.
     */
    public function addXp(PlayerService $player, LifeformSpecies $species, int $xp): int
    {
        if ($species === LifeformSpecies::None || $xp <= 0) {
            return 0;
        }

        return DB::transaction(function () use ($player, $species, $xp): int {
            User::query()->whereKey($player->getId())->lockForUpdate()->firstOrFail();
            // Read with a lock: a plain read could return older data when the transaction already read something before.
            $key = ['user_id' => $player->getId(), 'species' => $species->value];
            $row = UserLifeformXp::query()->where($key)->lockForUpdate()->first() ?? new UserLifeformXp($key + ['level' => 0, 'xp' => 0]);
            $level = (int)$row->level;
            $points = (int)$row->xp + $xp;
            $gained = 0;
            while ($level < self::XP_MAX_LEVEL && $points >= 900 * ($level + 1)) {
                $points -= 900 * ($level + 1);
                $level++;
                $gained++;
            }
            $row->xp = $level >= self::XP_MAX_LEVEL ? 0 : $points;
            $row->level = $level;
            $row->save();
            if ($gained > 0) {
                $player->setLifeformXpLevel($species, $level);
                $this->refreshEmpireProduction($player, (int)Date::now()->timestamp);
            }

            return $gained;
        });
    }

    /**
     * XP part of the lifeform research factor for a species: 0.001 * min(level, 100) (live).
     *
     * @param PlayerService $player
     * @param LifeformSpecies $species
     * @return float
     */
    public function xpFactor(PlayerService $player, LifeformSpecies $species): float
    {
        return self::XP_BONUS_PER_LEVEL * min($this->getXpLevel($player, $species), self::XP_MAX_LEVEL);
    }

    /**
     * Tech boost of a planet: raises every lifeform research effect of that planet (Metropolis, High-Performance
     * Transformer, Chip Mass Production; Cloning Laboratory for Kaelesh research only). 0 when lifeforms are off.
     *
     * @param PlanetService $planet
     * @param LifeformResearchObject $research The research whose effect is boosted.
     * @return float
     */
    public function techBoost(PlanetService $planet, LifeformResearchObject $research): float
    {
        if (!$this->isEnabled()) {
            return 0.0;
        }

        return $this->techBoostFromLevels($this->getSpecies($planet), $planet->getLifeformLevels(), $research->id);
    }

    /**
     * Tech boost from a planet's stored levels and active species: the TechBoost effects of its lifeform buildings
     * that apply to the research (Metropolis 0.5%, High-Performance Transformer 0.3%, Chip Mass Production 0.4% per
     * level on every research of the planet; Cloning Laboratory 0.25% per level on Kaelesh research only). No cap is
     * known. Confidence: 3rd-party (values in LifeformBuildingObjects; Chip Mass Production disputed, 0.3% elsewhere).
     *
     * @param LifeformSpecies $species
     * @param array<int, int> $levels
     * @param int $research_id
     * @return float
     */
    private function techBoostFromLevels(LifeformSpecies $species, array $levels, int $research_id): float
    {
        return $this->sumBuildingEffectFromLevels($species, $levels, LifeformEffectType::TechBoost, $research_id, false);
    }

    /**
     * Factor on a lifeform research's effect on one planet: 1 + XP factor of the planet's active species
     * + tech boost of that planet.
     *
     * @param PlanetService $planet
     * @param LifeformResearchObject $research
     * @return float
     */
    public function researchEffectFactor(PlanetService $planet, LifeformResearchObject $research): float
    {
        $player = $planet->getPlayer();
        if ($player === null) {
            return 1.0;
        }

        return 1 + $this->xpFactor($player, $this->getSpecies($planet)) + $this->techBoost($planet, $research);
    }

    /**
     * Empire-wide weights of a player's lifeform research: research id => sum over every planet where the research
     * is active of level * (1 + XP factor of the planet's species + tech boost of that planet for the research).
     * Every research effect is perLevel * weight (live: each planet's levels scaled by its own factor, summed).
     *
     * Read in bulk from the database (three queries) rather than from PlanetService instances, which may hold
     * stale per-instance level caches; cached on the PlayerService until a lifeform level, slot pick, species or XP
     * of the player changes (the setters drop the cache).
     *
     * @param PlayerService $player
     * @return array<int, float>
     */
    public function getResearchWeights(PlayerService $player): array
    {
        $cached = $player->getCachedLifeformResearchWeights();
        if ($cached !== null) {
            return $cached;
        }

        $weights = [];
        foreach ($this->getResearchContributions($player) as $research) {
            foreach ($research as $researchId => $row) {
                $weights[$researchId] = ($weights[$researchId] ?? 0.0) + $row['weight'];
            }
        }

        $player->cacheLifeformResearchWeights($weights);

        return $weights;
    }

    /**
     * Each planet's active lifeform research: planet id => research id => slot, level and weight (level * (1 + XP
     * factor of the planet's species + tech boost of that planet for the research)). Not cached.
     *
     * @param PlayerService $player
     * @return array<int, array<int, array{slot: int, level: int, weight: float}>>
     */
    public function getResearchContributions(PlayerService $player): array
    {
        $species = Planet::where('user_id', $player->getId())
            ->where('planet_type', PlanetType::Planet->value)
            ->where('destroyed', 0)
            ->pluck('lifeform_species', 'id')
            ->all();
        $populations = Planet::where('user_id', $player->getId())
            ->where('planet_type', PlanetType::Planet->value)
            ->where('destroyed', 0)
            ->pluck('lifeform_population', 'id')
            ->all();
        $populationService = resolve(LifeformPopulationService::class);

        $planetIds = array_keys($species);
        $levels = [];
        $picks = [];
        if ($planetIds !== []) {
            // Plain rows (no models): this runs for every planet of the player.
            foreach (PlanetLifeformLevel::whereIn('planet_id', $planetIds)->where('level', '>', 0)->toBase()->get(['planet_id', 'object_id', 'level']) as $row) {
                $levels[(int)$row->planet_id][(int)$row->object_id] = (int)$row->level;
            }
            foreach (PlanetLifeformResearchSlot::whereIn('planet_id', $planetIds)->toBase()->get(['planet_id', 'species', 'slot', 'object_id']) as $row) {
                $picks[(int)$row->planet_id][(int)$row->species][(int)$row->slot] = (int)$row->object_id;
            }
        }

        $contributions = [];
        foreach ($species as $planetId => $speciesValue) {
            $planetSpecies = LifeformSpecies::tryFrom((int)$speciesValue) ?? LifeformSpecies::None;
            if ($planetSpecies === LifeformSpecies::None) {
                continue;
            }

            $planetLevels = $levels[$planetId] ?? [];
            $xp = $this->xpFactor($player, $planetSpecies);
            // Each slot needs the population of its tier (a planet never settled counts as full).
            $tiers = LifeformPopulationService::tierPopulationsFrom(
                $populations[$planetId] !== null ? (float)$populations[$planetId] : LifeformPopulationService::livingSpaceFor($planetSpecies, $planetLevels),
                $planetLevels[$planetSpecies->buildingId(4)] ?? 0,
                $planetLevels[$planetSpecies->buildingId(5)] ?? 0
            );
            $slots = [];
            for ($slot = 1; $slot <= LifeformSpecies::RESEARCH_SLOT_COUNT; $slot++) {
                $slots[$slot] = $picks[$planetId][$planetSpecies->value][$slot] ?? $planetSpecies->researchId($slot);
            }
            foreach ($this->slotsWithBonuses($slots) as $slot => $researchId) {
                if (!$populationService->isSlotPopulated($tiers, $slot)) {
                    continue;
                }
                $level = $planetLevels[$researchId] ?? 0;
                if ($level <= 0) {
                    continue;
                }

                $boost = $this->techBoostFromLevels($planetSpecies, $planetLevels, $researchId);
                $contributions[$planetId][$researchId] = ['slot' => $slot, 'level' => $level, 'weight' => $level * (1 + $xp + $boost)];
            }
        }

        return $contributions;
    }

    /**
     * One lifeform research effect for the Lifeform Player Bonuses page: the account total and, per planet, each
     * research that adds to it (slot, level, name, value) with the planet total. Same values as sumResearchEffect().
     *
     * @param PlayerService $player
     * @param LifeformEffectType $type
     * @param int|null $target
     * @return array{total: float, planets: array<int, array{name: string, coordinates: string, total: float, rows: array<int, array{slot: int, level: int, title: string, value: float}>}>}
     */
    public function getResearchEffectBreakdown(PlayerService $player, LifeformEffectType $type, int|null $target = null): array
    {
        $result = ['total' => 0.0, 'planets' => []];
        if (!$this->isEnabled()) {
            return $result;
        }

        $contributions = $this->getResearchContributions($player);
        $planets = Planet::whereIn('id', array_keys($contributions))->get(['id', 'name', 'galaxy', 'system', 'planet'])->keyBy('id');
        foreach ($contributions as $planetId => $research) {
            $rows = [];
            $planetTotal = 0.0;
            foreach ($research as $researchId => $row) {
                $object = ObjectService::getLifeformResearchObjectById($researchId);
                foreach ($object->getEffects($type) as $effect) {
                    if (!$effect->appliesTo($target) || $effect->perLevel === null) {
                        continue;
                    }
                    $value = $effect->perLevel * $row['weight'];
                    $rows[] = ['slot' => $row['slot'], 'level' => $row['level'], 'title' => $object->title, 'value' => $value];
                    $planetTotal += $value;
                }
            }
            if ($rows === []) {
                continue;
            }

            $planet = $planets->get($planetId);
            $result['planets'][] = [
                'name' => (string)($planet->name ?? ''),
                'coordinates' => $planet !== null ? $planet->galaxy . ':' . $planet->system . ':' . $planet->planet : '',
                'total' => $planetTotal,
                'rows' => $rows,
            ];
            $result['total'] += $planetTotal;
        }

        return $result;
    }

    /**
     * Empire-wide sum of one lifeform research effect for a player: over every planet, over the research active
     * there, perLevel * level * (1 + XP + tech boost).
     *
     * @param PlayerService $player
     * @param LifeformEffectType $type
     * @param int|null $target Only effects that apply to this object/ship id/class value (effects without targets
     *  apply to all). Null: every effect of the type.
     * @param bool $cap_each Cap each research's empire-wide total at its own maximum (LifeformEffect::$max) before
     *  adding it up. The caller applies any overall cap.
     * @return float
     */
    public function sumResearchEffect(PlayerService $player, LifeformEffectType $type, int|null $target = null, bool $cap_each = false): float
    {
        if (!$this->isEnabled()) {
            return 0.0;
        }

        $weights = $this->getResearchWeights($player);
        $playerKey = spl_object_id($player);
        if (($this->researchEffectSums[$playerKey]['weights'] ?? null) !== $weights) {
            $this->researchEffectSums[$playerKey] = ['weights' => $weights, 'sums' => []];
        }
        $sumKey = $type->value . '|' . ($target ?? '') . '|' . ($cap_each ? 1 : 0);
        if (isset($this->researchEffectSums[$playerKey]['sums'][$sumKey])) {
            return $this->researchEffectSums[$playerKey]['sums'][$sumKey];
        }

        $sum = 0.0;
        foreach ($weights as $objectId => $weight) {
            foreach (ObjectService::getLifeformResearchObjectById($objectId)->getEffects($type) as $effect) {
                if (!$effect->appliesTo($target) || $effect->perLevel === null) {
                    continue;
                }

                $value = $effect->perLevel * $weight;
                if ($cap_each && $effect->max !== null) {
                    $value = min($value, $effect->max);
                }
                $sum += $value;
            }
        }

        $this->researchEffectSums[$playerKey]['sums'][$sumKey] = $sum;

        return $sum;
    }

    /**
     * Sum of one lifeform building effect on a planet (buildings act locally; only the active species counts).
     *
     * @param PlanetService $planet
     * @param LifeformEffectType $type
     * @param int|null $target See sumResearchEffect().
     * @param bool $cap_each Cap each building's effect at its own maximum before adding it up.
     * @return float
     */
    public function sumBuildingEffect(PlanetService $planet, LifeformEffectType $type, int|null $target = null, bool $cap_each = false): float
    {
        if (!$this->isEnabled()) {
            return 0.0;
        }

        return $this->sumBuildingEffectFromLevels($this->getSpecies($planet), $planet->getLifeformLevels(), $type, $target, $cap_each);
    }

    /**
     * One lifeform building's own effect on a planet (0 when lifeforms are off, its species is not active there or
     * it is not built), e.g. Magma Forge 20: 0.4 metal production.
     *
     * @param PlanetService $planet
     * @param int $object_id
     * @param LifeformEffectType $type
     * @return float
     */
    public function getBuildingEffect(PlanetService $planet, int $object_id, LifeformEffectType $type): float
    {
        $level = $this->isEnabled() ? $this->getBuildingLevel($planet, $object_id) : 0;
        if ($level <= 0) {
            return 0.0;
        }

        $sum = 0.0;
        foreach (ObjectService::getLifeformObjectById($object_id)->getEffects($type) as $effect) {
            if ($effect->appliesTo(null)) {
                $sum += $effect->valueAtLevel($level);
            }
        }

        return $sum;
    }

    /**
     * Sum of one lifeform building effect from a planet's stored levels and active species.
     *
     * @param LifeformSpecies $species
     * @param array<int, int> $levels Object id => level of the planet.
     * @param LifeformEffectType $type
     * @param int|null $target
     * @param bool $cap_each
     * @return float
     */
    private function sumBuildingEffectFromLevels(LifeformSpecies $species, array $levels, LifeformEffectType $type, int|null $target, bool $cap_each): float
    {
        if ($species === LifeformSpecies::None) {
            return 0.0;
        }

        $sum = 0.0;
        for ($index = 1; $index <= LifeformSpecies::BUILDING_COUNT; $index++) {
            $objectId = $species->buildingId($index);
            $level = $levels[$objectId] ?? 0;
            if ($level <= 0) {
                continue;
            }

            foreach (ObjectService::getLifeformObjectById($objectId)->getEffects($type) as $effect) {
                if (!$effect->appliesTo($target)) {
                    continue;
                }

                $value = $effect->valueAtLevel($level);
                if ($cap_each && $effect->max !== null) {
                    $value = min($value, $effect->max);
                }
                $sum += $value;
            }
        }

        return $sum;
    }

    /**
     * Whether a change of this object's level changes production or energy on other planets of the player:
     * lifeform research with a production, energy or class enhancement effect (empire-wide), and buildings that
     * boost the planet's lifeform research.
     *
     * @param LifeformObject $object
     * @return bool
     */
    public function affectsEmpireProduction(LifeformObject $object): bool
    {
        $types = $object instanceof LifeformResearchObject
            ? [LifeformEffectType::MetalProduction, LifeformEffectType::CrystalProduction, LifeformEffectType::DeuteriumProduction,
                LifeformEffectType::EnergyProduction, LifeformEffectType::ClassEnhancement]
            : [LifeformEffectType::TechBoost];

        foreach ($types as $type) {
            if ($object->getEffects($type) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Bring a planet's production up to date after a lifeform change on it: resources accrue until $at at the
     * stored (old) rates, then production and energy are recalculated. Expects the caller to hold the planet lock.
     *
     * @param PlanetService $planet
     * @param int $at Time of the change.
     * @param bool $save_planet
     * @return void
     */
    public function refreshPlanetProduction(PlanetService $planet, int $at, bool $save_planet = true): void
    {
        $planet->updateResourcesUntil($at, false);
        $planet->updateResourceProductionStats(false);
        if ($save_planet) {
            $planet->save();
        }
    }

    /**
     * Recalculate production on the player's other planets after an empire-wide lifeform change (research level,
     * slot pick, species, XP, tech boost). Each planet is first brought up to $at: its buildings and lifeform levels
     * that ended before count from their own end on.
     *
     * Runs after the current transaction commits, and locks one planet at a time, so it never holds two planet
     * locks at once (no lock-order deadlock with planet updates or fleet processing).
     *
     * @param PlayerService $player
     * @param int $at Time of the change.
     * @param int|null $except_planet_id Planet the caller refreshes itself (it holds its lock), or null.
     * @return void
     */
    public function refreshEmpireProduction(PlayerService $player, int $at, int|null $except_planet_id = null): void
    {
        $player->forgetLifeformResearchWeights();
        if (!$this->isEnabled()) {
            return;
        }

        DB::afterCommit(function () use ($player, $at, $except_planet_id) {
            $player->forgetLifeformResearchWeights();
            foreach ($player->planets->allPlanets() as $planet) {
                if ($planet->getPlanetId() === $except_planet_id) {
                    continue;
                }

                DB::transaction(function () use ($planet, $at) {
                    $planet->updateUntil($at);
                    $planet->updateResourceProductionStats();
                });
            }
        });
    }

    /**
     * Class enhancement of a player (slot-18 lifeform research): the empire-wide total of the enhancement research
     * of the player's own class, 0.2% per level, XP and tech boost scaled. Every bonus of that class is multiplied
     * by (1 + this). Mechan General Enhancement and Kaelesh Discoverer Enhancement: live (a live bonus page shows
     * General 1.18% for level 5 at Mecha XP 96 with High-Performance Transformer 15 and Chip Mass Production 10:
     * 5 * 0.2% * (1 + 0.096 + 0.045 + 0.04)); Rock'tal Collector Enhancement: 3rd-party. 0 without a class or
     * without lifeforms.
     *
     * Wired for the economy and research parts (Collector mine, energy and crawler bonuses, crawler limit;
     * Discoverer research time, expedition factor and slots) and the fleet parts (Collector transporter speed and
     * cargo; General combat ship and recycler speed, Recycler/Pathfinder cargo, fuel cut and extra combat levels,
     * see the property services).
     *
     * @param PlayerService $player
     * @return float
     */
    public function getClassEnhancement(PlayerService $player): float
    {
        $class = $player->getUser()->character_class;
        if ($class === null) {
            return 0.0;
        }

        return $this->sumResearchEffect($player, LifeformEffectType::ClassEnhancement, (int)$class);
    }

    /**
     * Expedition flight speed bonus of a player (Telekinetic Drive, 0.1% per level, XP and tech boost scaled): a
     * fraction of each ship's base speed, added to its speed on expeditions (both ways). Live per level; applied
     * like the other speed bonuses (fits expedition fleet speeds in sensor reports, sim). 0 without lifeforms.
     *
     * @param PlayerService $player
     * @return float
     */
    public function getExpeditionSpeedBonus(PlayerService $player): float
    {
        return $this->sumResearchEffect($player, LifeformEffectType::ExpeditionFlightSpeed);
    }

    /**
     * Factor on every bonus of the player's own class: 1 + class enhancement (see getClassEnhancement()).
     *
     * @param PlayerService $player
     * @return float
     */
    public function getClassBonusFactor(PlayerService $player): float
    {
        return 1 + $this->getClassEnhancement($player);
    }

    /**
     * Change the active species of a planet. Sandbox rules: instant and free, no cooldown. Levels of every species
     * and each species' research slot set are kept (switching back restores them); running lifeform building and
     * research queue items of the planet are cancelled with a full refund. Population is not modelled.
     *
     * @param PlanetService $planet
     * @param LifeformSpecies $species
     * @return void
     * @throws Exception When the switch is not allowed (message is user facing).
     */
    public function switchSpecies(PlanetService $planet, LifeformSpecies $species): void
    {
        if ($species === LifeformSpecies::None) {
            throw new Exception(__('t_lifeforms.error.no_species'));
        }

        $this->applySpecies($planet, $species);
    }

    /**
     * Deactivate the planet's lifeform (live "Deactivate"): as a switch, but the planet is left without a species.
     * Population and food are reset, running lifeform queues are cancelled and refunded, all levels are kept for a
     * later reactivation.
     *
     * @param PlanetService $planet
     * @return void
     * @throws Exception When the switch is not allowed.
     */
    public function deactivateSpecies(PlanetService $planet): void
    {
        $this->applySpecies($planet, LifeformSpecies::None);
    }

    /**
     * Set a planet's species (None to deactivate) with the switch rules.
     *
     * @throws Exception When the switch is not allowed.
     */
    private function applySpecies(PlanetService $planet, LifeformSpecies $species): void
    {
        DB::transaction(function () use ($planet, $species) {
            $this->lockPlanet($planet);

            if (!$this->isEnabled()) {
                throw new Exception(__('t_lifeforms.error.disabled'));
            }

            if (!$this->canHaveLifeform($planet)) {
                throw new Exception(__('t_lifeforms.error.not_a_planet'));
            }

            if ($planet->getPlayer()?->isInVacationMode()) {
                throw new Exception(__('t_lifeforms.error.vacation_mode'));
            }

            if ($planet->getLifeformSpecies() === $species) {
                return;
            }

            // While the Mecha Shipyard builds, the planet's lifeform cannot be changed (live).
            if (resolve(UnitQueueService::class)->orderCount($planet, UnitQueueService::MECHA_SHIPYARD) > 0) {
                throw new Exception(__('t_lifeforms.error.mecha_shipyard_busy'));
            }

            // Resources up to now at the production of the old species, before refunds touch the storage.
            $now = (int)Date::now()->timestamp;
            $planet->updateResourcesUntil($now, false);

            resolve(LifeformQueueService::class)->cancelAll($planet);
            $planet->setLifeformSpecies($species);
            // The old population leaves and its food is gone: the new species starts from nothing (live).
            $planet->setLifeformPopulationAndFood(0.0, 0.0);

            // Other buildings and research become active: production changes here and, through the research,
            // on every planet of the player.
            $player = $planet->getPlayer();
            $this->refreshPlanetProduction($planet, $now);
            if ($player !== null) {
                $this->refreshEmpireProduction($player, $now, $planet->getPlanetId());
            }
        });
    }

    /**
     * Full cost (metal + crystal + deuterium) of every lifeform level a player owns, split into buildings and
     * research. Every stored level counts at full price, inactive species included (live: lifeform levels count for
     * points at full cost, no discounts).
     *
     * @param PlayerService $player
     * @return array{buildings: float, research: float}
     */
    public function getPlayerPointsCost(PlayerService $player): array
    {
        $buildings = 0.0;
        $research = 0.0;

        foreach ($player->planets->allPlanets() as $planet) {
            foreach ($planet->getLifeformLevels() as $objectId => $level) {
                if ($level <= 0) {
                    continue;
                }

                $object = ObjectService::getLifeformObjectById($objectId);
                $cost = ObjectService::getObjectCumulativeCost($object->machine_name, $level)->sum();
                if ($object instanceof LifeformResearchObject) {
                    $research += $cost;
                } else {
                    $buildings += $cost;
                }
            }
        }

        return ['buildings' => $buildings, 'research' => $research];
    }
}
