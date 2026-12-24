<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use OGame\Contracts\Lifeforms;
use OGame\Contracts\Orion;
use OGame\Enums\LifeformSpecies;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Abstracts\GameObject;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\BuildingQueue;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Enums\ResourceType;
use OGame\Models\FleetMission;
use OGame\Models\FleetUnion;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\PlanetLifeformLevel;
use OGame\Models\PlanetLifeformResearchSlot;
use OGame\Models\PlanetMove;
use OGame\Models\ProductionIndex;
use OGame\Models\ResearchQueue;
use OGame\Models\Resource;
use OGame\Models\Resources;
use OGame\Models\UnitQueue;
use RuntimeException;
use Throwable;

/**
 * Class PlanetService.
 *
 * Planet object.
 *
 * @package OGame\Services
 */
class PlanetService
{
    /**
     * Research time cut of the Technocrat officer. Confidence: player wiki (value); that it adds to the
     * Discoverer cut is unverified.
     */
    public const TECHNOCRAT_RESEARCH_TIME_CUT = 0.25;

    /**
     * Tolerance when flooring the stored energy consumption (a product of a sum and 1 - reduction may land just
     * below a whole number).
     */
    private const ENERGY_EPSILON = 1e-9;

    /**
     * Objects whose energy price is compared with the planet's energy production instead of its energy balance.
     */
    public const array PRODUCTION_ENERGY_OBJECTS = ['terraformer', 'space_dock'];

    /**
     * Value of planets.lithium_conversion_resource when the Interstellar Anomaly Scanner (Orion module) converts
     * lifeform food instead of metal, crystal or deuterium. The conversion columns are core planet columns.
     */
    public const string LITHIUM_CONVERSION_FOOD = 'food';

    /**
     * Highest Lithium conversion workload step: 10 = 100% (10% steps).
     */
    public const int LITHIUM_CONVERSION_MAX_PERCENT_STEP = 10;

    /**
     * The planet object from the model.
     *
     * @var Planet
     */
    private Planet $planet;

    /**
     * The player object who owns this planet.
     *
     * @var PlayerService
     */
    private PlayerService $player;

    /**
     * Lifeform building and research levels of this planet by object id, loaded lazily from
     * planet_lifeform_levels. Reset whenever the planet model is (re)loaded.
     *
     * @var array<int, int>|null
     */
    private array|null $lifeformLevels = null;

    /**
     * Lifeform research slot picks of this planet: species => slot => research id (explicit picks only), loaded
     * lazily from planet_lifeform_research_slots. Reset whenever the planet model is (re)loaded.
     *
     * @var array<int, array<int, int>>|null
     */
    private array|null $lifeformResearchSlots = null;

    /**
     * The moment the planet is being brought up to when that is not the present (see updateUntil()).
     */
    private int|null $updateTime = null;

    /**
     * Planet constructor.
     *
     * @param PlayerServiceFactory $playerServiceFactory
     * @param SettingsService $settingsService
     * @param PlayerService|null $player
     *  Player object that the to be loaded planet belongs to. If none is provided, we will auto
     *  attempt to load the playerService object after loading the planet.
     * @param Planet|null $planet
     *  If supplied the constructor will use this planet object directly, saving a database query.
     * @param int|null $planet_id
     *  If supplied the constructor will try to load the planet from the database.
     */
    public function __construct(PlayerServiceFactory $playerServiceFactory, private SettingsService $settingsService, PlayerService|null $player = null, Planet|null $planet = null, int|null $planet_id = null)
    {
        // Load the planet object if a positive planet ID is given.
        // If no planet ID is given then planet context will not be available
        // but this can be fine for unittests or when creating a new planet.
        if ($planet !== null) {
            $this->planet = $planet;
        } elseif ($planet_id !== null && $planet_id !== 0) {
            $this->loadByPlanetId($planet_id);
        }

        if ($player === null) {
            // If no player has been provided, we load it ourselves here.
            $playerService = $playerServiceFactory->make($this->planet->user_id);
            $this->player = $playerService;
        } else {
            $this->player = $player;
        }
    }

    /**
     * Load planet object by planet ID.
     *
     * @param int $id
     * The planet ID to load.
     *
     * @return void
     */
    public function loadByPlanetId(int $id, bool $lock = false): void
    {
        // Fetch planet model
        $planet = Planet::where('id', $id)->when($lock, fn ($query) => $query->lockForUpdate())->first();

        if ($planet === null) {
            throw new RuntimeException('Planet not found.');
        }

        $this->planet = $planet;
        $this->lifeformLevels = null;
        $this->lifeformResearchSlots = null;
    }

    /**
     * Reloads the planet object from the database.
     *
     * @return void
     */
    public function reloadPlanet(bool $lock = false): void
    {
        $this->loadByPlanetId($this->planet->id, $lock);
    }

    /**
     * Get the player object who owns this planet.
     *
     * @return PlayerService|null
     */
    public function getPlayer(): PlayerService|null
    {
        return $this->player;
    }

    /**
     * Get the jump gate cooldown timestamp.
     *
     * @return int|null
     */
    public function getJumpGateCooldown(): int|null
    {
        return $this->planet->jump_gate_cooldown;
    }

    /**
     * Set the jump gate cooldown timestamp.
     *
     * @param int|null $timestamp
     * @return void
     */
    public function setJumpGateCooldown(int|null $timestamp): void
    {
        $this->planet->jump_gate_cooldown = $timestamp;
        $this->planet->save();
    }

    /**
     * Get the default jump gate target moon ID.
     *
     * @return int|null
     */
    public function getDefaultJumpGateTargetId(): int|null
    {
        return $this->planet->default_jump_gate_target_id;
    }

    /**
     * Set the default jump gate target moon ID.
     *
     * @param int|null $moonId
     * @return void
     */
    public function setDefaultJumpGateTargetId(int|null $moonId): void
    {
        $this->planet->default_jump_gate_target_id = $moonId;
        $this->planet->save();
    }

    /**
     * Set the planet model directly. This is primarily used by unittests in order to mock the planet model.
     *
     * @param Planet $planet
     * @return void
     */
    public function setPlanet(Planet $planet): void
    {
        $this->planet = $planet;
        $this->lifeformLevels = null;
        $this->lifeformResearchSlots = null;
    }

    /**
     * Active lifeform species of this planet (None if no species has been chosen yet).
     *
     * @return LifeformSpecies
     */
    public function getLifeformSpecies(): LifeformSpecies
    {
        return LifeformSpecies::tryFrom((int)($this->planet->lifeform_species ?? 0)) ?? LifeformSpecies::None;
    }

    /**
     * Set the active lifeform species of this planet. Game rules (feature flag, queues) are handled by
     * LifeformService::switchSpecies(); this only stores the value.
     *
     * @param LifeformSpecies $species
     * @param bool $save_planet
     * @return void
     */
    public function setLifeformSpecies(LifeformSpecies $species, bool $save_planet = true): void
    {
        $this->planet->lifeform_species = $species->value;
        $this->player->forgetLifeformResearchWeights();
        if ($save_planet) {
            $this->save();
        }
    }

    /**
     * T1 lifeform population of this planet, or null when it was never settled (see LifeformPopulationService).
     *
     * @return float|null
     */
    public function getLifeformPopulation(): float|null
    {
        return $this->planet->lifeform_population === null ? null : (float)$this->planet->lifeform_population;
    }

    /**
     * Food stock of this planet, or null when it was never settled.
     *
     * @return float|null
     */
    public function getLifeformFood(): float|null
    {
        return $this->planet->lifeform_food === null ? null : (float)$this->planet->lifeform_food;
    }

    /**
     * Store the T1 population and food stock (null: start again at the living space and a full food storage).
     *
     * @param float|null $population
     * @param float|null $food
     * @param bool $save_planet
     * @param bool $affects_research False when the caller knows the change leaves the planet's populated research
     *  slots as they were (the player's research weights only depend on those), so the weights stay cached.
     * @return void
     */
    public function setLifeformPopulationAndFood(float|null $population, float|null $food, bool $save_planet = true, bool $affects_research = true): void
    {
        $this->planet->lifeform_population = $population;
        $this->planet->lifeform_food = $food;
        if ($affects_research) {
            $this->player->forgetLifeformResearchWeights();
        }
        if ($save_planet) {
            $this->save();
        }
    }

    /**
     * All stored lifeform building and research levels of this planet by object id, of every species
     * (active or not). Objects at level 0 may be missing.
     *
     * @return array<int, int>
     */
    public function getLifeformLevels(): array
    {
        if ($this->lifeformLevels === null) {
            $this->lifeformLevels = PlanetLifeformLevel::where('planet_id', $this->planet->id)
                ->pluck('level', 'object_id')
                ->map(fn ($level) => (int)$level)
                ->all();
        }

        return $this->lifeformLevels;
    }

    /**
     * Level of a lifeform building or research on this planet, regardless of the active species.
     *
     * @param int $object_id
     * @return int
     */
    public function getLifeformLevel(int $object_id): int
    {
        return $this->getLifeformLevels()[$object_id] ?? 0;
    }

    /**
     * Explicit lifeform research slot picks of this planet, per species: species value => slot => research id.
     * Slots without a pick hold the species' own research (see LifeformService::getSlotPick()); 0 is an empty slot.
     *
     * @return array<int, array<int, int>>
     */
    public function getLifeformResearchSlotPicks(): array
    {
        if ($this->lifeformResearchSlots === null) {
            $picks = [];
            foreach (PlanetLifeformResearchSlot::where('planet_id', $this->planet->id)->get() as $row) {
                $picks[(int)$row->species][(int)$row->slot] = (int)$row->object_id;
            }
            $this->lifeformResearchSlots = $picks;
        }

        return $this->lifeformResearchSlots;
    }

    /**
     * Forget the cached slot picks (after they were changed directly in the database).
     */
    public function forgetLifeformResearchSlotPicks(): void
    {
        $this->lifeformResearchSlots = null;
        $this->player->forgetLifeformResearchWeights();
    }

    /**
     * Store which research sits in a slot of a species' slot set on this planet.
     *
     * @param LifeformSpecies $species
     * @param int $slot
     * @param int $object_id
     * @return void
     */
    public function setLifeformResearchSlotPick(LifeformSpecies $species, int $slot, int $object_id): void
    {
        PlanetLifeformResearchSlot::updateOrCreate(
            ['planet_id' => $this->planet->id, 'species' => $species->value, 'slot' => $slot],
            ['object_id' => $object_id]
        );

        $picks = $this->getLifeformResearchSlotPicks();
        $picks[$species->value][$slot] = $object_id;
        $this->lifeformResearchSlots = $picks;
        $this->player->forgetLifeformResearchWeights();
    }

    /**
     * Store the level of a lifeform building or research on this planet.
     *
     * @param int $object_id
     * @param int $level
     * @return void
     */
    public function setLifeformLevel(int $object_id, int $level): void
    {
        PlanetLifeformLevel::updateOrCreate(
            ['planet_id' => $this->planet->id, 'object_id' => $object_id],
            ['level' => $level]
        );

        $levels = $this->getLifeformLevels();
        $levels[$object_id] = $level;
        $this->lifeformLevels = $levels;
        $this->player->forgetLifeformResearchWeights();
    }

    /**
     * Checks if the planet name is valid.
     *
     * @param string $name
     * @return bool
     */
    public function isValidPlanetName(string $name): bool
    {
        // Check if the length of the name is between 2 and 20 characters
        if (strlen($name) < 2 || strlen($name) > 20) {
            return false;
        }

        // Check if the name uses only allowed characters
        if (!preg_match('/^[a-zA-Z0-9-_ ]+$/', $name)) {
            return false;
        }

        // Check for invalid placement of hyphens, underscores, and spaces
        if (preg_match('/^[-_ ]|[-_ ]$/', $name)) {
            return false; // Disallow leading and trailing hyphens, underscores, and spaces
        }

        if (preg_match('/[-_ ]{2,}/', $name)) {
            return false; // Disallow consecutive hyphens, underscores, and spaces
        }

        // Check if there are more than three hyphens, underscores, or spaces in the name
        if (preg_match_all('/[-_ ]/', $name, $matches) > 3) {
            return false;
        }

        // If all checks pass
        return true;
    }

    /**
     * Abandon this planet or moon: soft-flag as destroyed (official "Destroyed Planet" behavior).
     * The body remains until the daily purge permanently deletes it.
     *
     * @return void
     */
    public function abandonPlanet(): void
    {
        $this->markAsDestroyed();
    }

