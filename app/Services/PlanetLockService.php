<?php

namespace OGame\Services;

/**
 * Row locking for planets: serialises concurrent writers (requests, queue workers) on one planet.
 *
 * Stateless, safe to resolve anywhere.
 *
 * @package OGame\Services
 */
class PlanetLockService
{
    /**
     * Lock the planet row for the rest of the current transaction and reload the planet, so resources, levels and
     * queue state are read fresh under the lock. Call inside DB::transaction().
     *
     * @param PlanetService $planet
     * @return void
     */
    public function lock(PlanetService $planet): void
    {
        // Continue with the locked row: reading it again without a lock could return older data when the transaction
        // already read something before.
        $planet->reloadPlanet(true);
    }
}
