<?php

namespace OGame\Contracts;

use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\Models\ProductionIndex;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;

/**
 * Everything core asks of lifeforms.
 *
 * Core talks to lifeform code (species, buildings, research, population and food, lifeform queues, discovery,
 * artefacts, the Mecha Shipyard, lifeform XP) only through this interface. Two implementations exist:
 * - OGame\Services\NullLifeforms (core): used when the Lifeform module is disabled or absent. Every method returns
 *   its neutral value (documented per method below): 0 / 0.0 bonuses, LifeformSpecies::None, empty lists, null UI
 *   data, no-ops for hooks and false for actions.
 * - Modules\Lifeform\Services\LifeformsBridge: delegates to the lifeform services; the Lifeform module binds it
 *   while it is enabled.
 *
 * Lifeforms are on exactly when the Lifeform module is enabled (there is no separate universe setting): enabled() is
 * true for the bridge and false for NullLifeforms. Callers must not add an enabled() check of their own unless a
 * method's documentation says the call site used one.
 *
 * Method names and parameter order follow the existing LifeformService / LifeformPopulationService methods where
 * the call is a plain read, so call sites can switch from resolve(LifeformService::class) to
 * resolve(Lifeforms::class) without other changes. The bridge is stateless: resolve it per call like the services
 * were, or inject it.
 *
 * @package OGame\Contracts
 */
interface Lifeforms
{
    // ------------------------------------------------------------------
    // Gate and state
    // ------------------------------------------------------------------

    /**
     * Whether lifeforms are enabled in this universe (menu entries, pages, resource bar tiles, highscore tabs,
     * food conversion option). True while the Lifeform module is enabled.
     *
     * Neutral: false.
     *
     * @return bool
     */
    public function enabled(): bool;

    /**
     * Active species of a planet; None for moons and planets without a species. Not gated.
     * Was LifeformService::getSpecies().
     *
     * Neutral: LifeformSpecies::None.
     *
     * @param PlanetService $planet
     * @return LifeformSpecies
     */
    public function getSpecies(PlanetService $planet): LifeformSpecies;

    /**
     * Level of a lifeform building on a planet. Was LifeformService::getBuildingLevel().
     *
     * Neutral: 0.
     *
     * @param PlanetService $planet
     * @param int $object_id Lifeform building id (e.g. 12106).
     * @param bool $active_only When true, buildings of a species other than the planet's active species count as 0.
     * @return int
     */
    public function getBuildingLevel(PlanetService $planet, int $object_id, bool $active_only = true): int;

    /**
     * Level of a lifeform research on a planet. Was LifeformService::getResearchLevel().
     *
     * Neutral: 0.
     *
     * @param PlanetService $planet
     * @param int $object_id Lifeform research id (e.g. 12201).
     * @param bool $active_only When true, research that is not in the active species' slot set counts as 0.
     * @return int
     */
    public function getResearchLevel(PlanetService $planet, int $object_id, bool $active_only = true): int;

    /**
     * A lifeform research slot of the planet's species: the research chosen for it (0: none), its level, and whether
     * the planet's population unlocks the slot. Asked by Directives.
     *
     * Neutral: ['research_id' => 0, 'level' => 0, 'unlocked' => false].
     *
     * @param PlanetService $planet
     * @param int $slot 1–18.
     * @return array{research_id: int, level: int, unlocked: bool}
     */
    public function getResearchSlot(PlanetService $planet, int $slot): array;

    // ------------------------------------------------------------------
    // Bonuses (0 when lifeforms are off)
    // ------------------------------------------------------------------

    /**
     * Class enhancement of the player (slot-18 research): every bonus of the player's own class is multiplied by
     * (1 + this). Was LifeformService::getClassEnhancement().
     *
     * Neutral: 0.0.
     *
     * @param PlayerService $player
     * @return float
     */
    public function getClassEnhancement(PlayerService $player): float;

    /**
     * Expedition flight speed bonus (Telekinetic Drive) as a fraction of each ship's base speed.
     * Was LifeformService::getExpeditionSpeedBonus().
     *
     * Neutral: 0.0.
     *
     * @param PlayerService $player
     * @return float
     */
    public function getExpeditionSpeedBonus(PlayerService $player): float;

