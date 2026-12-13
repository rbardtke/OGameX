<?php

namespace OGame\Services;

use OGame\Enums\LifeformSpecies;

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
}
