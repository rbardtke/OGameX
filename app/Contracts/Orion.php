<?php

namespace OGame\Contracts;

use OGame\GameObjects\Models\Abstracts\GameObject;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;

/**
 * Everything core asks of Orion.
 *
 * Core talks to Orion code (the Interstellar Anomaly Scanner, Lithium and its conversion, anomalies and their waves,
 * the Control Centre buildings, Orion boosters) only through this interface. Two implementations exist:
 * - OGame\Services\NullOrion (core): used when no Orion provider binds the real implementation. Every method returns
 *   its neutral value (documented per method below): false, 0.0, null, empty lists and no-ops for hooks.
 * - OGame\Services\OrionBridge: delegates to the Orion services. Bound by OGame\Providers\OrionServiceProvider for
 *   now; both move into Modules/Orion later.
 *
 * enabled() is the universe setting orion_enabled (SettingsService::orionEnabled()) for the bridge and false for
 * NullOrion. Gating is copied per method from the code each method replaces and documented per method; callers must
 * not add an enabled() check of their own unless a method's documentation says the call site used one.
 *
 * Only core types appear in signatures: the Orion models (Anomaly, AnomalyOffer, AnomalyWave, OrionBooster) and
 * OrionConstants move into the module, so data comes back as scalars or documented array shapes.
 *
 * Method names and parameter order follow the existing Orion service methods where the call is a plain delegation,
 * so call sites can switch from resolve(XxxService::class) to resolve(Orion::class) without other changes. The
 * bridge is stateless (the Orion services are transient; their only state is LithiumConversionService's static
 * settling switch): resolve it per call like the services were, or inject it.
 *
 * @package OGame\Contracts
 */
interface Orion
{
    // ------------------------------------------------------------------
    // Gate
    // ------------------------------------------------------------------

    /**
     * Whether Orion is enabled in this universe (menu entry, Facilities scanner tile, galaxy anomaly column, fleet
     * mission button, resource settings conversion row, item activation). Was SettingsService::orionEnabled().
     *
     * Neutral: false.
     *
     * @return bool
     */
    public function enabled(): bool;

    // ------------------------------------------------------------------
    // Orion objects (Interstellar Anomaly Scanner, Control Centre buildings)
    // ------------------------------------------------------------------

    /**
     * Whether an Orion object may be built on the planet: Orion is enabled, and a Control Centre building is also
     * unlocked by a completed anomaly mission of its level. Was the Orion branch of
     * ObjectService::objectOrionConditionsMet().
     *
     * Ask only for Orion objects (ObjectService::isOrionObject() true): non-Orion objects are not Orion's business
     * and must pass without asking. Gated by enabled().
     *
     * Neutral: false (Orion objects cannot be built without Orion).
     *
     * @param GameObject $object An Orion object.
     * @param PlanetService $planet
     * @return bool
     */
    public function objectConditionsMet(GameObject $object, PlanetService $planet): bool;

    /**
     * Fixed construction (and tear-down) time in seconds of an object, overriding the formula: a Control Centre
     * level always takes OrionConstants::CONTROL_CENTRE_BUILD_TIME_SECONDS (1 s, live). Null for every other
     * object. Was inline in PlanetService::getBuildingConstructionTime() / getBuildingDowngradeTime(). Not gated.
     *
     * Neutral: null (formula time).
     *
     * @param string $machine_name
     * @return int|null
     */
    public function getFixedConstructionTime(string $machine_name): int|null;

    // ------------------------------------------------------------------
    // Lithium and its conversion
    // ------------------------------------------------------------------

    /**
     * Settle the scanner's resource conversion of a time span on a planet: replaces the change of the converted
     * resource in $add_resources with production minus conversion and credits the Lithium. The caller holds the
     * planet row lock and saves the planet. Was LithiumConversionService::settle(); gated inside
     * (LithiumConversionService::isConverting() checks orion_enabled).
     *
     * Neutral: no-op ($add_resources unchanged).
     *
     * @param PlanetService $planet
     * @param float $hours
     * @param Resources $add_resources Changed in place.
     * @return void
     */
    public function settleConversion(PlanetService $planet, float $hours, Resources $add_resources): void;

    /**
     * Credit the Lithium for food a planet converted (the amount Lifeforms::settlePopulation() returned); a full
     * Lithium storage refunds the rest and switches the conversion off. Was
     * LithiumConversionService::creditFoodConversion(). Not gated itself (0 converted is a no-op).
     *
     * Neutral: no-op.
     *
     * @param PlanetService $planet
     * @param float $converted Food converted.
     * @return void
     */
    public function creditFoodConversion(PlanetService $planet, float $converted): void;