    /**
     * Empire-wide sum of a lifeform research effect (fraction, e.g. 0.05 = +5%).
     * Was LifeformService::sumResearchEffect().
     *
     * Neutral: 0.0.
     *
     * @param PlayerService $player
     * @param LifeformEffectType $type
     * @param int|null $target Object id or class value the effect must target (null: effects without targets).
     * @param bool $cap_each Cap each research at its own maximum.
     * @return float
     */
    public function sumResearchEffect(PlayerService $player, LifeformEffectType $type, int|null $target = null, bool $cap_each = false): float;

    /**
     * Sum of a lifeform building effect of the planet's active species (fraction).
     * Was LifeformService::sumBuildingEffect().
     *
     * Neutral: 0.0.
     *
     * @param PlanetService $planet
     * @param LifeformEffectType $type
     * @param int|null $target Object id the effect must target (null: effects without targets).
     * @param bool $cap_each Cap each building at its own maximum.
     * @return float
     */
    public function sumBuildingEffect(PlanetService $planet, LifeformEffectType $type, int|null $target = null, bool $cap_each = false): float;

    /**
     * Lifeform fuel cut of a ship (fraction): ShipFuelReduction research, empire-wide, capped at
     * LifeformResearchObjects::FUEL_REDUCTION_MAX. Replaces FuelPropertyService's own sum + cap
     * (multiply by 100 there for percent).
     *
     * Neutral: 0.0.
     *
     * @param PlayerService $player
     * @param int $ship_id
     * @return float
     */
    public function getShipFuelReduction(PlayerService $player, int $ship_id): float;

    /**
     * Cost reduction (fraction) on an object built or researched from this planet.
     * Was LifeformService::getCostReduction().
     *
     * Neutral: 0.0.
     *
     * @param PlanetService $planet
     * @param int $object_id
     * @return float
     */
    public function getCostReduction(PlanetService $planet, int $object_id): float;

    /**
     * Time reduction (fraction) on a normal building (Terraformer, Missile Silo, Alliance Depot).
     * Was LifeformService::getBuildingTimeReduction().
     *
     * Neutral: 0.0.
     *
     * @param PlayerService $player
     * @param int $building_id
     * @return float
     */
    public function getBuildingTimeReduction(PlayerService $player, int $building_id): float;

    /**
     * Time reduction (fraction) on a research. Was LifeformService::getResearchTimeReduction().
     *
     * Neutral: 0.0.
     *
     * @param PlayerService $player
     * @param int $research_id
     * @return float
     */
    public function getResearchTimeReduction(PlayerService $player, int $research_id): float;

    /**
     * Time reduction (fraction) on ships (not defence) built on this planet.
     * Was LifeformService::getShipTimeReduction().
     *
     * Neutral: 0.0.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getShipTimeReduction(PlanetService $planet): float;

    /**
     * Energy used by the lifeform buildings of the planet's active species.
     * Was LifeformService::getPlanetBuildingEnergyConsumption().
     *
     * Neutral: 0.
     *
     * @param PlanetService $planet
     * @return int
     */
    public function getPlanetBuildingEnergyConsumption(PlanetService $planet): int;

    /**
     * Reduction (fraction) of the planet's whole energy consumption (Disruption Chamber).
     * Was LifeformService::getEnergyConsumptionReduction().
     *
     * Neutral: 0.0.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getEnergyConsumptionReduction(PlanetService $planet): float;

    // ------------------------------------------------------------------
    // Points (not gated)
    // ------------------------------------------------------------------

    /**
     * Full cost of every stored lifeform building and research level of the player (points / 1000).
     * Was LifeformService::getPlayerPointsCost(). Not gated.
     *
     * Neutral: ['buildings' => 0.0, 'research' => 0.0].
     *
     * @param PlayerService $player
     * @return array{buildings: float, research: float}
     */
    public function getPlayerPointsCost(PlayerService $player): array;

    /**
     * Lifeform discovery score: lifeforms found on discovery missions (users.lifeform_discoveries).
     * Was read directly in HighscoreService::getPlayerScoreLifeformDiscovery(). Not gated.
     *
     * Neutral: 0.
     *
     * @param PlayerService $player
     * @return int
     */
    public function getDiscoveryPoints(PlayerService $player): int;

    // ------------------------------------------------------------------
    // Hooks called by core during planet update and resource accrual
    // ------------------------------------------------------------------

    /**
     * Process the planet's finished lifeform building and research queue items (planet update step "1b").
     * Was LifeformQueueService::processFinished(). Not gated; the vacation mode check stays in PlanetService.
     *
     * Neutral: no-op.
     *
     * @param PlanetService $planet
     * @return void
     */
    public function processQueues(PlanetService $planet): void;