    /**
     * Soft-flag this planet/moon as destroyed. Keeps the row for galaxy display and combat until purge.
     *
     * @return void
     */
    public function markAsDestroyed(): void
    {
        // Sanity check: disallow abandoning the last remaining planet of user.
        if ($this->isPlanet() && $this->player->planets->planetCount() < 2) {
            throw new RuntimeException('Cannot abandon only remaining planet.');
        }

        // Sanity check: only block when this player has outbound missions from the planet
        // (and its moon, if any). Incoming foreign fleets must not prevent abandon.
        // Moons abandoned alone are exempt: fleets are handled on permanent delete / moon destruction.
        if ($this->isPlanet()) {
            $fleetMissionService = resolve(FleetMissionService::class);
            $bodyIds = [$this->planet->id];
            if ($this->hasMoon()) {
                $bodyIds[] = $this->moon()->getPlanetId();
            }

            $ownerId = (int) $this->planet->user_id;
            $activeMissions = $fleetMissionService->getActiveMissionsByPlanetIds($bodyIds);
            $hasOutbound = $activeMissions->contains(static function (FleetMission $mission) use ($bodyIds, $ownerId): bool {
                return (int) $mission->user_id === $ownerId
                    && in_array((int) $mission->planet_id_from, $bodyIds, true);
            });

            if ($hasOutbound) {
                throw new RuntimeException('Cannot abandon planet with active fleet missions.');
            }
        }

        $destroyedAt = (int) Date::now()->timestamp;

        // Flag moon with the same timestamp so it is purged in the same 03:00 job as the parent.
        // (Wiki also mentions a separate 01:10 moon release; we deliberately keep them paired.)
        $moon = $this->isPlanet() && $this->hasMoon() ? $this->moon() : null;
        $moon?->applyDestroyedFlag($destroyedAt);

        $this->applyDestroyedFlag($destroyedAt);

        // Fleets that belong to the moon get a new home at once, not only when it is purged.
        if ($moon !== null) {
            $moon->redirectActiveOutgoingMoonMissionsToParentPlanet(true);
        } elseif ($this->isMoon()) {
            $this->redirectActiveOutgoingMoonMissionsToParentPlanet();
        }
        if ($this->isPlanet()) {
            $this->redirectReturningFleetsToMainPlanet();
        }
    }

    /**
     * Fleets on their way back to this abandoned planet land on the owner's main planet instead.
     */
    private function redirectReturningFleetsToMainPlanet(): void
    {
        $player = $this->getPlayer();
        if ($player === null) {
            return;
        }
        // The list only has planets that are not destroyed.
        $player->load($player->getId());
        $home = $player->planets->first();
        if ($home === null || $home->getPlanetId() === $this->getPlanetId()) {
            return;
        }

        $coordinates = $home->getPlanetCoordinates();
        FleetMission::where('planet_id_to', $this->planet->id)
            ->where('processed', 0)
            ->whereNotNull('parent_id')
            ->update([
                'planet_id_to' => $home->getPlanetId(),
                'galaxy_to' => $coordinates->galaxy,
                'system_to' => $coordinates->system,
                'position_to' => $coordinates->position,
                'type_to' => PlanetType::Planet->value,
            ]);
    }

    /**
     * Apply the destroyed flag, clear queues, zero production, and unassign as current planet.
     *
     * @param int $destroyedAt Unix timestamp when the body was marked destroyed.
     * @return void
     */
    public function applyDestroyedFlag(int $destroyedAt): void
    {
        if ($this->isDestroyed()) {
            return;
        }

        BuildingQueue::where('planet_id', $this->planet->id)->delete();
        ResearchQueue::where('planet_id', $this->planet->id)->delete();
        UnitQueue::where('planet_id', $this->planet->id)->delete();
        PlanetMove::where('planet_id', $this->planet->id)->delete();

        $player = $this->getPlayer();
        if ($player !== null && $player->getCurrentPlanetId() === $this->planet->id) {
            $player->setCurrentPlanetId(0);
        }

        $this->planet->destroyed = $destroyedAt;
        $this->planet->metal_production = 0;
        $this->planet->crystal_production = 0;
        $this->planet->deuterium_production = 0;
        $this->planet->energy_used = 0;
        $this->planet->energy_max = 0;
        // Intentionally keep user_id: Galaxy shows "Deep space" in the UI, but ownership
        // clearing needs a nullable FK / sentinel user and coordination with inactive-player
        // deletion (#1490 / #922). Do not clear ownership in this pass.
        $this->save();

        // Drop stale factory cache entries so fleet/galaxy lookups see the destroyed flag.
        resolve(PlanetServiceFactory::class)->forgetPlanetCache(
            $this->planet->id,
            $this->getPlanetCoordinates()->asString(),
            $this->getPlanetType()
        );
        resolve(Lifeforms::class)->forgetPlayerCaches($this->player);
    }

    /**
     * Permanently delete this planet/moon from the database.
     * Teleports fleets still tied to this body, then removes related rows and the planet itself.
     *
     * @param bool $parentBeingDeleted
     *  When true, this moon is being deleted as part of its parent planet's permanent delete.
     *  Moon-origin fleets must then rebind to another active colony, not the dying parent.
     *
     * @return void
     */
    public function permanentlyDeletePlanet(bool $parentBeingDeleted = false): void
    {
        $planetId = $this->planet->id;
        $coordinateKey = $this->getPlanetCoordinates()->asString();
        $planetType = $this->getPlanetType();

        // Keep fleet teleports and the row delete atomic so a mid-purge failure
        // cannot leave fleets recalled while the body still exists.
        DB::transaction(function () use ($parentBeingDeleted) {
            // If this is a planet and has a moon, permanently delete the moon first.
            if ($this->isPlanet() && $this->hasMoon()) {
                $this->moon()->permanentlyDeletePlanet(true);
            }

            $this->teleportFleetsAwayFromPlanet();

            // Moon-origin fleets must keep a valid home planet so they can still return after the moon is gone.
            if ($this->isMoon()) {
                $this->redirectActiveOutgoingMoonMissionsToParentPlanet($parentBeingDeleted);
            }

            // Anonymize remaining fleet mission FK references.
            FleetMission::where('planet_id_from', $this->planet->id)->update(['planet_id_from' => null]);
            FleetMission::where('planet_id_to', $this->planet->id)->update(['planet_id_to' => null]);

            BuildingQueue::where('planet_id', $this->planet->id)->delete();
            ResearchQueue::where('planet_id', $this->planet->id)->delete();
            UnitQueue::where('planet_id', $this->planet->id)->delete();
            PlanetMove::where('planet_id', $this->planet->id)->delete();

            // Update the player's current planet if it is the planet being abandoned.
            $player = $this->getPlayer();
            if ($player !== null && $player->getCurrentPlanetId() === $this->planet->id) {
                $player->setCurrentPlanetId(0);
            }

            $this->planet->delete();
        });

        resolve(PlanetServiceFactory::class)->forgetPlanetCache($planetId, $coordinateKey, $planetType);
    }

    /**
     * Teleport fleets still traveling to or from this planet when it is permanently deleted.
     * Outbound missions are recalled; return missions arrive immediately.
     *
     * @return void
     */
    private function teleportFleetsAwayFromPlanet(): void
    {
        $player = $this->getPlayer();
        $fleetMissionService = $player !== null
            ? resolve(FleetMissionService::class, ['player' => $player])
            : resolve(FleetMissionService::class);
        $missions = $fleetMissionService->getActiveMissionsByPlanetIds([$this->planet->id]);
        $nowTs = (int) Date::now()->timestamp;

        foreach ($missions as $mission) {
            // Skip missions that have already arrived and are mid-processing (e.g. moon destruction).
            // Their FKs are nulled below so processArrival/startReturn can continue safely.
            if ($mission->time_arrival <= $nowTs) {
                continue;
            }

            if ($mission->parent_id === null) {
                // Moon-origin outbound fleets are rebound to the parent planet afterwards
                // (see redirectActiveOutgoingMoonMissionsToParentPlanet) so they can finish
                // the mission and return home. Recalling them here would send them back to
                // the dying moon and then null planet_id_to on delete.
                if ($this->isMoon() && (int) $mission->planet_id_from === (int) $this->planet->id) {
                    continue;
                }

                // Outbound still in flight: recall so ships return to origin immediately.
                $fleetMissionService->cancelMission($mission);
            } else {
                // Return trips still headed to a moon being deleted are rebound to the parent
                // planet below; force-arriving here would land ships on a body about to vanish.
                if ($this->isMoon() && (int) $mission->planet_id_to === (int) $this->planet->id) {
                    continue;
                }

                // Return trip still in flight: force immediate arrival at the home planet.
                $mission->time_arrival = $nowTs;
                if ($mission->time_holding !== null) {
                    $mission->time_holding = 0;
                }
                $mission->save();
                $fleetMissionService->updateMission($mission);
            }
        }
    }

    /**
     * Returns true if this planet/moon is flagged as destroyed (abandoned, awaiting purge).
     */
    public function isDestroyed(): bool
    {
        return (int) $this->planet->destroyed > 0;
    }

    /**
     * Unix timestamp when this body was marked destroyed, or null if active.
     */
    public function getDestroyedAt(): int|null
    {
        $destroyed = (int) $this->planet->destroyed;

        return $destroyed > 0 ? $destroyed : null;
    }

    /**
     * Rebind active missions launched from a moon to a surviving home planet before the moon is deleted.
     * Prefers the parent planet when it remains a valid home; otherwise another active colony of the owner.
     * This preserves the original flight while ensuring the fleet is not later canceled by the dying parent.
     * Also rebinds return trips that were still headed back to the moon.
     *
     * @param bool $parentBeingDeleted True when the parent planet is permanently deleting this moon.
     */
    private function redirectActiveOutgoingMoonMissionsToParentPlanet(bool $parentBeingDeleted = false): void
    {
        $homePlanet = $this->resolveMoonFleetRebindPlanet($parentBeingDeleted);
        if ($homePlanet === null) {
            return;
        }

        $homeCoordinates = $homePlanet->getPlanetCoordinates();
        $homePlanetId = $homePlanet->getPlanetId();
        $ownerId = (int)$this->planet->user_id;
        $toParent = $homeCoordinates->equals($this->getPlanetCoordinates());

        FleetMission::where('planet_id_from', $this->planet->id)
            ->when(!$toParent, fn ($query) => $query->where('user_id', $ownerId))
            ->where('processed', 0)
            ->update([
                'planet_id_from' => $homePlanetId,
                'galaxy_from' => $homeCoordinates->galaxy,
                'system_from' => $homeCoordinates->system,
                'position_from' => $homeCoordinates->position,
                'type_from' => PlanetType::Planet->value,
            ]);

        // Returning fleets land at the new home. If the moon's planet is still there, every other fleet flies on to it
        // too, like when the moon is destroyed by Deathstars. A foreign fleet that already arrived is not moved: its
        // mission happened at the moon and is only waiting to be processed.
        FleetMission::where('planet_id_to', $this->planet->id)
            ->where('processed', 0)
            ->where(fn ($query) => $query->whereNotNull('parent_id')
                ->when($toParent, fn ($query) => $query->orWhere('user_id', $ownerId)->orWhere('time_arrival', '>', (int)Date::now()->timestamp)))
            ->update([
                'planet_id_to' => $homePlanetId,
                'galaxy_to' => $homeCoordinates->galaxy,
                'system_to' => $homeCoordinates->system,
                'position_to' => $homeCoordinates->position,
                'type_to' => PlanetType::Planet->value,
            ]);

        // ACS attacks on the moon become attacks on the planet, so more fleets can still join them.
        if ($toParent) {
            FleetUnion::where('galaxy_to', $homeCoordinates->galaxy)
                ->where('system_to', $homeCoordinates->system)
                ->where('position_to', $homeCoordinates->position)
                ->where('planet_type_to', PlanetType::Moon->value)
                ->update(['planet_type_to' => PlanetType::Planet->value]);
        }
    }

    /**
     * Choose where moon-origin fleets should home after the moon is permanently deleted.
     *
     * Classic OGame: fleets return to the parent planet when it survives. If the parent is
     * already destroyed or being permanently deleted in the same cascade, rebind to another
     * active (non-destroyed) planet of the same owner so the parent's teleport/cancel pass
     * does not wipe the ships.
     *
     * @param bool $parentBeingDeleted
     * @return PlanetService|null
     */
    private function resolveMoonFleetRebindPlanet(bool $parentBeingDeleted = false): PlanetService|null
    {
        $parentPlanet = $this->getParentPlanet();
        if ($parentPlanet === null) {
            return null;
        }

        // Parent remains a valid home base — classic moon-destruction path.
        if (!$parentBeingDeleted && !$parentPlanet->isDestroyed()) {
            return $parentPlanet;
        }

        $player = $this->getPlayer();
        if ($player === null) {
            return null;
        }

        // PlanetListService only includes non-destroyed bodies; reload so a just-flagged
        // parent is excluded when this runs in the same request as soft-delete.
        $player->load($player->getId());

        $parentId = $parentPlanet->getPlanetId();
        foreach ($player->planets->allPlanets() as $planet) {
            if ($planet->getPlanetId() !== $parentId) {
                return $planet;
            }
        }

        // No other active colony (e.g. last-planet edge cases). Fall back to parent so
        // callers still rebind FKs rather than leaving moon IDs that are about to vanish.
        return $parentPlanet;
    }

    /**
     * Changes the name of the planet.
     *
     * @return bool True if the planet name was changed successfully.
     */
    public function setPlanetName(string $name, bool $save_planet = true): bool
    {
        $this->planet->name = $name;

        if ($save_planet) {
            $this->save();
        }

        return true;
    }

    /**
     * Save the planet model to persist changes to the database.
     */
    public function save(): void
    {
        $this->planet->save();
    }

    /**
     * Returns true if the underlying planet model has been initialized. For unittests this can be used to check
     * if the planet model itself has been set up already.
     */
    public function planetInitialized(): bool
    {
        return !empty($this->planet);
    }

    /**
     * Get planet name.
     *
     * @return string
     */
    public function getPlanetName(): string
    {
        return $this->planet->name;
    }

    /**
     * Get planet coordinates in array.
     *
     * @return Coordinate
     *  Array with coordinates (galaxy, system, planet)
     */
    public function getPlanetCoordinates(): Coordinate
    {
        return new Coordinate($this->planet->galaxy, $this->planet->system, $this->planet->planet);
    }

    /**
     * Get planet diameter.
     *
     * @return int
     */
    public function getPlanetDiameter(): int
    {
        return $this->planet->diameter;
    }