    /**
     * Metal, crystal or deuterium (the planet's conversion resource) the scanner drains per hour; 0 when it does
     * not convert or converts food. Was LithiumConversionService::getResourceDrainPerHour(); gated inside.
     *
     * Neutral: 0.0.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getResourceDrainPerHour(PlanetService $planet): float;

    /**
     * Lifeform food the scanner converts per hour; 0 when it does not convert food. Was
     * LithiumConversionService::getFoodDrainPerHour(); gated inside. Read by the Lifeform module.
     *
     * Neutral: 0.0.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getFoodDrainPerHour(PlanetService $planet): float;

    /**
     * Settle the conversion of every planet of a player that has a scanner (a full planet update each). Was
     * LithiumConversionService::settleAllPlanets(). Not gated (a planet update settles nothing while Orion is off).
     *
     * Neutral: no-op.
     *
     * @param PlayerService $player
     * @return void
     */
    public function settleAllPlanets(PlayerService $player): void;

    /**
     * Switch settleAllPlanets() off or on (dev fast-forward runs only). Was the static
     * LithiumConversionService::suspendSettling().
     *
     * Neutral: no-op.
     *
     * @param bool $suspended
     * @return void
     */
    public function suspendSettling(bool $suspended): void;

    /**
     * Credit Lithium to a player beyond the storage capacity (admin developer shortcut). Was
     * LithiumService::creditIgnoringCap(). Not gated.
     *
     * Neutral: no-op.
     *
     * @param User $user
     * @param int $amount
     * @return void
     */
    public function creditLithiumIgnoringCap(User $user, int $amount): void;

    // ------------------------------------------------------------------
    // Anomalies
    // ------------------------------------------------------------------

    /**
     * Settle the due waves of a player's anomalies (page load, before the fleet missions). Was
     * AnomalyWaveService::processDueForUser(); gated by enabled() inside.
     *
     * Neutral: no-op.
     *
     * @param int $userId
     * @return void
     */
    public function processDueWavesForUser(int $userId): void;

    /**
     * Settle the due waves of one anomaly (before an Anomaly Encounter fleet is recalled). Was
     * AnomalyWaveService::processDueWaves(). Not gated.
     *
     * Neutral: no-op.
     *
     * @param int $anomalyId
     * @return void
     */
    public function processDueWaves(int $anomalyId): void;

    /**
     * Anomalies in space in a galaxy system for the galaxy view (everyone sees them; the owner also gets the
     * rewards text and the send-fleet link). Was GalaxyController::getOrionAnomalies() (and formatAnomalyRewards());
     * gated by enabled() as it was.
     *
     * Neutral: [].
     *
     * @param int $galaxy
     * @param int $system
     * @param PlayerService $player The viewing player.
     * @return array<int, array<string, mixed>> One row per anomaly: position, name, level, title, stars, pvp, waves,
     *     wavesLeft, owner, rewards (string|null), own, sendFleetLink (string|null), sendFleetLabel.
     */
    public function getGalaxyAnomalies(int $galaxy, int $system, PlayerService $player): array;

    /**
     * Time of the last wave of the live anomaly at a deep-space position (the fleet page shows the return time of
     * an Anomaly Encounter from it), or null. Was inline in FleetController::index(); gated by enabled() as the
     * call site was (the caller keeps its own deep-space target check).
     *
     * Neutral: null.
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @return int|null
     */
    public function getAnomalyLastWaveAt(int $galaxy, int $system, int $position): int|null;

    // ------------------------------------------------------------------
    // Orion boosters (items)
    // ------------------------------------------------------------------

    /**
     * Activate an Orion booster item (Orion Resource/Ship Booster, Anomaly Computer, Lithium Production) for a
     * number of days. Was OrionBoosterService::activate(); its exceptions (unknown item, another booster of the
     * kind active) still propagate. Not gated here (ItemActivationService::refusal() checks enabled() first).
     *
     * Neutral: false: nothing activated; the caller must throw so the item is not used up.
     *
     * @param int $userId
     * @param string $item Item type, e.g. 'orion_resource_booster_10'.
     * @param int $days
     * @return bool True when activated (or extended).
     */
    public function activateBooster(int $userId, string $item, int $days): bool;

    /**
     * The player's running Orion boosters (Shop "active items" list, Overview item tiles). Was
     * OrionBooster::query()->where('user_id', …)->where('expires_at', '>', now)->get(). Not gated.
     *
     * Neutral: [].
     *
     * @param int $userId
     * @return array<int, array{item: string, activated_at: int, expires_at: int}>
     */
    public function getRunningBoosters(int $userId): array;
}