    /**
     * Resource accrual step: population grows and eats, food is made, and food is converted at the planet's
     * Lithium conversion food drain (Orion::getFoodDrainPerHour(), read by the implementation).
     * Does nothing and returns 0.0 unless lifeforms are enabled and the body is a planet: absorbs the
     * `isEnabled() && isPlanet()` check of PlanetService. Core credits the returned food with
     * Orion::creditFoodConversion() (a no-op for 0). Was LifeformPopulationService::settle().
     *
     * Neutral: 0.0 (nothing settled).
     *
     * @param PlanetService $planet
     * @param float $hours Hours since the last update.
     * @return float Food converted.
     */
    public function settlePopulation(PlanetService $planet, float $hours): float;

    /**
     * Give food back to the planet's stock (food a full Lithium storage did not take). Does not save the planet;
     * the caller holds the planet lock and saves. Was the inline setLifeformPopulationAndFood() call in
     * Orion::creditFoodConversion().
     *
     * Neutral: no-op.
     *
     * @param PlanetService $planet
     * @param float $food
     * @return void
     */
    public function refundFood(PlanetService $planet, float $food): void;

    /**
     * Forget the player's cached lifeform data (empire-wide research weights) after core changed the player's
     * planets, e.g. a planet was abandoned. Was PlayerService::forgetLifeformResearchWeights() called from
     * PlanetService::abandonPlanet().
     *
     * Neutral: no-op.
     *
     * @param PlayerService $player
     * @return void
     */
    public function forgetPlayerCaches(PlayerService $player): void;

    // ------------------------------------------------------------------
    // Population and food (plain reads, not gated)
    // ------------------------------------------------------------------

    /**
     * T1 population of the planet. Was LifeformPopulationService::getPopulation().
     *
     * Neutral: 0.0.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getPopulation(PlanetService $planet): float;

    /**
     * Food in stock on the planet. Was LifeformPopulationService::getFood().
     *
     * Neutral: 0.0.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getFood(PlanetService $planet): float;

    /**
     * Food storage capacity of the planet. Was LifeformPopulationService::getFoodStorage().
     *
     * Neutral: 0.0.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getFoodStorage(PlanetService $planet): float;

    /**
     * Living space (population cap) of the planet. Was LifeformPopulationService::getLivingSpace().
     *
     * Neutral: 0.0.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getLivingSpace(PlanetService $planet): float;

    /**
     * Food produced per hour on the planet. Was LifeformPopulationService::getFoodProductionPerHour().
     *
     * Neutral: 0.0.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getFoodProductionPerHour(PlanetService $planet): float;

    /**
     * Food one lifeform eats per hour on the planet. Was LifeformPopulationService::getFoodPerLifeformPerHour().
     *
     * Neutral: 0.0.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getFoodPerLifeformPerHour(PlanetService $planet): float;

    // ------------------------------------------------------------------
    // Rewards and items (not gated)
    // ------------------------------------------------------------------

    /**
     * Grant lifeform XP (Orion Lifeform Rescue delivery): to the species of the preferred body, else of the
     * player's first planet with a species. Was inline in the Orion module's AnomalyRewardDeliveryMission. Not gated.
     *
     * Neutral: LifeformSpecies::None (no XP granted; the caller omits its message line).
     *
     * @param PlayerService $player
     * @param PlanetService $preferred The body the reward was delivered to.
     * @param int $xp
     * @return LifeformSpecies The species that received the XP, or None when no XP was granted.
     */
    public function grantXp(PlayerService $player, PlanetService $preferred, int $xp): LifeformSpecies;

    /**
     * Add artefacts to a player, up to the artefact cap. Was ArtefactShopService::addArtefacts(). Not gated.
     *
     * Neutral: 0 (nothing added).
     *
     * @param int $user_id
     * @param int $amount
     * @return int Artefacts actually added.
     */
    public function grantArtefacts(int $user_id, int $amount): int;

    /**
     * Whether the Artefact Shop event is running (left menu entry). Was ArtefactShopService::isActive().
     *
     * Neutral: false.
     *
     * @return bool
     */
    public function artefactShopActive(): bool;

