<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\DB;
use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Abstracts\LifeformObject;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\GameObjects\Models\LifeformBuildingObject;
use OGame\GameObjects\Models\LifeformResearchObject;
use OGame\Models\LifeformQueue;
use OGame\Models\Planet;
use OGame\Models\Resources;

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
    public const XP_MAX_LEVEL = 100;

    /**
     * Effect bonus per XP level on every lifeform research of planets where that species is active: +0.1% per level
     * (live, read back from the lifeform bonuses page).
     */
    public const XP_BONUS_PER_LEVEL = 0.001;

    public function __construct(private SettingsService $settingsService)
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
     * Price of one level of a lifeform building or research, as the player pays it.
     *
     * Hook point for lifeform cost discounts (Megalith, Mineral Research Centre, research buildings): apply them
     * here, never in GameObjectPrice, so that points keep counting the full price.
     *
     * @param PlanetService $planet
     * @param int $object_id
     * @param int $level
     * @return Resources
     */
    public function getPrice(PlanetService $planet, int $object_id, int $level): Resources
    {
        $object = ObjectService::getLifeformObjectById($object_id);

        return $object->price->forLevel($level);
    }

    /**
     * Build time in seconds of one level of a lifeform building on a planet.
     *
     * Live: `L * base * factor^L / ((1 + robotics) * 2^nanite) / economy speed`, at least 1 second, rounded down
     * (public ogame-go tables and formula; matched to the second on a live timer, confidence live).
     * Hook point for lifeform time reductions (Megalith on Rock'tal buildings).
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

        return (int)floor(max(1, $seconds));
    }

    /**
     * Research time in seconds of one level of a lifeform research on a planet.
     *
     * Live: `L * base * factor^L / economy speed`, at least 1 second, rounded down; no research lab divisor
     * (public ogame-go tables and formula; matched to the second on a live timer, confidence live).
     * Hook point for lifeform research time reductions (research building -2% per level, research time techs).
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

        return (int)floor(max(1, $seconds));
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
        $levels = [];
        foreach ($this->getSlotPicks($planet, $this->getSpecies($planet)) as $objectId) {
            $levels[$objectId] = $planet->getLifeformLevel($objectId);
        }

        return $levels;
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
     * Put a research into a slot of the planet's active species' slot set. Free in this sandbox: any species'
     * research for that slot number, no population or artefact gating, all three tiers open. The research it
     * replaces keeps its level (inactive).
     *
     * @param PlanetService $planet
     * @param int $slot 1-18
     * @param int $object_id Research id whose slot number is $slot.
     * @return void
     * @throws Exception When the pick is not allowed (message is user facing).
     */
    public function pickResearch(PlanetService $planet, int $slot, int $object_id): void
    {
        $object = ObjectService::getLifeformResearchObjectById($object_id);
        if ($object->getSlot() !== $slot) {
            throw new Exception(__('t_lifeforms.error.wrong_slot'));
        }

        DB::transaction(function () use ($planet, $slot, $object) {
            $this->lockPlanet($planet);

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

            // The research of this slot must not be queued while it is swapped out.
            $current = $this->getSlotPick($planet, $species, $slot);
            $queued = LifeformQueue::where([
                ['planet_id', $planet->getPlanetId()],
                ['kind', LifeformQueueKind::Research->value],
                ['object_id', $current],
                ['processed', 0],
                ['canceled', 0],
            ])->exists();
            if ($queued && $current !== $object->id) {
                throw new Exception(__('t_lifeforms.error.slot_busy'));
            }

            $planet->setLifeformResearchSlotPick($species, $slot, $object->id);
        });
    }

    /**
     * Lock the planet row for the rest of the current transaction and reload the planet, so resources, levels,
     * slot picks and queue state are read fresh under the lock. Call inside DB::transaction().
     *
     * @param PlanetService $planet
     * @return void
     */
    public function lockPlanet(PlanetService $planet): void
    {
        Planet::where('id', $planet->getPlanetId())->lockForUpdate()->first();
        $planet->reloadPlanet();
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
     * Transformer, Chip Mass Production; Cloning Laboratory for Kaelesh research only).
     *
     * Hook point (tech-boost buildings, 3rd-party values): returns 0 until that work lands.
     *
     * @param PlanetService $planet
     * @param LifeformResearchObject $research The research whose effect is boosted.
     * @return float
     */
    public function techBoost(PlanetService $planet, LifeformResearchObject $research): float
    {
        return 0.0;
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
     * Empire-wide sum of one lifeform research effect for a player: over every planet, over the research active
     * there, perLevel * level * (1 + XP + tech boost). Raw sum: caps (LifeformEffect::$max) are left to the caller.
     *
     * @param PlayerService $player
     * @param LifeformEffectType $type
     * @param int|null $target Only effects that apply to this object/ship id/class value (effects without targets
     *  apply to all). Null: every effect of the type.
     * @return float
     */
    public function sumResearchEffect(PlayerService $player, LifeformEffectType $type, int|null $target = null): float
    {
        if (!$this->isEnabled()) {
            return 0.0;
        }

        $sum = 0.0;
        foreach ($player->planets->allPlanets() as $planet) {
            foreach ($this->getActiveResearchLevels($planet) as $objectId => $level) {
                if ($level <= 0) {
                    continue;
                }

                $research = ObjectService::getLifeformResearchObjectById($objectId);
                foreach ($research->getEffects($type) as $effect) {
                    if ($target !== null && $effect->targets !== [] && !in_array($target, $effect->targets, true)) {
                        continue;
                    }

                    $sum += $effect->valueAtLevel($level) * $this->researchEffectFactor($planet, $research);
                }
            }
        }

        return $sum;
    }

    /**
     * Sum of one lifeform building effect on a planet (buildings act locally; only the active species counts).
     * Raw sum: caps are left to the caller.
     *
     * @param PlanetService $planet
     * @param LifeformEffectType $type
     * @param int|null $target See sumResearchEffect().
     * @return float
     */
    public function sumBuildingEffect(PlanetService $planet, LifeformEffectType $type, int|null $target = null): float
    {
        if (!$this->isEnabled()) {
            return 0.0;
        }

        $species = $this->getSpecies($planet);
        if ($species === LifeformSpecies::None) {
            return 0.0;
        }

        $sum = 0.0;
        for ($index = 1; $index <= LifeformSpecies::BUILDING_COUNT; $index++) {
            $objectId = $species->buildingId($index);
            $level = $planet->getLifeformLevel($objectId);
            if ($level <= 0) {
                continue;
            }

            foreach (ObjectService::getLifeformObjectById($objectId)->getEffects($type) as $effect) {
                if ($target !== null && $effect->targets !== [] && !in_array($target, $effect->targets, true)) {
                    continue;
                }

                $sum += $effect->valueAtLevel($level);
            }
        }

        return $sum;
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

            resolve(LifeformQueueService::class)->cancelAll($planet);
            $planet->setLifeformSpecies($species);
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