    /**
     * Get planet type as enum.
     *
     * @return PlanetType
     */
    public function getPlanetType(): PlanetType
    {
        return PlanetType::from($this->planet->planet_type);
    }

    /**
     * Returns true if the current planet is a moon, false otherwise.
     *
     * @return bool
     */
    public function isMoon(): bool
    {
        return $this->getPlanetType() === PlanetType::Moon;
    }

    /**
     * Returns true if the current planet is a planet, false otherwise.
     *
     * @return bool
     */
    public function isPlanet(): bool
    {
        return $this->getPlanetType() === PlanetType::Planet;
    }

    /**
     * Get planet biome type as string (e.g. gas, ice, jungle etc.)
     *
     * @return string
     */
    public function getPlanetBiomeType(): string
    {
        // Get system and planet.
        $coordinates = $this->getPlanetCoordinates();

        $map_array = [
            1 => ['odd' => 'dry', 'even' => 'desert'],
            2 => ['odd' => 'dry', 'even' => 'desert'],
            3 => ['odd' => 'dry', 'even' => 'desert'],
            4 => ['odd' => 'normal', 'even' => 'dry'],
            5 => ['odd' => 'normal', 'even' => 'dry'],
            6 => ['odd' => 'jungle', 'even' => 'normal'],
            7 => ['odd' => 'jungle', 'even' => 'normal'],
            8 => ['odd' => 'water', 'even' => 'jungle'],
            9 => ['odd' => 'water', 'even' => 'jungle'],
            10 => ['odd' => 'ice', 'even' => 'water'],
            11 => ['odd' => 'ice', 'even' => 'water'],
            12 => ['odd' => 'gas', 'even' => 'ice'],
            13 => ['odd' => 'gas', 'even' => 'ice'],
            14 => ['odd' => 'normal', 'even' => 'gas'],
            15 => ['odd' => 'normal', 'even' => 'gas'],
        ];

        if ($coordinates->system % 2 === 0) {
            $odd_even = 'even';
        } else {
            $odd_even = 'odd';
        }

        return $map_array[$coordinates->position][$odd_even];
    }

    /**
     * Get planet specific image type (e.g. which combination between type and variation).
     *
     * @return string
     */
    public function getPlanetImageType(): string
    {
        // Get system and planet.
        $coordinates = $this->getPlanetCoordinates();
        $system = $coordinates->system;
        $planet = $coordinates->position;

        // Mapping array starts at 1:1:x, for every system higher 1 gets added.
        $map_array = [
            1 => 3,
            2 => 4,
            3 => 5,
            4 => 6,
            5 => 7,
            6 => 8,
            7 => 9,
            8 => 10,
            9 => 1,
            10 => 2,
            11 => 3,
            12 => 4,
            13 => 5,
            14 => 6,
            15 => 7,
        ];

        $base_for_system_1 = $map_array[$planet];
        $system_between_1_and_10_modifier = ($system % 10) - 1;

        if ($system_between_1_and_10_modifier === -1) {
            $system_between_1_and_10_modifier = 9;
        }

        $type = $base_for_system_1 + $system_between_1_and_10_modifier;

        if ($type > 10) {
            $type -= 10;
        }

        // For a moon, we need to map planet types 1-10 to moon types 1-5.
        // Moon types are planet types 1-5 repeated.
        if ($this->isMoon()) {
            if ($type > 5) {
                $type -= 5;
            }
        }

        // Return a string
        return (string)$type;
    }

    /**
     * @return int
     */
    public function getPlanetFieldMax(): int
    {
        $extra_fields = 0;
        if ($this->planet->terraformer != 0) {
            // For every level, it increases by 5
            $extra_fields += $this->planet->terraformer * 5;

            // For every 2 levels, it adds another bonus field
            $two_level_bonus_count = (int)(floor($this->planet->terraformer / 2));
            $extra_fields += $two_level_bonus_count;
        }

        if ($this->planet->lunar_base != 0) {
            // For every level, it increases by 3
            $extra_fields += $this->planet->lunar_base * 3;
        }

        // Planet Fields and Moon Fields items.
        $extra_fields += (int)($this->planet->item_fields ?? 0);

        // Orion: live gives planets 50 more fields for the Interstellar Anomaly Scanner.
        $extra_fields += resolve(Orion::class)->getExtraPlanetFields($this);

        return $extra_fields + $this->planet->field_max;
    }

    /**
     * Get planet metal production per second (decimal number).
     *
     * @return float
     */
    public function getMetalProductionPerSecond(): float
    {
        return $this->getMetalProductionPerHour() / 3600;
    }

    /**
     * Get planet metal production per hour.
     *
     * @return float
     */
    public function getMetalProductionPerHour(): float
    {
        return $this->planet->metal_production ?? 0;
    }

    /**
     * Get planet crystal production per second (decimal number).
     *
     * @return float
     * Crystal production per second.
     */
    public function getCrystalProductionPerSecond(): float
    {
        return $this->getCrystalProductionPerHour() / 3600;
    }

    /**
     * Get planet crystal production per hour.
     *
     * @return float
     */
    public function getCrystalProductionPerHour(): float
    {
        return $this->planet->crystal_production ?? 0;
    }

    /**
     * Get planet deuterium production per second (decimal number).
     *
     * @return float
     */
    public function getDeuteriumProductionPerSecond(): float
    {
        return $this->getDeuteriumProductionPerHour() / 3600;
    }

    /**
     * Get planet deuterium production per hour.
     *
     * @return float
     */
    public function getDeuteriumProductionPerHour(): float
    {
        return $this->planet->deuterium_production ?? 0;
    }

    /**
     * Get planet energy amount.
     *
     * @return Resource
     * Energy amount.
     */
    public function energy(): Resource
    {
        // Live OGame floors production minus the exact consumption (194,763 - 193,413.8 = 1,349), not production
        // minus the floored consumption.
        $energy = floor((float)$this->planet->energy_max - $this->energyConsumptionExact() + self::ENERGY_EPSILON);

        return new Resource($energy);
    }

    /**
     * Removes resources from planet.
     * When $save_planet is true, uses atomic database operations to prevent race conditions.
     *
     * @param Resources $resources
     * Array with resources to deduct.
     * @param bool $save_planet
     */
    public function deductResources(Resources $resources, bool $save_planet = true): void
    {
        if ($save_planet) {
            if (!$this->deductResourcesAtomic($resources)) {
                throw new RuntimeException('Planet does not have enough resources.');
            }
        } else {
            // In-memory update only, caller is responsible for atomicity and saving
            if (!$this->hasResources($resources)) {
                throw new RuntimeException('Planet does not have enough resources.');
            }

            if (!empty($resources->metal->get())) {
                $this->planet->metal -= $resources->metal->get();
            }
            if (!empty($resources->crystal->get())) {
                $this->planet->crystal -= $resources->crystal->get();
            }
            if (!empty($resources->deuterium->get())) {
                $this->planet->deuterium -= $resources->deuterium->get();
            }
        }
    }