    /**
     * Shorten the running lifeform building or research of a planet (KRAKEN / NEWTRON "(Lifeforms)" items): the
     * end time moves back by $seconds, not before $now. Locks the queue row; call inside the item activation
     * transaction. Was inline in ItemActivationService::reduceTime(). Not gated.
     *
     * Neutral: false (core refuses the item with its "no building" / "no research" message).
     *
     * @param PlanetService $planet
     * @param LifeformQueueKind $kind
     * @param int $seconds
     * @param int $now
     * @return bool Whether a running item was shortened.
     */
    public function reduceQueueTime(PlanetService $planet, LifeformQueueKind $kind, int $seconds, int $now): bool;

    /**
     * Orders the Mecha Shipyard (second shipyard queue) can hold on this planet: one from Automatised Assembly
     * Centre level 20 on a Mecha planet, one more per two levels above. Was UnitQueueService::mechaShipyardSlots().
     * Not gated.
     *
     * Neutral: 0 (no Mecha Shipyard).
     *
     * @param PlanetService $planet
     * @return int
     */
    public function mechaShipyardSlots(PlanetService $planet): int;

    // ------------------------------------------------------------------
    // Discovery (galaxy view; not gated)
    // ------------------------------------------------------------------

    /**
     * Whether the player can send discovery missions (Intergalactic Envoys researched).
     * Was DiscoveryService::unlocked().
     *
     * Neutral: false.
     *
     * @param PlayerService $player
     * @return bool
     */
    public function discoveryUnlocked(PlayerService $player): bool;

    /**
     * Discovery counter as the galaxy view shows it: "(used/total)". Was DiscoveryService::counter().
     *
     * Neutral: '' (empty string).
     *
     * @param User $user
     * @return string
     */
    public function discoveryCounter(User $user): string;

    /**
     * Discovery missions available in total and sent. Was DiscoveryService::allowance().
     *
     * Neutral: ['used' => 0, 'total' => 0].
     *
     * @param User $user
     * @param int|null $now
     * @return array{used: int, total: int}
     */
    public function discoveryAllowance(User $user, int|null $now = null): array;

    /**
     * The discovery entries of the galaxy view's `availableMissions` for the given positions of a system, keyed by
     * position. Was the loop in GalaxyController that appends one entry per row.
     *
     * Neutral: [] (no discovery entries).
     *
     * @param PlayerService $player
     * @param PlanetService $from The current planet.
     * @param int $galaxy
     * @param int $system
     * @param array<int, int> $positions
     * @return array<int, array{missionType: int, canSend: true|string, link: string, discoveryCount: string}>
     */
    public function galaxyDiscoveryMissions(PlayerService $player, PlanetService $from, int $galaxy, int $system, array $positions): array;

    // ------------------------------------------------------------------
    // UI data (core renders the lifeform parts only when non-null / non-empty)
    // ------------------------------------------------------------------

    /**
     * Population and food data of the resource bar (IngameMainComposer `$resources['lifeform']`), or null when
     * not shown. Absorbs the composer's `lifeformsEnabled() && isPlanet() && species !== None` check.
     *
     * Neutral: null.
     *
     * @param PlanetService $planet
     * @return array<string, mixed>|null Keys: population, population_formatted, population_short,
     *  population_class, ticker (array<string, float>), living_space, satisfied, hungry, growth, food,
     *  food_formatted, food_short, food_class, food_storage, food_production, food_consumption, food_conversion,
     *  food_runs_out.
     */
    public function getResourceBar(PlanetService $planet): array|null;

    /**
     * Overview page lifeform building and research boxes, keyed by LifeformQueueKind value (null entry: nothing
     * in that queue), or null when not shown. Absorbs OverviewController's `isEnabled() && canHaveLifeform()`
     * check.
     *
     * Neutral: null.
     *
     * @param PlanetService $planet
     * @return array<int, array{title: string, level: int, remaining: int}|null>|null
     */
    public function getOverviewBoxes(PlanetService $planet): array|null;

    /**
     * Rows of the lifeform buildings on the resource settings page: each building's share of the
     * `lifeform_buildings` production row of $total, its energy production or its energy use after the
     * consumption cut. Empty when lifeforms are off or the planet has no species.
     * Was ResourcesController::getLifeformRows().
     *
     * Neutral: [].
     *
     * @param PlanetService $planet
     * @param ProductionIndex $total The page's production totals (lifeform_buildings already filled in).
     * @param float $consumption_factor 1 - getEnergyConsumptionReduction($planet).
     * @return array<int, array{title: string, level: int, production: Resources}>
     */
    public function getProductionRows(PlanetService $planet, ProductionIndex $total, float $consumption_factor): array;
}
