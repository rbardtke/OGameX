<?php

namespace OGame\Contracts;

use OGame\GameObjects\Models\Abstracts\GameObject;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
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
 * - Modules\Orion\Services\OrionBridge: delegates to the Orion services. Bound by the Orion module's provider while
 *   the module is enabled.
 *
 * enabled() is true for the bridge (the module's on/off is Orion's on/off; SettingsService::orionEnabled() reads it)
 * and false for NullOrion. Gating is copied per method from the code each method replaces and documented per method;
 * callers must not add an enabled() check of their own unless a method's documentation says the call site used one.
 *
 * Only core types appear in signatures: the Orion models (Anomaly, AnomalyOffer, AnomalyWave, OrionBooster) and
 * OrionConstants live in the Orion module, so data comes back as scalars or documented array shapes.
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
     * Whether Orion is enabled in this universe: the Orion module is enabled (galaxy anomaly column, resource settings
     * conversion row, admin Orion settings).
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

    /**
     * Machine names of the Orion objects the Facilities page lists on a planet (the Interstellar Anomaly Scanner;
     * the Control Centre buildings are on the Orion page only). Was the orionEnabled() append in
     * FacilitiesController::index().
     *
     * Neutral: [].
     *
     * @return array<int, string>
     */
    public function getFacilitiesObjects(): array;

    // ------------------------------------------------------------------
    // Lithium and its conversion
    // ------------------------------------------------------------------

    /**
     * Settle the scanner's resource conversion of a time span on a planet: replaces the change of the converted
     * resource in $add_resources with production minus conversion and credits the Lithium. The caller holds the
     * planet row lock and saves the planet. Was LithiumConversionService::settle(); gated inside
     * (LithiumConversionService::isConverting()).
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
     *     wavesLeft, owner, holder (string|null: who holds it after a PvP takeover), rewards (string|null), own,
     *     sendFleetLink (string|null: for the player holding it), sendFleetLabel, attackLink (string|null: PvP, for
     *     everyone else), attackLabel.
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

    /**
     * Extra fields of a planet from Orion: live gives every planet 50 more fields for the Interstellar Anomaly Scanner
     * (admin setting, on by default; planets only). Added by PlanetService::getPlanetFieldMax().
     *
     * Neutral: 0.
     *
     * @param PlanetService $planet
     * @return int
     */
    public function getExtraPlanetFields(PlanetService $planet): int;

    /**
     * Whether a fleet from $planet may attack the anomaly at a deep-space position: the anomaly is PvP, in space, and
     * held by another player (live: anyone may attack the fleets holding a PvP anomaly). Asked by
     * AttackMission::isMissionPossible() for deep-space targets.
     *
     * Neutral: false.
     *
     * @param PlanetService $planet The planet the fleet is sent from.
     * @param Coordinate $target
     * @return bool
     */
    public function canAttackAnomalyAt(PlanetService $planet, Coordinate $target): bool;

    /**
     * Id of the anomaly in space at a deep-space position, or null. AttackMission stores it on an Attack sent there.
     *
     * Neutral: null.
     *
     * @param Coordinate $target
     * @return int|null
     */
    public function getAnomalyIdAt(Coordinate $target): int|null;

    /**
     * Name of the anomaly in space at a deep-space position (its mission type, e.g. "Alien Encounter"), or null.
     * The fleet page shows it as the target's name and then lists only the missions possible there (live).
     *
     * Neutral: null.
     *
     * @param Coordinate $target
     * @return string|null
     */
    public function getAnomalyNameAt(Coordinate $target): string|null;

    /**
     * Whether an Attack that arrived at an anomaly waits until Orion settles the anomaly (its waves and attacks in the
     * order they arrived; see processDueWavesForUser()), instead of being resolved with its owner's other fleets. False
     * while Orion is settling it, and when the anomaly is gone, removed or could not be settled: then it flies home.
     *
     * Neutral: false.
     *
     * @param FleetMission $mission The Attack mission (deep-space target).
     * @return bool
     */
    public function settlesAnomalyAttackLater(FleetMission $mission): bool;

    /**
     * An Attack on an anomaly has arrived: settle what happened at the anomaly before it, fight the fleets holding it
     * and, when they are all destroyed, let the attacker take over its remaining waves. Returns what flies home: the
     * surviving ships (none when the fleet was destroyed) and their cargo. AttackMission starts the return.
     *
     * Neutral: the fleet flies home unchanged.
     *
     * @param FleetMission $mission The Attack mission (deep-space target, anomaly_id set).
     * @return array{units: UnitCollection, cargo: Resources}
     */
    public function resolveAnomalyAttack(FleetMission $mission): array;

    // ------------------------------------------------------------------
    // Orion boosters (items)
    // ------------------------------------------------------------------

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

    // ------------------------------------------------------------------
    // Combat simulator
    // ------------------------------------------------------------------

    /**
     * The player's coming anomaly combat waves, as the Missions page shows them, for the combat simulator: each NPC
     * wave's ships and weapons/shielding/armour levels, and the player's own ships on their way to or at the anomaly.
     *
     * Neutral: [].
     *
     * @param PlayerService $player
     * @return list<array{anomaly_id: int, wave: int, waves: int, coordinates: string, arrives_at: int, units: array<string, int>, weapon: int, shield: int, armor: int, fleet: array<string, int>}>
     */
    public function getSimulatorWaves(PlayerService $player): array;
}