    /**
     * Checks if this planet has equal or more than the requested resources.
     *
     * @param Resources $resources
     * Array with resources to check.
     *
     * @return bool
     */
    public function hasResources(Resources $resources, bool $useProductionEnergy = false): bool
    {
        if (!empty($resources->metal->get()) && ceil($this->metal()->get()) < $resources->metal->get()) {
            return false;
        }
        if (!empty($resources->crystal->get()) && ceil($this->crystal()->get()) < $resources->crystal->get()) {
            return false;
        }
        if (!empty($resources->deuterium->get()) && ceil($this->deuterium()->get()) < $resources->deuterium->get()) {
            return false;
        }
        if (!empty($resources->energy->get())) {
            $energyAvailable = $useProductionEnergy
                ? $this->energyProduction()->get()
                : $this->energy()->get();
            if (ceil($energyAvailable) < $resources->energy->get()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check if this planet has equal or more than the requested units.
     *
     * @param UnitCollection $units
     * @return bool
     */
    public function hasUnits(UnitCollection $units): bool
    {
        foreach ($units->units as $unit) {
            if ($this->getObjectAmount($unit->unitObject->machine_name) < $unit->amount) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get planet metal amount.
     *
     * @return Resource
     */
    public function metal(): Resource
    {
        $metal = $this->planet->metal;

        if (empty($metal)) {
            $metal = 0;
        }

        return new Resource($metal);
    }

    /**
     * Get planet crystal amount.
     *
     * @return Resource
     */
    public function crystal(): Resource
    {
        $crystal = $this->planet->crystal;

        return new Resource($crystal);
    }

    /**
     * Get planet deuterium amount.
     *
     * @return Resource
     */
    public function deuterium(): Resource
    {
        $deuterium = $this->planet->deuterium;

        return new Resource($deuterium);
    }

    /**
     * Get the amount of resources on this planet.
     *
     * @return Resources
     */
    public function getResources(): Resources
    {
        return new Resources($this->metal()->get(), $this->crystal()->get(), $this->deuterium()->get(), $this->energy()->get());
    }

    /**
     * Get the total amount of ship unit objects on this planet that can fly.
     *
     * @return int
     */
    public function getFlightShipAmount(): int
    {
        $totalCount = 0;

        $objects = ObjectService::getShipObjects();
        foreach ($objects as $object) {
            if ($object->machine_name === 'solar_satellite') {
                // Do not count solar satellite as ship.
                continue;
            }
            $totalCount += $this->planet->{$object->machine_name};
        }

        return $totalCount;
    }

    /**
     * Get all ship objects currently placed on this planet.
     *
     * @return UnitCollection
     */
    public function getShipUnits(): UnitCollection
    {
        $units = new UnitCollection();
        $objects = ObjectService::getShipObjects();
        foreach ($objects as $object) {
            if ($this->planet->{$object->machine_name} > 0) {
                $units->addUnit($object, $this->planet->{$object->machine_name});
            }
        }

        return $units;
    }

    /**
     * Get all defense units currently placed on this planet.
     *
     * @return UnitCollection
     */
    public function getDefenseUnits(): UnitCollection
    {
        $units = new UnitCollection();
        $objects = ObjectService::getDefenseObjects();
        foreach ($objects as $object) {
            if ($this->planet->{$object->machine_name} > 0) {
                $units->addUnit($object, $this->planet->{$object->machine_name});
            }
        }

        return $units;
    }

    /**
     * Get array with all building objects on this planet.
     *
     * @return array<string, int>
     */
    public function getBuildingArray(): array
    {
        // TODO: can this logic be moved to the EspionageReport class if its not used elsewehere?
        $array = [];
        $objects = [...ObjectService::getBuildingObjects(), ...ObjectService::getStationObjects()];
        foreach ($objects as $object) {
            if ($this->planet->{$object->machine_name} > 0) {
                $array[$object->machine_name] = $this->planet->{$object->machine_name};
            }
        }

        return $array;
    }

    /**
     * Gets the time of upgrading a building on this planet to the next level.
     *
     * @param string $machine_name
     * @return int
     * @throws Exception
     */
    public function getBuildingConstructionTime(string $machine_name, int|null $level = null): int
    {
        // Orion Control Centre levels always build in 1 second (live).
        $fixed = resolve(Orion::class)->getFixedConstructionTime($machine_name);
        if ($fixed !== null) {
            return $fixed;
        }

        // $level: the level to build (default the next one).
        $next_level = $level ?? $this->getObjectLevel($machine_name) + 1;
        // Build time comes from the full price: a lifeform cost discount (Mineral Research Centre) does not shorten
        // it. Not checked in game (one public library says it does, a public calculator says it does not); the
        // full price is kept until a live timer settles it. Confidence: unverified.
        $price = $level === null ? ObjectService::getObjectFullPrice($machine_name, $this) : ObjectService::getObjectRawPrice($machine_name, $level);

        $robotfactory_level = $this->getObjectLevel('robot_factory');
        $nanitefactory_level = $this->getObjectLevel('nano_factory');
        $universe_speed = $this->settingsService->economySpeed();

        // Sanity check: if universe speed is 0, set it to 1 to prevent division by zero.
        if ($universe_speed == 0) {
            $universe_speed = 1;
        }

        // Nanite Factory uses the simplified formula without the level-based factor
        // Formula: (Metal + Crystal) / (2500 * (1 + Robotics Factory Level) * 2^Nanite Factory Level * Universe Speed)
        if ($machine_name === 'nano_factory') {
            $time_hours =
                (
                    ($price->metal->get() + $price->crystal->get())
                    /
                    (2500 * (1 + $robotfactory_level) * $universe_speed * (2 ** $nanitefactory_level))
                );
        } else {
            // Other buildings use the formula with level-based factor
            $time_hours =
                (
                    ($price->metal->get() + $price->crystal->get())
                    /
                    (2500 * max((4 - ($next_level / 2)), 1) * (1 + $robotfactory_level) * $universe_speed * (2 ** $nanitefactory_level))
                );
        }

        // Lifeform research shortens the Terraformer, Missile Silo and Alliance Depot (serverData).
        $lifeform_cut = resolve(Lifeforms::class)->getBuildingTimeReduction($this->player, ObjectService::getObjectByMachineName($machine_name)->id);

        $time_seconds = (int)($time_hours * 3600 * (1 - $lifeform_cut));

        // Minimum time is always 1 second for all objects/units.
        if ($time_seconds < 1) {
            $time_seconds = 1;
        }

        return $time_seconds;
    }

    /**
     * Gets the time required to downgrade a building on this planet by one level.
     *
     * @param string $machine_name
     * @return int
     * @throws Exception
     */
    public function getBuildingDowngradeTime(string $machine_name, int|null $target_level = null): int
    {
        // Orion Control Centre levels build in 1 second (live); tearing one down is assumed to match.
        $fixed = resolve(Orion::class)->getFixedConstructionTime($machine_name);
        if ($fixed !== null) {
            return $fixed;
        }

        $current_level = $this->getObjectLevel($machine_name);

        // If target_level is provided, use it (for calculating downgrade time when upgrades are in queue)
        // Otherwise, use current_level
        $level_for_calculation = $target_level ?? $current_level;

        // Cannot downgrade if already at level 0
        if ($level_for_calculation <= 0) {
            return 1;
        }

        // Get the price for the level (cost to build from level-1 to level)
        $price = ObjectService::getObjectRawPrice($machine_name, $level_for_calculation);

        $robotfactory_level = $this->getObjectLevel('robot_factory');
        $nanitefactory_level = $this->getObjectLevel('nano_factory');
        $universe_speed = $this->settingsService->economySpeed();

        // Sanity check: if universe speed is 0, set it to 1 to prevent division by zero.
        if ($universe_speed == 0) {
            $universe_speed = 1;
        }

        // Nanite Factory uses the simplified formula without the level-based factor
        // Formula: (Metal + Crystal) / (2500 * (1 + Robotics Factory Level) * 2^Nanite Factory Level * Universe Speed)
        if ($machine_name === 'nano_factory') {
            $time_hours =
                (
                    ($price->metal->get() + $price->crystal->get())
                    /
                    (2500 * (1 + $robotfactory_level) * $universe_speed * (2 ** $nanitefactory_level))
                );
        } else {
            // Other buildings use the formula with level-based factor
            // Same formula as construction time but for level instead of next_level
            $time_hours =
                (
                    ($price->metal->get() + $price->crystal->get())
                    /
                    (2500 * max((4 - ($level_for_calculation / 2)), 1) * (1 + $robotfactory_level) * $universe_speed * (2 ** $nanitefactory_level))
                );
        }

        $time_seconds = (int)($time_hours * 3600);

        // Minimum time is always 1 second for all objects/units.
        if ($time_seconds < 1) {
            $time_seconds = 1;
        }

        return $time_seconds;
    }

    /**
     * Gets the level of a building on this planet.
     *
     * @param string $machine_name
     * The machine name of the object.
     *
     * @return int
     */
    public function getObjectLevel(string $machine_name): int
    {
        $object = ObjectService::getObjectByMachineName($machine_name);
        $level = $this->planet->{$object->machine_name};

        // Required for unittests to work because db factories do not always set initial values.
        if (empty($level)) {
            $level = 0;
        }

        return $level;
    }

    /**
     * Gets the time of building a ship/defense unit on this planet.
     *
     * @param string $machine_name
     * @return int
     * @throws Exception
     */
    public function getUnitConstructionTime(string $machine_name): int
    {
        $object = ObjectService::getUnitObjectByMachineName($machine_name);

        $shipyard_level = $this->getObjectLevel('shipyard');
        $nanitefactory_level = $this->getObjectLevel('nano_factory');
        $universe_speed = $this->settingsService->economySpeed();

        // Sanity check: if universe speed is 0, set it to 1 to prevent division by zero.
        if ($universe_speed == 0) {
            $universe_speed = 1;
        }

        // The actual formula which return time in seconds
        $time_hours =
            (
                ($object->properties->structural_integrity->rawValue)
                /
                (2500 * (1 + $shipyard_level) * $universe_speed * (2 ** $nanitefactory_level))
            );

        // Lifeform buildings of the planet shorten ships, not defence (serverData).
        if ($object->type === GameObjectType::Ship) {
            $time_hours *= 1 - resolve(Lifeforms::class)->getShipTimeReduction($this);
        }

        $time_seconds = (int)($time_hours * 3600);

        // Minimum time is always 1 second for all objects/units.
        if ($time_seconds < 1) {
            $time_seconds = 1;
        }

        return $time_seconds;
    }

    /**
     * Total research time cut (0..1): the character class cut and the Technocrat's cut add up
     * (Discoverer and Technocrat together: -50%).
     *
     * @return float
     */
    public function getResearchTimeCut(): float
    {
        // Character class research time multiplier (Discoverer: -25%).
        $characterClassService = app(CharacterClassService::class);
        $enhancement = resolve(Lifeforms::class)->getClassEnhancement($this->player);
        $cut = 1 - $characterClassService->getResearchTimeMultiplier($this->player->getUser(), $enhancement);

        // Technocrat: -25% research time. Value: player wiki; adding it to the class cut: unverified.
        if ($this->player->hasTechnocrat()) {
            $cut += self::TECHNOCRAT_RESEARCH_TIME_CUT;
        }

        return min(1.0, $cut);
    }

    /**
     * Gets the time of researching a technology.
     *
     * @param string $machine_name
     * @return float
     * @throws Exception
     */
    public function getTechnologyResearchTime(string $machine_name, int|null $level = null): float
    {
        // Research time comes from the full price: the Improved Stellarator's plasma discount does not shorten it
        // (not checked in game, see getBuildingConstructionTime()). Confidence: unverified. $level: the level to
        // research (default the next one).
        $price = $level === null ? ObjectService::getObjectFullPrice($machine_name, $this) : ObjectService::getObjectRawPrice($machine_name, $level);
        $research_lab_level = $this->getResearchNetworkLabLevel($machine_name);

        // Research speed is = (economy x research speed).
        $universe_speed = $this->settingsService->economySpeed() * $this->settingsService->researchSpeed();

        // Sanity check: if universe speed is 0, set it to 1 to prevent division by zero.
        if ($universe_speed == 0) {
            $universe_speed = 1;
        }

        // The actual formula which return time in seconds
        $time_hours =
            (
                ($price->metal->get() + $price->crystal->get())
                /
                (1000 * (1 + $research_lab_level) * $universe_speed)
            );

        // Officer and class research time cuts add up; the lifeform research-time techs then multiply on top
        // (two live timers fit within 1% this way). Applied to the unrounded time, floored once at the end.
        // Confidence: unverified (only lifeform research was matched to the second; normal research fits).
        $lifeform_cut = resolve(Lifeforms::class)->getResearchTimeReduction($this->player, ObjectService::getObjectByMachineName($machine_name)->id);
        $time_seconds = (int)floor($time_hours * 3600 * (1 - $this->getResearchTimeCut()) * (1 - $lifeform_cut));

        // Minimum time is always 1 second for all objects/units.
        if ($time_seconds < 1) {
            $time_seconds = 1;
        }

        return $time_seconds;
    }

    /**
     * Gets the Intergalactic Research Network combined research lab level for object.
     *
     * @param string $machine_name
     * @return int
     */
    public function getResearchNetworkLabLevel(string $machine_name): int
    {
        $research_lab_level = $this->getObjectLevel('research_lab');

        $player = $this->getPlayer();
        if ($player === null) {
            throw new RuntimeException('Planet has no owner.');
        }

        // The Intergalactic Research Network technology enables multiple research labs
        // across different planets to collaborate, significantly reducing research times.
        $irn_level = $player->getResearchLevel('intergalactic_research_network');
        if ($irn_level > 0) {
            // Get the research lab levels of all planets in the player's possession.
            $research_lab_levels = [];
            foreach ($player->planets->allPlanets() as $planet) {
                // Check if the object's requirements are met on the planet;
                // otherwise, the planet's research lab cannot be included in the research network.
                if (!ObjectService::objectRequirementsMet($machine_name, $planet)) {
                    continue;
                }

                // Exclude the current planet, as it is already part of the research network.
                if ($planet->getPlanetId() === $this->getPlanetId()) {
                    continue;
                }

                $research_lab_levels[] = $planet->getObjectLevel('research_lab');
            }

            // Sort the research lab levels in descending order so the highest levels are first.
            rsort($research_lab_levels);

            // Take the first $irn_level research labs and append the sum of their levels to the current planet's
            // research lab level. This will result in the effective research lab level.
            $research_lab_level += array_sum(array_slice($research_lab_levels, 0, $irn_level));
        }

        return $research_lab_level;
    }

    /**
     * Sets the building production percentage.
     *
     * @param int $building_id
     * @param int $percentage
     * @return bool
     * @throws Exception
     */
    public function setBuildingPercent(int $building_id, int $percentage): bool
    {
        $building = ObjectService::getObjectById($building_id);

        // Sanity check: model property exists.
        if (!isset($this->planet->{$building->machine_name . '_percent'})) {
            return false;
        }

        // Sanity check: percentage inside allowed values.
        // Default max is 10 (100%), but crawlers can go to 15 (150%) for Collector class
        $maxPercentage = 10;
        if ($building->machine_name === 'crawler') {
            $characterClassService = app(CharacterClassService::class);
            $maxPercentage = $characterClassService->getMaxCrawlerOverload($this->player->getUser()) / 10;
        }

        if ($percentage < 0 || $percentage > $maxPercentage) {
            return false;
        }

        $this->planet->{$building->machine_name . '_percent'} = $percentage;
        $this->save();

        return true;
    }

    /**
     * Update this planet's resources, buildings, shipyard, defenses and research.
     * This should happen on every users page load and every time the planet is touched.
     *
     * @return void
     * @throws Exception
     * @throws Throwable
     */
    public function update(): void
    {
        DB::transaction(function () {
            // Attempt to acquire a lock on the row for this planet. This is to prevent
            // race conditions when multiple requests are updating the same planet and
            // potentially doing double insertions or overwriting each other's changes.
            $planet = Planet::where('id', $this->getPlanetId())
                ->lockForUpdate()
                ->first();

            if ($planet) {
                // Continue with the locked row. Reading it again without a lock could return older data when this
                // runs inside a longer transaction (fleet missions).
                $this->planet = $planet;
                $this->lifeformLevels = null;
                $this->lifeformResearchSlots = null;

                // ------
                // 1. Update lifeform building and research queues (with the buildings that ended before each of them)
                // ------
                $this->updateLifeformQueues();

                // ------
                // 1b. Update building queue (handles segmented resource calculation)
                // ------
                $this->updateBuildingQueue(false);

                // ------
                // 2. Update remaining resources after all buildings processed
                // ------
                $this->updateResources(false);

                // ------
                // 3. Update unit queue
                // ------
                $this->updateUnitQueue(false);

                // ------
                // 4. Update resource production / consumption
                // ------
                $this->updateResourceProductionStats(false);

                // ------
                // 5. Update resource storage
                // ------
                $this->updateResourceStorageStats(false);

                // Save the planet manually here to prevent it from happening 5+ times in the methods above.
                $this->save();
            } else {
                throw new Exception('Could not acquire planet update lock.');
            }
        });
    }

    /**
     * Bring the planet's resources and queues to a moment that can lie in the past, and no further: what an order that
     * starts then is paid with. Locks the planet and reads it fresh, so unsaved changes to it are lost.
     *
     * @param int $time
     * @return void
     */
    public function updateUntil(int $time): void
    {
        DB::transaction(function () use ($time): void {
            resolve(PlanetLockService::class)->lock($this);

            $previous = $this->updateTime;
            $this->updateTime = $time;
            try {
                $this->updateLifeformQueues();
            } finally {
                $this->updateTime = $previous;
            }
            $this->updateBuildingsUntil($time);
            $this->save();
        });
    }

    /**
     * Complete the buildings that ended by a moment and count production up to it. The caller holds the planet lock and
     * saves the planet.
     *
     * @param int $time
     * @return void
     */
    public function updateBuildingsUntil(int $time): void
    {
        $previous = $this->updateTime;
        $this->updateTime = $time;
        try {
            $this->updateBuildingQueue(false);
            $this->updateResourcesUntil($time, false);
        } finally {
            $this->updateTime = $previous;
        }
    }

    /**
     * The moment the planet is being brought up to: the present, except within updateUntil().
     *
     * @return int
     */
    public function getUpdateTime(): int
    {
        return $this->updateTime ?? (int)Date::now()->timestamp;
    }

    /**
     * The moment up to which the planet's resources are counted.
     */
    public function getLastUpdateTime(): int
    {
        return (int)$this->planet->time_last_update;
    }

    /**
     * Whether the planet could pay for an order at a moment in the past. An order that waited for one that ended then
     * is canceled if not. The planet can already be further, for example because another player's fleet arrived: what
     * it produced since does not count. A full storage doesn't tell when it got full, so it counts as full then.
     *
     * @param Resources $price
     * @param int $time
     * @return bool
     */
    public function couldPayAt(Resources $price, int $time): bool
    {
        $hours = ($this->planet->time_last_update - $time) / 3600;
        if ($hours <= 0) {
            // The planet is at that moment: whether it can pay shows when it does.
            return true;
        }

        $storages = ['metal' => $this->metalStorage(), 'crystal' => $this->crystalStorage(), 'deuterium' => $this->deuteriumStorage()];
        foreach ($storages as $resource => $storage) {
            $cost = $price->{$resource}->get();
            $stock = $this->planet->{$resource};
            $produced = $stock >= $storage->get() ? 0 : max(0, $this->planet->{$resource . '_production'}) * $hours;
            if ($cost > 0 && $stock - $produced < $cost) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get the time the planet was last updated.
     *
     * @return Carbon
     */
    public function getUpdatedAt(): Carbon
    {
        return new Carbon($this->planet->time_last_update);
    }

    /**
     * Get the number of minutes since the planet was last updated.
     *
     * @return int
     */
    public function getMinutesSinceLastUpdate(): int
    {
        $lastUpdate = $this->getUpdatedAt();
        return (int) $lastUpdate->diffInMinutes(Date::now());
    }

    /**
     * Update this planet's resources according to production.
     * This should happen on every users page load and every time the planet is touched.
     *
     * @param bool $save_planet
     *   Optional flag whether to save the planet in this method. This defaults to TRUE
     *   but can be set to FALSE when update happens in bulk and the caller method calls
     *   the save planet itself to prevent on unnecessary multiple updates.
     */
    // TODO: add unittest to check that updating fractional resources
    // e.g. if planet has production of 30/hour.. that when it updates
    // every 30 seconds it still gets the 30 per hour overall instead
    // of getting 0 because every update the added resource rounds down to 0.

    // TODO: add unittest to check that adding resources to planet via transport
    // missions works correctly and that the resources are added to the planet.
    // But that resources are not added by mine production. And that when resources
    // are added in bulk e.g. after 2 days of inactivity it still maxes out at the
    // storage limit.
    public function updateResources(bool $save_planet = true): void
    {
        $current_time = (int)Date::now()->timestamp;
        $this->updateResourcesUntil($current_time, $save_planet);
    }

    /**
     * Update resources from time_last_update until a specific timestamp.
     * This method is used to calculate resources in segments when processing
     * building queue items that complete at different times.
     *
     * @param int $until_time The timestamp to calculate resources until
     * @param bool $save_planet Whether to save the planet after updating
     * @return void
     */
    public function updateResourcesUntil(int $until_time, bool $save_planet = true): void
    {
        // The stored rates are those from before vacation mode on a planet that was not opened since: they count up to
        // its start, nothing is produced after it.
        $vacationStart = $this->getPlayer()?->getVacationModeStart();
        if ($vacationStart !== null && $vacationStart < $until_time) {
            if ($this->planet->time_last_update > 0 && $this->planet->time_last_update < $vacationStart) {
                $this->updateResourcesUntil($vacationStart, $save_planet);
            }
            $this->updateResourceProductionStats(false);
        }

        // An officer that expired inside the interval pays its bonus only until its expiry: accrue up to
        // each expiry with the stored rate (which still includes the officer), then recalculate production.
        $player = $this->getPlayer();
        if ($player !== null && $this->planet->time_last_update > 0) {
            foreach ($player->getOfficerExpiriesBetween($this->planet->time_last_update, $until_time) as $expiry) {
                $this->accrueResourcesUntil($expiry, $save_planet);
                $this->updateResourceProductionStatsAt($expiry);
            }
        }

        $this->accrueResourcesUntil($until_time, $save_planet);
    }

    /**
     * Recalculate production with the officers and items (boosters) active at a moment, for resources that are still to
     * be counted from then on. The caller saves the planet.
     *
     * @param int $time
     * @return void
     */
    public function updateResourceProductionStatsAt(int $time): void
    {
        $player = $this->getPlayer();
        $player?->setOfficerReferenceTime($time);
        try {
            $this->updateResourceProductionStats(false);
        } finally {
            $player?->setOfficerReferenceTime(null);
        }
    }

    /**
     * Add resources produced from time_last_update until a timestamp at the planet's stored hourly rates.
     *
     * @param int $until_time
     * @param bool $save_planet
     * @return void
     */
    private function accrueResourcesUntil(int $until_time, bool $save_planet = true): void
    {
        $time_last_update = $this->planet->time_last_update;

        // Initialize time_last_update if not set to prevent calculating from epoch
        if ($time_last_update <= 0) {
            $time_last_update = $until_time;
            $this->planet->time_last_update = $until_time;
        }

        // Destroyed planets produce nothing; advance the clock without accruing resources
        // even if production rates were left non-zero by a concurrent update.
        if ($this->isDestroyed()) {
            if ($time_last_update < $until_time) {
                $this->planet->time_last_update = $until_time;
                if ($save_planet) {
                    $this->save();
                }
            }

            return;
        }

        if ($time_last_update < $until_time) {
            // Last updated time is in past, so update resources based on hourly
            // production.
            $hours_difference = ($until_time - $time_last_update) / 3600;

            $add_resources = new Resources(0, 0, 0, 0);

            // Metal calculation.
            $max_metal = $this->metalStorage()->get();
            $current_metal = $this->metal()->get();
            if ($current_metal < $max_metal) {
                $add_resources->metal->add(new Resource($this->planet->metal_production * $hours_difference));

                // Prevent adding more metal than the max limit can support (storage limit).
                if (($current_metal + $add_resources->metal->get()) > $max_metal) {
                    $add_resources->metal->set($max_metal - $current_metal);
                }
            }

            // Crystal calculation.
            $max_crystal = $this->crystalStorage()->get();
            if ($this->crystal()->get() < $max_crystal) {
                $add_resources->crystal->add(new Resource($this->planet->crystal_production * $hours_difference));

                // Prevent adding more crystal than the max limit can support (storage limit).
                if (($this->crystal()->get() + $add_resources->crystal->get()) > $max_crystal) {
                    $add_resources->crystal->set($max_crystal - $this->crystal()->get());
                }
            }

            // Deuterium calculation.
            $max_deuterium = $this->deuteriumStorage()->get();
            if ($this->deuterium()->get() < $max_deuterium) {
                $add_resources->deuterium->add(new Resource($this->planet->deuterium_production * $hours_difference));

                // Prevent adding more deuterium than the max limit can support (storage limit).
                if (($this->deuterium()->get() + $add_resources->deuterium->get()) > $max_deuterium) {
                    $add_resources->deuterium->set($max_deuterium - $this->deuterium()->get());
                }
            }

            // Orion: the Interstellar Anomaly Scanner converts one resource into account-wide Lithium.
            // This replaces the computed change of that resource with production minus conversion.
            $orion = resolve(Orion::class);
            $orion->settleConversion($this, $hours_difference, $add_resources);

            // Lifeforms: population grows and eats, food is made (and converted to Lithium when the scanner
            // converts food). Nothing is settled unless lifeforms are enabled and this is a planet.
            $orion->creditFoodConversion($this, resolve(Lifeforms::class)->settlePopulation($this, $hours_difference));

            $this->addResources($add_resources, $save_planet);
            $this->planet->time_last_update = $until_time;

            if ($save_planet) {
                $this->save();
            }
        }
    }

    /**
     * Get planet metal storage (max amount this planet can contain).
     *
     * @return Resource
     */
    public function metalStorage(): Resource
    {
        $storage = $this->planet->metal_max;

        return new Resource($storage);
    }

    /**
     * Get planet crystal storage (max amount this planet can contain).
     *
     * @return Resource
     */
    public function crystalStorage(): Resource
    {
        $storage = $this->planet->crystal_max;

        return new Resource($storage);
    }

    /**
     * Get planet deuterium storage (max amount this planet can contain).
     *
     * @return Resource
     */
    public function deuteriumStorage(): Resource
    {
        $storage = $this->planet->deuterium_max;

        return new Resource($storage);
    }

    /**
     * Pay resources back in the database itself, so what other requests spent since this planet was loaded stays
     * spent. For callers that cannot lock and reload the planet, because it may hold changes that are not saved yet.
     *
     * @param Resources $resources
     * @return void
     */
    public function refundResources(Resources $resources): void
    {
        $updates = $amounts = [];
        foreach (['metal', 'crystal', 'deuterium'] as $resource) {
            $amount = (int)$resources->{$resource}->get();
            if ($amount <= 0) {
                continue;
            }
            $updates[$resource] = DB::raw("{$resource} + {$amount}");
            $amounts[$resource] = $amount;
        }

        if ($updates !== []) {
            Planet::where('id', $this->getPlanetId())->update($updates);
            $this->changeLoadedAmounts($amounts);
        }
    }

    /**
     * Follow a change the database already has in the loaded planet. An amount without unsaved changes stays that way,
     * so a later save does not write this possibly older amount over the row.
     *
     * @param array<string, int> $amounts Resource or unit name => change.
     * @return void
     */
    private function changeLoadedAmounts(array $amounts): void
    {
        foreach ($amounts as $column => $amount) {
            if ($amount === 0) {
                continue;
            }
            $unchanged = !$this->planet->isDirty($column);
            $this->planet->{$column} += $amount;
            if ($unchanged) {
                $this->planet->syncOriginalAttribute($column);
            }
        }
    }

    /**
     * Whether the planet has the energy a price asks for. Energy is needed, not spent.
     *
     * @param Resources $price
     * @param string $machine_name The object the price belongs to.
     * @return bool
     */
    public function hasEnergyFor(Resources $price, string $machine_name): bool
    {
        return $this->hasResources(new Resources(0, 0, 0, $price->energy->get()), in_array($machine_name, self::PRODUCTION_ENERGY_OBJECTS, true));
    }

    /**
     * Adds resources to a planet.
     *
     * @param Resources $resources
     *
     * @param bool $save_planet
     * Optional flag whether to save the planet in this method. This defaults to TRUE
     * but can be set to FALSE when update happens in bulk and the caller method calls
     * the save planet itself to prevent on unnecessary multiple updates.
     */
    public function addResources(Resources $resources, bool $save_planet = true): void
    {
        if (!empty($resources->metal->get())) {
            $this->planet->metal += $resources->metal->get();
        }
        if (!empty($resources->crystal->get())) {
            $this->planet->crystal += $resources->crystal->get();
        }
        if (!empty($resources->deuterium->get())) {
            $this->planet->deuterium += $resources->deuterium->get();
        }

        // Ensure that resources cannot go below 0. This is to prevent negative values due to negative resource production
        // which could be caused by e.g. consumption of deuterium (high level fusion plant) and not enough
        // production (low level deuterium synthesizer).
        $this->planet->metal = max(0, $this->planet->metal);
        $this->planet->crystal = max(0, $this->planet->crystal);
        $this->planet->deuterium = max(0, $this->planet->deuterium);

        if ($save_planet) {
            $this->save();
        }
    }

    /**
     * @param ResourceType $resource
     * @param int|float $amount
     * @param bool $save_planet
     * @return void
     * @throws Exception
     */
    public function addResource(ResourceType $resource, int|float $amount, bool $save_planet = true): void
    {
        if (isset($this->planet->{$resource->value})) {
            $this->planet->{$resource->value} += $amount;
            if ($save_planet) {
                $this->save();
            }
        } else {
            throw new Exception('Invalid Resource');
        }
    }

    /**
     * Returns true if the planet has a moon, false otherwise.
     *
     * @return bool
     */
    public function hasMoon(): bool
    {
        // If this planet is a moon, it cannot have another moon.
        if ($this->isMoon()) {
            return false;
        }

        // Look up by coordinates so destroyed/unowned planets still resolve moons.
        $planetServiceFactory = resolve(PlanetServiceFactory::class);

        return $planetServiceFactory->makeMoonForCoordinate($this->getPlanetCoordinates()) !== null;
    }

    /**
     * Returns moon object associated with this planet. If no moon is found, an exception is thrown.
     *
     * @return PlanetService
     */
    public function moon(): PlanetService
    {
        // Look up by coordinates so destroyed/unowned planets still resolve moons.
        $planetServiceFactory = resolve(PlanetServiceFactory::class);
        $moon = $planetServiceFactory->makeMoonForCoordinate($this->getPlanetCoordinates());

        if ($moon === null) {
            throw new RuntimeException('No moon found for this planet.');
        }

        return $moon;
    }

    /**
     * Returns the parent planet for this moon. If this is not a moon or no parent planet exists, returns null.
     *
     * @return PlanetService|null
     */
    public function getParentPlanet(): PlanetService|null
    {
        // Only moons have parent planets
        if (!$this->isMoon()) {
            return null;
        }

        // Get the planet at the same coordinates
        $planetServiceFactory = resolve(PlanetServiceFactory::class);
        return $planetServiceFactory->makePlanetForCoordinate($this->getPlanetCoordinates());
    }

    /**
     * Returns true if this moon has a planet (possibly a destroyed one), false otherwise.
     *
     * @return bool
     */
    public function hasPlanet(): bool
    {
        return $this->getParentPlanet() !== null;
    }

    /**
     * Returns the planet of this moon (on the same coordinates), possibly a destroyed one. If no planet is found,
     * an exception is thrown.
     *
     * @return PlanetService
     */
    public function planet(): PlanetService
    {
        // The owner's own instance first, so changes to it are not made on a second copy.
        $planet = $this->getPlayer()?->planets->getPlanetByCoordinates($this->getPlanetCoordinates()) ?? $this->getParentPlanet();

        if ($planet === null) {
            throw new RuntimeException('No planet found for this moon.');
        }

        return $planet;
    }

    /**
     * Update this planet's buildings by checking the build queue.
     * This should happen on every users page load and every time the planet is touched.
     *
     * @param bool $save_planet
     *  Optional flag whether to save the planet in this method. This defaults to TRUE
     *  but can be set to FALSE when update happens in bulk and the caller method calls
     *  the save planet itself to prevent on unnecessary multiple updates.
     *
     * @throws Exception
     */
    public function updateBuildingQueue(bool $save_planet = true): void
    {
        // Skip building queue processing if player is in vacation mode
        $player = $this->getPlayer();
        if ($player === null) {
            throw new RuntimeException('Planet has no owner.');
        }

        if ($player->isInVacationMode()) {
            return;
        }

        $queue = resolve(BuildingQueueService::class);

        // Process finished buildings in a loop - next building may also be finished
        do {
            $build_queue = $queue->retrieveFinished($this->getPlanetId(), $this->getUpdateTime());
            $processed_any = false;

            foreach ($build_queue as $item) {
                // Calculate resources up to building completion with current production rates
                $this->updateResourcesUntil($item->time_end, false);

                // Update build queue record
                $item->processed = 1;
                $item->save();

                // Check if this is a downgrade
                $is_downgrade = $item->is_downgrade ?? false;

                // Update building level. If the object type is invalid (e.g. a research object somehow
                // ended up in the building queue due to a prior bug), skip it gracefully. The item is
                // already marked processed above, so it will not be retried on the next page load.
                try {
                    $this->setObjectLevel($item->object_id, $item->object_level_target, $save_planet);
                } catch (RuntimeException $e) {
                    Log::error('Building queue item skipped due to invalid object type.', [
                        'planet_id' => $this->getPlanetId(),
                        'object_id' => $item->object_id,
                        'object_level_target' => $item->object_level_target,
                        'error' => $e->getMessage(),
                    ]);
                }

                // Directives: a mission asks to tear a building down.
                if ($is_downgrade) {
                    resolve(DirectiveService::class)->recordEvent($this->player->getId(), 'teardown', ObjectService::getObjectById($item->object_id)->machine_name);
                }

                // Update production/storage stats for subsequent resource calculations. They go on from the last update,
                // which is the end of the building, or later when the planet was already further.
                $this->updateResourceProductionStatsAt($this->getLastUpdateTime());
                $this->updateResourceStorageStats(false);

                // Start next item in queue (if any). It is paid in the database, so what was produced until now has
                // to be there.
                $this->save();
                $queue->start($this, $item->time_end);

                $processed_any = true;

                // Break out of the foreach loop to re-retrieve finished buildings
                // This ensures we process buildings in the correct order and
                // handle cases where the next building also finished
                break;
            }
        } while ($processed_any);

        // If there were no finished queue items at all, we still check if we need to start the next one. That one
        // starts now, so not while the planet is brought to an earlier moment.
        if ($build_queue->isEmpty() && $this->updateTime === null) {
            $queue->start($this);
        }
    }

    /**
     * Complete finished lifeform building and research queue items and start the next ones. Must run inside the
     * planet lock held by update().
     *
     * Each finished item first completes the buildings that ended before it (updateBuildingsUntil()), so every order is
     * paid with the resources of its own time.
     *
     * @return void
     */
    public function updateLifeformQueues(): void
    {
        $player = $this->getPlayer();
        if ($player === null) {
            throw new RuntimeException('Planet has no owner.');
        }

        if ($player->isInVacationMode()) {
            return;
        }

        resolve(Lifeforms::class)->processQueues($this);
    }

    /**
     * Get planet ID.
     *
     * @return int
     */
    public function getPlanetId(): int
    {
        return $this->planet->id;
    }

    /**
     * Set the level of an object on this planet.
     *
     * @param int $object_id
     * @param int $level
     * @param bool $save_planet
     * @return void
     */
    public function setObjectLevel(int $object_id, int $level, bool $save_planet = true): void
    {
        $object = ObjectService::getObjectById($object_id);

        if ($object->type !== GameObjectType::Building && $object->type !== GameObjectType::Station) {
            throw new RuntimeException('setObjectLevel() can only be used for buildings and stations, not: ' . $object->machine_name);
        }

        $this->planet->{$object->machine_name} = $level;
        if ($save_planet) {
            $this->save();
        }
    }

    /**
     * The resource the Interstellar Anomaly Scanner of this planet converts into Lithium.
     *
     * @return ResourceType
     */
    public function getLithiumConversionResource(): ResourceType
    {
        return ResourceType::tryFrom((string)$this->planet->lithium_conversion_resource) ?? ResourceType::Metal;
    }

    /**
     * Whether this planet's scanner converts lifeform food (instead of metal, crystal or deuterium).
     *
     * @return bool
     */
    public function isLithiumConversionFood(): bool
    {
        return $this->planet->lithium_conversion_resource === self::LITHIUM_CONVERSION_FOOD;
    }

    /**
     * Let this planet's scanner convert lifeform food.
     *
     * @param int $percent Workload 0 to 10.
     * @param bool $active
     * @param bool $save_planet
     * @return void
     */
    public function setLithiumConversionFood(int $percent, bool $active, bool $save_planet = true): void
    {
        $this->planet->lithium_conversion_resource = self::LITHIUM_CONVERSION_FOOD;
        $this->planet->lithium_conversion_percent = max(0, min(self::LITHIUM_CONVERSION_MAX_PERCENT_STEP, $percent));
        $this->planet->lithium_conversion_active = $active;

        if ($save_planet) {
            $this->save();
        }
    }

    /**
     * The conversion workload of this planet: 0 to 10 (0% to 100% in 10% steps).
     *
     * @return int
     */
    public function getLithiumConversionPercent(): int
    {
        return (int)($this->planet->lithium_conversion_percent ?? 0);
    }

    /**
     * Whether the Lithium conversion of this planet is switched on.
     *
     * @return bool
     */
    public function isLithiumConversionActive(): bool
    {
        return (bool)$this->planet->lithium_conversion_active;
    }

    /**
     * Set the Lithium conversion of this planet.
     *
     * @param ResourceType $resource
     * @param int $percent Workload 0 to 10 (0% to 100% in 10% steps).
     * @param bool $active
     * @param bool $save_planet
     * @return void
     */
    public function setLithiumConversion(ResourceType $resource, int $percent, bool $active, bool $save_planet = true): void
    {
        $this->planet->lithium_conversion_resource = $resource->value;
        $this->planet->lithium_conversion_percent = max(0, min(self::LITHIUM_CONVERSION_MAX_PERCENT_STEP, $percent));
        $this->planet->lithium_conversion_active = $active;

        if ($save_planet) {
            $this->save();
        }
    }

    /**
     * Switch the Lithium conversion of this planet on or off, keeping resource and workload.
     *
     * @param bool $active
     * @param bool $save_planet
     * @return void
     */
    public function setLithiumConversionActive(bool $active, bool $save_planet = true): void
    {
        $this->planet->lithium_conversion_active = $active;

        if ($save_planet) {
            $this->save();
        }
    }

    /**
     * Fraction of a Lithium converted on this planet but not yet credited to the account.
     *
     * @return float
     */
    public function getLithiumConversionRemainder(): float
    {
        return (float)($this->planet->lithium_conversion_remainder ?? 0);
    }

    /**
     * @param float $remainder
     * @return void
     */
    public function setLithiumConversionRemainder(float $remainder): void
    {
        $this->planet->lithium_conversion_remainder = $remainder;
    }

    /**
     * Update this planet's shipyard and defenses.
     * This should happen on every users page load and every time the planet is touched.
     *
     * @param bool $save_planet
     *   Optional flag whether to save the planet in this method. This defaults to TRUE
     *   but can be set to FALSE when update happens in bulk and the caller method calls
     *   the save planet itself to prevent on unnecessary multiple updates.
     * @throws Exception
     */
    public function updateUnitQueue(bool $save_planet = true): void
    {
        // Skip unit queue processing if player is in vacation mode
        $player = $this->getPlayer();
        if ($player === null) {
            throw new RuntimeException('Planet has no owner.');
        }

        if ($player->isInVacationMode()) {
            return;
        }

        $queue = resolve(UnitQueueService::class);
        $unit_queue = $queue->retrieveBuilding($this->getPlanetId());

        // @TODO: add DB transaction wrapper
        foreach ($unit_queue as $item) {
            // Get object information.
            $object = ObjectService::getUnitObjectById($item->object_id);

            $now = (int)Date::now()->timestamp;

            // If time_end has fully elapsed, award all remaining units at once.
            // This handles cases where time was reduced (e.g. via DM halving/complete).
            if ($now >= $item->time_end) {
                $remaining = $item->object_amount - $item->object_amount_progress;
                if ($remaining > 0) {
                    $item->time_progress = $item->time_end;
                    $item->object_amount_progress = $item->object_amount;
                    $item->processed = 1;
                    $item->save();

                    $this->addUnit($object->machine_name, $remaining, $save_planet);
                }
                continue;
            }

            // Calculate if we can partially (or fully) complete this order
            // yet based on time per unit and amount of ordered units.
            $time_per_unit = ($item->time_end - $item->time_start) / $item->object_amount;

            // Get timestamp where a unit has been presented lastly.
            // @TODO: refactor this and abstract it as the UnitQueueService
            // uses the exact same logic for displaying purposes in the queue.
            $last_update = $item->time_progress;
            if ($last_update < $item->time_start) {
                $last_update = $item->time_start;
            }
            $last_update_diff = $now - $last_update;

            // If difference between last update and now is equal to or bigger
            // than the time per unit, give the unit and record progress.
            if ($last_update_diff >= $time_per_unit) {
                // Get exact amount of units to reward
                $unit_amount = (int)floor($last_update_diff / $time_per_unit);

                // Unit amount cannot be more than the order in total.
                if ($item->object_amount_progress + $unit_amount > $item->object_amount) {
                    $unit_amount = $item->object_amount - $item->object_amount_progress;
                }

                $new_time_progress = $last_update + ($time_per_unit * $unit_amount);

                // Update build record
                $item->time_progress = $new_time_progress;
                $item->object_amount_progress += $unit_amount;

                if ($item->object_amount_progress >= $item->object_amount) {
                    $item->processed = 1;
                }

                $item->save();

                // Update planet fleet amount
                $this->addUnit($object->machine_name, $unit_amount, $save_planet);
            }
        }
    }

    /**
     * Add a unit to this planet.
     *
     * @param string $machine_name
     * @param int $amount
     * @param bool $save_planet
     * @return void
     */
    public function addUnit(string $machine_name, int $amount, bool $save_planet = true): void
    {
        $object = ObjectService::getUnitObjectByMachineName($machine_name);
        $this->planet->{$object->machine_name} += $amount;

        if ($save_planet) {
            $this->save();
        }
    }

    /**
     * Add collection of units to this planet.
     *
     * @param UnitCollection $units
     * @param bool $save_planet
     * @return void
     */
    public function addUnits(UnitCollection $units, bool $save_planet = true): void
    {
        foreach ($units->units as $unit) {
            // Do not save the planet in this loop, but save it in the end if requested.
            $this->addUnit($unit->unitObject->machine_name, $unit->amount, false);
        }

        if ($save_planet) {
            $this->save();
        }
    }

    /**
     * Remove a single unit from this planet by machine name.
     * When $save_planet is true, uses atomic database operations to prevent race conditions.
     *
     * @param string $machine_name
     * @param int $amount
     * @param bool $save_planet
     * @return void
     */
    public function removeUnit(string $machine_name, int $amount, bool $save_planet = true): void
    {
        $object = ObjectService::getUnitObjectByMachineName($machine_name);

        if ($save_planet) {
            // Use atomic update to prevent race conditions
            $affected = Planet::where('id', $this->getPlanetId())
                ->where($object->machine_name, '>=', $amount)
                ->update([
                    $object->machine_name => DB::raw("{$object->machine_name} - {$amount}")
                ]);

            if ($affected === 0) {
                throw new RuntimeException('Planet does not have enough units.');
            }

            // Sync in-memory model
            $this->changeLoadedAmounts([$object->machine_name => -$amount]);
        } else {
            // In-memory update only, caller is responsible for atomicity and saving
            if ($this->planet->{$object->machine_name} < $amount) {
                throw new RuntimeException('Planet does not have enough units.');
            }

            $this->planet->{$object->machine_name} -= $amount;
        }
    }

    /**
     * Remove units from this planet by unit collection.
     * When $save_planet is true, uses atomic database operations to prevent race conditions.
     *
     * @param UnitCollection $units
     * @param bool $save_planet
     * @return void
     */
    public function removeUnits(UnitCollection $units, bool $save_planet): void
    {
        if ($save_planet) {
            // Use atomic removal for all units at once
            if (!$this->removeUnitsAtomic($units)) {
                throw new RuntimeException('Planet does not have enough units.');
            }
        } else {
            // In-memory update only, caller is responsible for atomicity and saving
            foreach ($units->units as $unit) {
                $this->removeUnit($unit->unitObject->machine_name, $unit->amount, false);
            }
        }
    }

    /**
     * Atomically deduct resources from planet using a single UPDATE query with WHERE conditions.
     * This prevents race conditions by ensuring the deduction only succeeds if sufficient resources exist.
     *
     * @param Resources $resources The resources to deduct.
     * @return bool True if deduction succeeded, false if insufficient resources or a cost below zero.
     */
    public function deductResourcesAtomic(Resources $resources): bool
    {
        if (min($resources->metal->get(), $resources->crystal->get(), $resources->deuterium->get()) < 0) {
            return false;
        }

        $metalCost = (int)$resources->metal->get();
        $crystalCost = (int)$resources->crystal->get();
        $deuteriumCost = (int)$resources->deuterium->get();

        // Build the update query with WHERE conditions to ensure atomicity
        $query = Planet::where('id', $this->getPlanetId());

        // Add WHERE conditions for each resource that needs to be deducted
        if ($metalCost > 0) {
            $query->where('metal', '>=', $metalCost);
        }
        if ($crystalCost > 0) {
            $query->where('crystal', '>=', $crystalCost);
        }
        if ($deuteriumCost > 0) {
            $query->where('deuterium', '>=', $deuteriumCost);
        }

        // Build the update array
        $updates = [];
        if ($metalCost > 0) {
            $updates['metal'] = DB::raw("metal - {$metalCost}");
        }
        if ($crystalCost > 0) {
            $updates['crystal'] = DB::raw("crystal - {$crystalCost}");
        }
        if ($deuteriumCost > 0) {
            $updates['deuterium'] = DB::raw("deuterium - {$deuteriumCost}");
        }

        // If no resources to deduct, return success
        if (empty($updates)) {
            return true;
        }

        // Execute atomic update - returns number of affected rows
        $affected = $query->update($updates);

        if ($affected > 0) {
            // Sync in-memory model with the deducted values
            $this->changeLoadedAmounts(['metal' => -$metalCost, 'crystal' => -$crystalCost, 'deuterium' => -$deuteriumCost]);
            return true;
        }

        return false;
    }

    /**
     * Atomically remove units from planet using a single UPDATE query with WHERE conditions.
     * This prevents race conditions by ensuring the removal only succeeds if sufficient units exist.
     *
     * @param UnitCollection $units The units to remove.
     * @return bool True if removal succeeded, false if insufficient units.
     */
    public function removeUnitsAtomic(UnitCollection $units): bool
    {
        if (empty($units->units)) {
            return true;
        }

        // Build the update query with WHERE conditions for all units
        $query = Planet::where('id', $this->getPlanetId());
        $updates = [];

        foreach ($units->units as $unit) {
            $machineName = $unit->unitObject->machine_name;
            $amount = $unit->amount;

            if ($amount > 0) {
                $query->where($machineName, '>=', $amount);
                $updates[$machineName] = DB::raw("{$machineName} - {$amount}");
            }
        }

        if (empty($updates)) {
            return true;
        }

        // Execute atomic update
        $affected = $query->update($updates);

        if ($affected > 0) {
            // Sync in-memory model
            foreach ($units->units as $unit) {
                $this->changeLoadedAmounts([$unit->unitObject->machine_name => -$unit->amount]);
            }
            return true;
        }

        return false;
    }

    /**
     * Atomically deduct both resources and units in a single transaction.
     * This is the primary method for fleet dispatch to prevent race conditions.
     *
     * @param Resources $resources The resources to deduct.
     * @param UnitCollection $units The units to remove.
     * @return bool True if both deductions succeeded, false otherwise (transaction rolled back).
     */
    public function deductResourcesAndUnitsAtomic(Resources $resources, UnitCollection $units): bool
    {
        return DB::transaction(function () use ($resources, $units) {
            // First deduct resources atomically
            if (!$this->deductResourcesAtomic($resources)) {
                return false;
            }

            // Then deduct units atomically
            if (!$this->removeUnitsAtomic($units)) {
                // This will trigger a rollback of the transaction including resources
                throw new RuntimeException('Insufficient units - rolling back transaction');
            }

            return true;
        });
    }

    /**
     * Update this planet's resource production stats.
     * This should happen on every users page load and every time the planet is touched.
     *
     * @param bool $save_planet
     *   Optional flag whether to save the planet in this method. This defaults to TRUE
     *   but can be set to FALSE when update happens in bulk and the caller method calls
     *   the save planet itself to prevent on unnecessary multiple updates.
     * @throws Exception
     */
    public function updateResourceProductionStats(bool $save_planet = true): void
    {
        // Destroyed planets produce nothing (including base income) until permanent purge, and neither do the planets
        // of a player in vacation mode, whatever their production settings say.
        if ($this->isDestroyed() || $this->getPlayer()?->isInVacationMode()) {
            $this->planet->metal_production = 0;
            $this->planet->crystal_production = 0;
            $this->planet->deuterium_production = 0;
            $this->planet->energy_used = 0;
            $this->planet->energy_max = 0;

            if ($save_planet) {
                $this->save();
            }

            return;
        }

        $production_total = $this->getPlanetBasicIncome();

        $energy_production_total = 0;
        $energy_consumption_total = 0;

        // Calculate energy production and consumption from the basic income.
        if ($production_total->energy->get() > 0) {
            $energy_production_total += $production_total->energy->get();
        } else {
            // Convert negative energy production to positive consumption.
            $energy_consumption_total += abs($production_total->energy->get());
        }

        // Calculate building energy consumption and adjust production by the energy consumption ratio
        $this->updateResourceProductionStatsInner($production_total, $energy_production_total, $energy_consumption_total);

        if ($save_planet) {
            $this->save();
        }
    }

    /**
     * Returns basic income (resources) information for this planet.
     *
     * @return Resources
     */
    public function getPlanetBasicIncome(): Resources
    {
        // Moons do not have mines and therefore also do not have basic income.
        if ($this->isMoon()) {
            return new Resources(0, 0, 0, 0);
        }

        // Players in vacation mode have zero basic income.
        $player = $this->getPlayer();
        if ($player === null) {
            throw new RuntimeException('Planet has no owner.');
        }

        if ($player->isInVacationMode()) {
            return new Resources(0, 0, 0, 0);
        }

        $universe_resource_multiplier = $this->settingsService->economySpeed();

        $baseIncome = new Resources(
            $this->settingsService->basicIncomeMetal() * $universe_resource_multiplier,
            $this->settingsService->basicIncomeCrystal() * $universe_resource_multiplier,
            $this->settingsService->basicIncomeDeuterium() * $universe_resource_multiplier,
            $this->settingsService->basicIncomeEnergy() * $universe_resource_multiplier
        );

        $baseIncome = $this->calculatePlanetBonuses($baseIncome);

        // Live OGame truncates basic income per resource (e.g. 30 * 1.35 = 40.5 -> 40 at position 8).
        foreach (['metal', 'crystal', 'deuterium', 'energy'] as $resource) {
            $baseIncome->{$resource}->set(floor($baseIncome->{$resource}->get()));
        }

        return $baseIncome;
    }

    /**
     * Calculate the planet bonuses.
     *
     * @param Resources $baseIncome
     * @return Resources
     */
    public function calculatePlanetBonuses(Resources $baseIncome): Resources
    {
        // Calculate the planet position production bonuses.
        $baseIncome = $this->calculatePlanetProductionBonuses($baseIncome);
        return $baseIncome;
    }

    /**
     * Calculate the planet position production bonuses.
     *
     * @param Resources $baseIncome
     * @return Resources
     */
    public function calculatePlanetProductionBonuses(Resources $baseIncome): Resources
    {
        $position = $this->planet->planet;

        $bonus = $this->getProductionForPositionBonuses($position);

        $metalMultiplier = $bonus['metal'];
        $crystalMultiplier = $bonus['crystal'];
        $deuteriumMultiplier = $bonus['deuterium'];

        // Apply multipliers to the base income
        $baseIncome->metal->set($baseIncome->metal->get() * $metalMultiplier);
        $baseIncome->crystal->set($baseIncome->crystal->get() * $crystalMultiplier);
        $baseIncome->deuterium->set($baseIncome->deuterium->get() * $deuteriumMultiplier);

        return $baseIncome;
    }

    /**
     * Retrieves production bonuses for a given position.
     *
     * @param int $position
     * @return array{metal: float, crystal: float, deuterium: float}
     */
    public function getProductionForPositionBonuses(int $position): array
    {
        // Define production bonuses by position
        $productionBonuses = [
            1 => ['metal' => 1, 'crystal' => 1.4, 'deuterium' => 1],
            2 => ['metal' => 1, 'crystal' => 1.3, 'deuterium' => 1],
            3 => ['metal' => 1, 'crystal' => 1.2, 'deuterium' => 1],
            6 => ['metal' => 1.17, 'crystal' => 1, 'deuterium' => 1],
            7 => ['metal' => 1.23, 'crystal' => 1, 'deuterium' => 1],
            8 => ['metal' => 1.35, 'crystal' => 1, 'deuterium' => 1],
            9 => ['metal' => 1.23, 'crystal' => 1, 'deuterium' => 1],
            10 => ['metal' => 1.17, 'crystal' => 1, 'deuterium' => 1],
        ];

        // Return bonuses or default values
        return $productionBonuses[$position] ?? ['metal' => 1, 'crystal' => 1, 'deuterium' => 1];
    }

    /**
     * Update the planets resource production stats inner logic.
     *
     * @param Resources $production_total
     * @param int|float $energy_production_total
     * @param int|float $energy_consumption_total
     * @param bool $save_planet
     * @return void
     * @throws Exception
     */
    private function updateResourceProductionStatsInner(Resources $production_total, int|float $energy_production_total, int|float $energy_consumption_total, bool $save_planet = true): void
    {
        // Positive resource production of all objects (scaled by the production factor below) and
        // negative production (the fusion reactor's deuterium burn, not scaled by the factor).
        $positive_production = new Resources();
        $negative_production = new Resources();

        // Floored energy sources (solar plant, fusion reactor, satellites) and the energy multiplier.
        $energy_sources = 0;
        $fusion_energy_source = 0;
        $fusion_deuterium_burn = 0;
        $energy_multiplier = 1;

        foreach (ObjectService::getGameObjectsWithProduction() as $object) {
            // Calculate at a production factor of 100%; the factor is applied once it is known.
            $productionIndex = $this->getObjectProductionIndex($object, 0, true);
            $object_total = $productionIndex->total;

            $energy = $productionIndex->mine->energy->get();
            if ($energy > 0) {
                $energy_sources += $energy;
                $energy_multiplier = $object->production->getEnergyMultiplier();
            } elseif ($energy < 0) {
                $energy_consumption_total += abs($energy);
            }

            if ($object->machine_name === 'fusion_plant') {
                $fusion_energy_source = max(0, $energy);
                $fusion_deuterium_burn = abs(min(0, $object_total->deuterium->get()));
            }

            foreach (['metal', 'crystal', 'deuterium'] as $resource) {
                $value = $object_total->{$resource}->get();
                if ($value > 0) {
                    $positive_production->{$resource}->add(new Resource($value));
                } elseif ($value < 0) {
                    $negative_production->{$resource}->add(new Resource($value));
                }
            }
        }

        // Add crawler energy consumption (only once, not per mine)
        // Crawlers are special: their production bonus is calculated per mine,
        // but their energy consumption should only be counted once per planet
        $crawlerEnergy = $this->getCrawlerEnergyConsumption();
        if ($crawlerEnergy < 0) {
            $energy_consumption_total += abs($crawlerEnergy);
        }

        // Lifeform buildings of the active species use energy per level, and the Disruption Chamber cuts the
        // planet's whole consumption (mines, crawlers, lifeform buildings). The total is kept exact; live OGame
        // shows it floored. Confidence: live (Rock'tal; reproduces the Empire view's consumption).
        $lifeforms = app(Lifeforms::class);
        $energy_consumption_total += $lifeforms->getPlanetBuildingEnergyConsumption($this);
        $energy_consumption_total *= 1 - $lifeforms->getEnergyConsumptionReduction($this);

        // If the fusion reactor burns more deuterium than the planet produces and there is no deuterium in
        // storage, the reactor produces no energy.
        // Compared against the net deuterium production (burn included), as before.
        $consumption_higher_than_production = $fusion_deuterium_burn > $production_total->deuterium->get() + $positive_production->deuterium->get() + $negative_production->deuterium->get();
        if ($fusion_deuterium_burn > 0 && $consumption_higher_than_production && $this->planet->deuterium == 0) {
            $energy_sources -= $fusion_energy_source;
        }

        // Live OGame: energy production = floor(sum of floored sources * total multiplier).
        $energy_production_total += floor($energy_sources * $energy_multiplier);

        $this->planet->energy_used = (float)$energy_consumption_total;
        $this->planet->energy_max  = (int) $energy_production_total;

        // The production factor applies to mine production only; basic income and the fusion
        // reactor's deuterium burn are not affected.
        $positive_production->multiply($this->getResourceProductionFactorExact());
        $production_total->add($positive_production);
        $production_total->add($negative_production);

        // Write the exact per-hour values to the planet; displays floor them.
        $this->planet->metal_production     = $production_total->metal->get();
        $this->planet->crystal_production   = $production_total->crystal->get();
        $this->planet->deuterium_production = $production_total->deuterium->get();
    }

    /**
     * Calculates the ProductionIndex for a building on this planet.
     *
     * @param GameObject $object
     *  The building object to calculate for
     *
     * @param int $object_level
     *  The building level
     *
     * @param bool $force_factor
     *  Optional parameter to force production factor to 100%
     *
     * @return ProductionIndex
     */
    public function getObjectProductionIndex(GameObject $object, int $object_level = 0, bool $force_factor = false): ProductionIndex
    {
        // Set default to 1, only override
        // when the building level is not set (which means current output is
        // asked for).
        $resource_production_factor = 1;
        if (!$force_factor) {
            $resource_production_factor = $this->getResourceProductionFactorExact();
        }

        if ($object_level === 0) {
            if ($object->type === GameObjectType::Ship || $object->type == GameObjectType::Defense) {
                $object_level = $this->getObjectAmount($object->machine_name);
            } else {
                $object_level = $this->getObjectLevel($object->machine_name);
            }
        }

        $building_percentage = $this->getBuildingPercent($object->machine_name) / 10;

        $object->production->planetService = $this;
        $object->production->playerService = $this->player;
        $object->production->characterClassService = app(CharacterClassService::class);
        $object->production->universe_speed = $this->settingsService->economySpeed();

        return $object->production->calculate($object_level, $building_percentage, $resource_production_factor);
    }

    /**
     * Gets the production value of a building on this planet.
     *
     * @param string $machine_name
     *  The machine name of the building to calculate the production for.
     *
     * @param int|null $object_level
     *  Optional parameter to calculate the production for a specific level/amount
     *  of a game object. Defaults to the current level/amount.
     *
     * @param bool $force_factor
     * Optional parameter use to force/simulate the production at 100%
     *
     * @return Resources
     * @throws Exception
     */
    public function getObjectProduction(string $machine_name, int|null $object_level = null, bool $force_factor = false): Resources
    {
        $gameObject = ObjectService::getGameObjectsWithProductionByMachineName($machine_name);

        $object_level = $object_level ?? 0;

        $productionIndex = $this->getObjectProductionIndex($gameObject, $object_level, $force_factor);

        // Displayed values are truncated, as live OGame shows them. Energy sources are
        // floor(floored source * multiplier); consumption is already a whole number.
        foreach (['metal', 'crystal', 'deuterium', 'energy'] as $resource) {
            $value = $productionIndex->total->{$resource}->get();
            $productionIndex->total->{$resource}->set($value < 0 ? ceil($value) : floor($value));
        }

        return $productionIndex->total;
    }

    /**
     * Get crawler energy consumption for this planet.
     * This is separate from building production to avoid counting crawler energy multiple times.
     *
     * @return int Negative value representing energy consumption
     */
    private function getCrawlerEnergyConsumption(): int
    {
        // Get metal mine object (we only need one to access the production calculator)
        $metalMine = ObjectService::getGameObjectsWithProductionByMachineName('metal_mine');

        // Set up the production calculator with planet context
        $metalMine->production->planetService = $this;
        $metalMine->production->playerService = $this->player;
        $metalMine->production->characterClassService = app(CharacterClassService::class);
        $metalMine->production->universe_speed = $this->settingsService->economySpeed();

        return $metalMine->production->getCrawlerEnergyConsumption();
    }

    /**
     * Returns the exact resource production factor: min(1, energy production / energy consumption).
     *
     * Live OGame uses the exact ratio, not a whole percent.
     *
     * @return float
     *  The production factor between 0 and 1.
     */
    public function getResourceProductionFactorExact(): float
    {
        // The exact (unfloored) consumption, as live OGame uses it for the factor.
        $consumption = (float)$this->planet->energy_used;

        // if no consumption, then there should be no impact to production factor
        if ($consumption <= 0) {
            return 1.0;
        }

        $production = $this->energyProduction()->get();
        if ($production <= 0) {
            return 0.0;
        }

        return min(1.0, $production / $consumption);
    }

    /**
     * Returns the resource production factor as a whole percentage for display (rounded down).
     *
     * @return int
     *  The production factor expressed as a percentage (min 0, max 100).
     */
    public function getResourceProductionFactor(): int
    {
        return (int)floor($this->getResourceProductionFactorExact() * 100);
    }

    /**
     * Get planet energy production.
     *
     * @return Resource
     */
    public function energyProduction(): Resource
    {
        $energy_production = $this->planet->energy_max;

        if (empty($energy_production)) {
            $energy_production = 0;
        }

        return new Resource((float)$energy_production);
    }

    /**
     * Get planet energy consumption exactly (fractional with a lifeform consumption reduction).
     *
     * @return float
     */
    public function energyConsumptionExact(): float
    {
        return (float)$this->planet->energy_used;
    }

    /**
     * Get planet energy consumption, floored as live OGame shows it.
     *
     * @return Resource
     */
    public function energyConsumption(): Resource
    {
        // Stored exactly (a lifeform consumption reduction makes it fractional); live OGame shows it floored.
        $energy_consumption = floor((float)$this->planet->energy_used + self::ENERGY_EPSILON);

        return new Resource($energy_consumption);
    }

    /**
     * Get building production percentage.
     *
     * @param string $machine_name
     * @return int
     * @throws Exception
     */
    public function getBuildingPercent(string $machine_name): int
    {
        $building = ObjectService::getObjectByMachineName($machine_name);

        // Sanity check: model property exists.
        return $this->planet->{$building->machine_name . '_percent'} ?? 0;
    }

    /**
     * Get is the current planet is building something or not.
     *
     * @return bool
     * @throws Exception
     */
    public function isBuilding(): bool
    {
        $queue = resolve(BuildingQueueService::class);
        $build_queue = $queue->retrieveQueue($this)->queue;

        return count($build_queue) > 0;
    }

    /**
     * Check if the planet is currently downgrading a building.
     *
     * @return bool
     */
    public function isDowngrading(): bool
    {
        $queue = resolve(BuildingQueueService::class);
        $build_queue = $queue->retrieveQueue($this);
        $currently_building = $build_queue->getCurrentlyBuildingFromQueue();

        if ($currently_building !== null) {
            return $currently_building->is_downgrade;
        }

        return false;
    }

    /**
     * Get is the current planet building the object or not
     *
     * @return bool
     */
    public function isBuildingObject(string $machine_name, int|null $level = null): bool
    {
        $object = ObjectService::getObjectByMachineName($machine_name);

        // Check only building queue objects
        if ($object->type !== GameObjectType::Building && $object->type !== GameObjectType::Station) {
            return false;
        }

        $build_queue = resolve(BuildingQueueService::class);
        return $build_queue->objectInBuildingQueue($this, $machine_name, $level);
    }

    /**
     * Get building count from planet (number of fields used by buildings)
     *
     * @return int
     */
    public function getBuildingCount(): int
    {
        $count = 0;
        $objects = [...ObjectService::getBuildingObjects(), ...ObjectService::getStationObjects()];
        foreach ($objects as $object) {
            // Only count buildings that consume planet fields
            if ($object->consumesPlanetField && $this->planet->{$object->machine_name} > 0) {
                $count += $this->planet->{$object->machine_name};
            }
        }

        return $count;
    }

    /**
     * Get planet average temperature.
     *
     * @return int
     */
    public function getPlanetTempAvg(): int
    {
        return (int)round(($this->getPlanetTempMin() + $this->getPlanetTempMax()) / 2);
    }

    /**
     * Get planet minimum temperature.
     *
     * @return int
     */
    public function getPlanetTempMin(): int
    {
        if (!empty($this->planet->temp_min)) {
            return $this->planet->temp_min;
        }

        return 0;
    }

    /**
     * Get planet maximum temperature.
     *
     * @return int
     */
    public function getPlanetTempMax(): int
    {
        if (!empty($this->planet->temp_max)) {
            return $this->planet->temp_max;
        }

        return 0;
    }

    /**
     * Update this planet's resource storage stats.
     * This should happen on every users page load and every time the planet is touched.
     *
     * @param bool $save_planet
     *  Optional flag whether to save the planet in this method. This defaults to TRUE.
     * @throws Exception
     */
    public function updateResourceStorageStats(bool $save_planet = true): void
    {
        $storage_sum = new Resources(0, 0, 0, 0);
        foreach (ObjectService::getBuildingObjectsWithStorage() as $building) {
            // Retrieve all buildings that have production values.
            $storage = $this->getBuildingMaxStorage($building->machine_name);

            // Combine values to one resource object so we have the total storage.
            $storage_sum->add($storage);
        }

        // Alliance class Traders: +10% storage capacity on planets and moons (rounding unverified: floored).
        $player = $this->getPlayer();
        $storage_multiplier = $player !== null ? app(AllianceClassService::class)->getStorageMultiplier($player->getUser()) : 1.0;

        // Write values to planet
        $this->planet->metal_max = floor($storage_sum->metal->get() * $storage_multiplier);
        $this->planet->crystal_max = floor($storage_sum->crystal->get() * $storage_multiplier);
        $this->planet->deuterium_max = floor($storage_sum->deuterium->get() * $storage_multiplier);
        if ($save_planet) {
            $this->save();
        }
    }

    /**
     * Gets the max storage value for resources of a building on this planet.
     *
     * @param string $machine_name
     * @param int|bool $object_level
     * Optional parameter to calculate the storage for a specific level
     *
     * @return Resources
     * @throws Exception
     */
    public function getBuildingMaxStorage(string $machine_name, int|bool $object_level = false): Resources
    {
        $building = ObjectService::getBuildingObjectByMachineName($machine_name);

        // NOTE: $object_level is used by eval() function in the formula.
        if (!$object_level) {
            $object_level = $this->getObjectLevel($machine_name);
        }

        $storage_metal = eval($building->storage->metal);
        $storage_crystal = eval($building->storage->crystal);
        $storage_deuterium = eval($building->storage->deuterium);

        return new Resources($storage_metal, $storage_crystal, $storage_deuterium, 0);
    }

    /**
     * Calculate and return planet score based on levels of buildings and amount of units.
     *
     * @return int
     * @throws Exception
     */
    public function getPlanetScore(): int
    {
        // For every object in the game, calculate the score based on how much resources it costs to build it.
        // For buildings with levels it is the sum of resources needed for all levels up to the current level.
        // For units, it is the sum of resources needed to build the full sum of all units.
        // The score is the sum of all these values.
        $resources_spent = new Resources(0, 0, 0, 0);

        // Create object array
        $building_objects = array_merge(ObjectService::getBuildingObjects(), ObjectService::getStationObjects());
        foreach ($building_objects as $object) {
            $level = $this->getObjectLevel($object->machine_name);
            if ($level > 0) {
                $cumulative_cost = ObjectService::getObjectCumulativeCost($object->machine_name, $level);
                $resources_spent->add($cumulative_cost);
            }
        }
        $unit_objects = array_merge(ObjectService::getShipObjects(), ObjectService::getDefenseObjects());
        foreach ($unit_objects as $object) {
            $raw_price = ObjectService::getObjectRawPrice($object->machine_name);
            // Multiply raw_price by the amount of units.
            $resources_spent->add($raw_price->multiply($this->getObjectAmount($object->machine_name)));
        }

        // Divide the score by 1000 to get the amount of points. Floor the result.
        $resources_sum = $resources_spent->sum();
        return (int)floor($resources_sum / 1000);
    }

    /**
     * Get the amount of a specific unit object on this planet. E.g. ships or defense.
     *
     * @param string $machine_name
     * The machine name of the unit object.
     *
     * @return int
     */
    public function getObjectAmount(string $machine_name): int
    {
        $object = ObjectService::getUnitObjectByMachineName($machine_name);

        if (!empty($this->planet->{$object->machine_name})) {
            return $this->planet->{$object->machine_name};
        }

        return 0;
    }

    /**
     * Calculate and return economy planet score based on levels of buildings and amount of units.
     *
     * @return int
     * @throws Exception
     */
    public function getPlanetScoreEconomy(): int
    {
        // Economy score includes:
        // 100% buildings/facilities
        // 100% defense
        // 50% civil ships
        // 50% phalanx and jump gate

        // For every object in the game, calculate the score based on how much resources it costs to build it.
        // For buildings with levels it is the sum of resources needed for all levels up to the current level.
        // For units, it is the sum of resources needed to build the full sum of all units.
        // The score is the sum of all these values.
        $resources_spent = 0;

        // Buildings (100%)
        $building_objects = [ ...ObjectService::getBuildingObjects(), ...ObjectService::getStationObjects() ];
        foreach ($building_objects as $object) {
            $level = $this->getObjectLevel($object->machine_name);
            if ($level > 0) {
                $cumulative_cost = ObjectService::getObjectCumulativeCost($object->machine_name, $level);
                $resources_spent += $cumulative_cost->sum();
            }
        }

        // Defense (100%)
        $defense_objects = ObjectService::getDefenseObjects();
        foreach ($defense_objects as $object) {
            $raw_price = ObjectService::getObjectRawPrice($object->machine_name);
            $resources_spent += $raw_price->multiply($this->getObjectAmount($object->machine_name))->sum();
        }

        // Civil ships (50%)
        $civil_ships = ObjectService::getCivilShipObjects();
        foreach ($civil_ships as $object) {
            $raw_price = ObjectService::getObjectRawPrice($object->machine_name);
            $resources_spent += $raw_price->multiply($this->getObjectAmount($object->machine_name))->sum() * 0.5;
        }

        // TODO: add phalanx and jump gate (50%) when moon is implemented.

        // Divide the score by 1000 to get the amount of points. Floor the result.
        return (int)floor($resources_spent / 1000);
    }

    /**
     * Calculate planet military points.
     *
     * @return int
     * @throws Exception
     */
    public function getPlanetMilitaryScore(): int
    {
        // Military score includes:
        // 100% defense
        // 100% military ships
        // 50% civil ships
        // 50% phalanx and jump gate

        // For every object in the game, calculate the score based on how much resources it costs to build it.
        // For buildings with levels it is the sum of resources needed for all levels up to the current level.
        // For units, it is the sum of resources needed to build the full sum of all units.
        // The score is the sum of all these values.
        $resources_spent = 0;

        // Defense (100%)
        $defense_objects = ObjectService::getDefenseObjects();
        foreach ($defense_objects as $object) {
            $raw_price = ObjectService::getObjectRawPrice($object->machine_name);
            // Multiply raw_price by the amount of units.
            $resources_spent += $raw_price->multiply($this->getObjectAmount($object->machine_name))->sum();
        }

        // Military ships (100%)
        $military_ships = ObjectService::getMilitaryShipObjects();
        foreach ($military_ships as $object) {
            $raw_price = ObjectService::getObjectRawPrice($object->machine_name);
            $resources_spent += $raw_price->multiply($this->getObjectAmount($object->machine_name))->sum();
        }

        // Civil ships (50%)
        $civil_ships = ObjectService::getCivilShipObjects();
        foreach ($civil_ships as $object) {
            $raw_price = ObjectService::getObjectRawPrice($object->machine_name);
            $resources_spent += $raw_price->multiply($this->getObjectAmount($object->machine_name))->sum() * 0.5;
        }

        // TODO: add phalanx and jump gate (50%) when moon is implemented.

        // Divide the score by 1000 to get the amount of points. Floor the result.
        return (int)floor($resources_spent / 1000);
    }
}
