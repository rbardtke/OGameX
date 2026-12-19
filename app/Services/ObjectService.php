<?php

namespace OGame\Services;

use Closure;
use Exception;
use Illuminate\Contracts\Translation\Translator;
use OGame\Contracts\Lifeforms;
use OGame\Contracts\Orion;
use OGame\GameObjects\BuildingObjects;
use OGame\GameObjects\CivilShipObjects;
use OGame\GameObjects\DefenseObjects;
use OGame\GameObjects\MilitaryShipObjects;
use OGame\GameObjects\Models\Abstracts\GameObject;
use OGame\GameObjects\Models\Abstracts\LifeformObject;
use OGame\GameObjects\Models\BuildingObject;
use OGame\GameObjects\Models\DefenseObject;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\GameObjects\Models\Fields\GameObjectPrice;
use OGame\GameObjects\Models\Fields\GameObjectRequirement;
use OGame\GameObjects\Models\LifeformBuildingObject;
use OGame\GameObjects\Models\LifeformResearchObject;
use OGame\GameObjects\Models\ResearchObject;
use OGame\GameObjects\Models\ShipObject;
use OGame\GameObjects\Models\StationObject;
use OGame\GameObjects\Models\UnitObject;
use OGame\GameObjects\ResearchObjects;
use OGame\GameObjects\StationObjects;
use OGame\Models\Resources;
use OGame\Models\UnitQueue;
use RuntimeException;

/**
 * Static class ObjectService.
 *
 * Contains static helper methods to retrieve information about game objects such as buildings, research,
 * ships, defense etc.
 *
 * @package OGame\Services
 */
class ObjectService
{
    /**
     * Lazily built prefix sums of per-level costs, per machine name. Index L holds the summed
     * metal/crystal/deuterium cost of levels 1..L. Prices are static game data, so this cache is safe to
     * keep for the lifetime of the process.
     *
     * @var array<string, array{price: GameObjectPrice, sums: array<int, array{float, float, float}>}>
     */
    private static array $cumulativeCostCache = [];

    /**
     * Extra game objects registered by modules (see registerObjects()), per registration key. Each entry is a list of
     * objects or a closure returning one, resolved lazily.
     *
     * @var array<string, (Closure(): array<GameObject>)|array<GameObject>>
     */
    private static array $objectProviders = [];

    /**
     * Keys of the registrations whose objects join the core object lists (see registerObjects()).
     *
     * @var array<string, true>
     */
    private static array $joinedKeys = [];

    /**
     * Registered objects by id and by machine name, per locale (titles are translated). Built once per process and
     * reset whenever objects are (re)registered.
     *
     * @var array<string, array{byId: array<int, GameObject>, byMachineName: array<string, GameObject>}>
     */
    private static array $registeredObjectCache = [];

    /**
     * Registered objects that join the core lists, per locale: in registration order, and their machine names by
     * registration key. Reset whenever objects are (re)registered.
     *
     * @var array<string, array{objects: array<int, GameObject>, keys: array<string, array<string, true>>}>
     */
    private static array $joinedObjectCache = [];

    /**
     * Object lists and lookup maps, built once per locale (key "<locale>|<list>"). The object definitions only read
     * translations, so a list stays valid until the locale changes or objects are (un)registered. Building them is
     * expensive (every object and its texts are created anew), and lookups run thousands of times per request.
     *
     * @var array<string, array<int|string, GameObject>>
     */
    private static array $listCache = [];

    /**
     * The translator, whose locale keys the caches (object texts are translated with it). Kept so lookups do not
     * resolve it from the container every time; forgotten with the registered objects (a new application).
     */
    private static Translator|null $translator = null;

    /**
     * The locale object texts are currently translated in.
     *
     * @return string
     */
    private static function locale(): string
    {
        self::$translator ??= app('translator');

        return self::$translator->getLocale();
    }

    /**
     * A cached object list for the current locale, built on first use.
     *
     * @template T of GameObject
     * @param string $name
     * @param Closure(): array<int|string, T> $build
     * @return array<int|string, T>
     */
    private static function cachedList(string $name, Closure $build): array
    {
        $key = self::locale() . '|' . $name;
        if (!isset(self::$listCache[$key])) {
            self::$listCache[$key] = $build();
        }

        /** @var array<int|string, T> */
        return self::$listCache[$key];
    }

    /**
     * Get all objects.
     *
     * @return array<GameObject>
     */
    public static function getObjects(): array
    {
        return array_values(self::cachedList('all', fn () => [...self::getBuildingObjects(), ...self::getStationObjects(),
            ...self::getResearchObjects(), ...self::getMilitaryShipObjects(), ...self::getCivilShipObjects(),
            ...self::getDefenseObjects()]));
    }

    /**
     * Register extra game objects, e.g. lifeform buildings and research from the Lifeform module.
     *
     * Pass a closure returning the objects (preferred: it is only called when the objects are first needed, after
     * the translator is available) or a list of objects. Registering again under the same key replaces the earlier
     * registration, so this is safe to call from a service provider's register() on every application boot.
     *
     * By default registered objects are deliberately not part of getObjects(), getObjectById() or
     * getObjectByMachineName(): the generic building/research code paths must not see them. They are found by the
     * lifeform getters and by the pricing helpers (getObjectRawPrice(), getObjectCumulativeCost()).
     *
     * With $joinCoreLists the objects instead join the core lists of their type (getBuildingObjects(),
     * getStationObjects(), getResearchObjects(), the ship and defense lists, getObjects()) and are found by
     * getObjectById() and getObjectByMachineName(), after the core objects: they are ordinary planet objects (their
     * levels are core planet columns) that count for points, fields and the build queue while they are registered,
     * and do not exist otherwise (e.g. the Orion module's Interstellar Anomaly Scanner and Control Centre).
     *
     * @param string $key
     * @param (Closure(): array<GameObject>)|array<GameObject> $objects
     * @param bool $joinCoreLists
     * @return void
     */
    public static function registerObjects(string $key, Closure|array $objects, bool $joinCoreLists = false): void
    {
        self::$objectProviders[$key] = $objects;
        if ($joinCoreLists) {
            self::$joinedKeys[$key] = true;
        } else {
            unset(self::$joinedKeys[$key]);
        }
        self::$registeredObjectCache = [];
        self::$joinedObjectCache = [];
        self::$listCache = [];
    }

    /**
     * Forget every registered object (tests: an application booted with a module disabled must not see the objects an
     * earlier application in the same process registered).
     *
     * @return void
     */
    public static function resetRegisteredObjects(): void
    {
        self::$objectProviders = [];
        self::$joinedKeys = [];
        self::$registeredObjectCache = [];
        self::$joinedObjectCache = [];
        self::$listCache = [];
        self::$translator = null;
    }

    /**
     * Whether an object of this machine name is registered under a key that joins the core lists (see
     * registerObjects()).
     *
     * @param string $key
     * @param string $machine_name
     * @return bool
     */
    public static function isJoinedObject(string $key, string $machine_name): bool
    {
        return isset(self::joinedObjects()['keys'][$key][$machine_name]);
    }

    /**
     * Registry of the registered objects that do not join the core lists, for the current locale. Empty when
     * nothing is registered.
     *
     * @return array{byId: array<int, GameObject>, byMachineName: array<string, GameObject>}
     */
    private static function registeredObjects(): array
    {
        if (self::$objectProviders === []) {
            return ['byId' => [], 'byMachineName' => []];
        }

        $locale = self::locale();
        if (!isset(self::$registeredObjectCache[$locale])) {
            $byId = [];
            $byMachineName = [];
            foreach (self::$objectProviders as $key => $provider) {
                if (isset(self::$joinedKeys[$key])) {
                    continue;
                }
                $objects = $provider instanceof Closure ? $provider() : $provider;
                foreach ($objects as $object) {
                    $byId[$object->id] = $object;
                    $byMachineName[$object->machine_name] = $object;
                }
            }
            ksort($byId);
            self::$registeredObjectCache[$locale] = ['byId' => $byId, 'byMachineName' => $byMachineName];
        }

        return self::$registeredObjectCache[$locale];
    }

    /**
     * The registered objects that join the core lists, for the current locale.
     *
     * @return array{objects: array<int, GameObject>, keys: array<string, array<string, true>>}
     */
    private static function joinedObjects(): array
    {
        if (self::$joinedKeys === []) {
            return ['objects' => [], 'keys' => []];
        }

        $locale = self::locale();
        if (!isset(self::$joinedObjectCache[$locale])) {
            $objects = [];
            $keys = [];
            foreach (self::$joinedKeys as $key => $true) {
                $provider = self::$objectProviders[$key];
                foreach ($provider instanceof Closure ? $provider() : $provider as $object) {
                    $objects[] = $object;
                    $keys[$key][$object->machine_name] = true;
                }
            }
            self::$joinedObjectCache[$locale] = ['objects' => $objects, 'keys' => $keys];
        }

        return self::$joinedObjectCache[$locale];
    }

    /**
     * The registered objects of a type that join the core lists.
     *
     * @template T of GameObject
     * @param GameObjectType $type
     * @param class-string<T> $class
     * @return array<T>
     */
    private static function joinedObjectsOfType(GameObjectType $type, string $class): array
    {
        if (self::$joinedKeys === []) {
            return [];
        }

        $objects = [];
        foreach (self::joinedObjects()['objects'] as $object) {
            if ($object->type === $type && $object instanceof $class) {
                $objects[] = $object;
            }
        }

        return $objects;
    }

    /**
     * Get all lifeform buildings (all four species), ordered by id. Empty when no lifeform objects are registered.
     *
     * @return array<LifeformBuildingObject>
     */
    public static function getLifeformBuildingObjects(): array
    {
        return array_values(array_filter(
            self::registeredObjects()['byId'],
            fn ($object) => $object->type === GameObjectType::LifeformBuilding && $object instanceof LifeformBuildingObject
        ));
    }

    /**
     * Get all lifeform research (all four species), ordered by id. Empty when no lifeform objects are registered.
     *
     * @return array<LifeformResearchObject>
     */
    public static function getLifeformResearchObjects(): array
    {
        return array_values(array_filter(
            self::registeredObjects()['byId'],
            fn ($object) => $object->type === GameObjectType::LifeformResearch && $object instanceof LifeformResearchObject
        ));
    }

    /**
     * Get a lifeform research by its id.
     *
     * @param int $object_id
     * @return LifeformResearchObject
     */
    public static function getLifeformResearchObjectById(int $object_id): LifeformResearchObject
    {
        $object = self::getLifeformObjectById($object_id);
        if (!$object instanceof LifeformResearchObject) {
            throw new RuntimeException('Lifeform research not found with ID: ' . $object_id);
        }

        return $object;
    }

    /**
     * Get a lifeform building or research by its id.
     *
     * @param int $object_id
     * @return LifeformObject
     */
    public static function getLifeformObjectById(int $object_id): LifeformObject
    {
        $object = self::registeredObjects()['byId'][$object_id] ?? null;
        if (!$object instanceof LifeformObject) {
            throw new RuntimeException('Lifeform object not found with ID: ' . $object_id);
        }

        return $object;
    }

    /**
     * Get a lifeform building by its id.
     *
     * @param int $object_id
     * @return LifeformBuildingObject
     */
    public static function getLifeformBuildingObjectById(int $object_id): LifeformBuildingObject
    {
        $object = self::getLifeformObjectById($object_id);
        if (!$object instanceof LifeformBuildingObject) {
            throw new RuntimeException('Lifeform building not found with ID: ' . $object_id);
        }

        return $object;
    }

    /**
     * Get a lifeform building or research by its machine name.
     *
     * @param string $machine_name
     * @return LifeformObject
     */
    public static function getLifeformObjectByMachineName(string $machine_name): LifeformObject
    {
        $object = self::registeredObjects()['byMachineName'][$machine_name] ?? null;
        if (!$object instanceof LifeformObject) {
            throw new RuntimeException('Lifeform object not found with machine name: ' . $machine_name);
        }

        return $object;
    }

    /**
     * Find a regular or registered (e.g. lifeform) object by machine name. Throws like getObjectByMachineName() when
     * the object is unknown, e.g. a lifeform object while no lifeform objects are registered.
     *
     * @param string $machine_name
     * @return GameObject
     */
    private static function getAnyObjectByMachineName(string $machine_name): GameObject
    {
        $registeredObject = self::registeredObjects()['byMachineName'][$machine_name] ?? null;
        if ($registeredObject !== null) {
            return $registeredObject;
        }

        return self::getObjectByMachineName($machine_name);
    }

    /**
     * Get all buildings.
     *
     * @return array<BuildingObject>
     */
    public static function getBuildingObjects(): array
    {
        return array_values(self::cachedList('building', fn () => [...BuildingObjects::get(), ...self::joinedObjectsOfType(GameObjectType::Building, BuildingObject::class)]));
    }

    /**
     * Get all buildings.
     *
     * @return array<StationObject>
     */
    public static function getStationObjects(): array
    {
        return array_values(self::cachedList('station', fn () => [...StationObjects::get(), ...self::joinedObjectsOfType(GameObjectType::Station, StationObject::class)]));
    }

    /**
     * Get all buildings.
     *
     * @return array<ResearchObject>
     */
    public static function getResearchObjects(): array
    {
        return array_values(self::cachedList('research', fn () => [...ResearchObjects::get(), ...self::joinedObjectsOfType(GameObjectType::Research, ResearchObject::class)]));
    }

    /**
     * Get all unit objects.
     *
     * @return array<UnitObject>
     */
    public static function getUnitObjects(): array
    {
        return [...self::getShipObjects(), ...self::getDefenseObjects()];
    }

    /**
     * Get all ship objects.
     *
     * @return array<ShipObject>
     */
    public static function getShipObjects(): array
    {
        return [...self::getMilitaryShipObjects(), ...self::getCivilShipObjects()];
    }

    /**
     * Get all defense objects.
     *
     * @return array<DefenseObject>
     */
    public static function getDefenseObjects(): array
    {
        return array_values(self::cachedList('defense', fn () => [...DefenseObjects::get(), ...self::joinedObjectsOfType(GameObjectType::Defense, DefenseObject::class)]));
    }

    /**
     * Get all military ship objects.
     *
     * @return array<ShipObject>
     */
    public static function getMilitaryShipObjects(): array
    {
        return array_values(self::cachedList('military', fn () => MilitaryShipObjects::get()));
    }

    /**
     * Get all civil ship objects.
     *
     * @return array<ShipObject>
     */
    public static function getCivilShipObjects(): array
    {
        return array_values(self::cachedList('civil', fn () => [...CivilShipObjects::get(), ...self::joinedObjectsOfType(GameObjectType::Ship, ShipObject::class)]));
    }

    /**
     * Get specific building.
     *
     * @param string $machine_name
     * @return BuildingObject
     */
    public static function getBuildingObjectByMachineName(string $machine_name): BuildingObject
    {
        // Loop through all buildings and return the one with the matching UID
        foreach (self::getBuildingObjects() as $building) {
            if ($building->machine_name === $machine_name) {
                return $building;
            }
        }

        throw new RuntimeException('Building not found');
    }

    /**
     * Get specific ship.
     *
     * @param string $machine_name
     * @return ShipObject
     */
    public static function getShipObjectByMachineName(string $machine_name): ShipObject
    {
        $shipObjects = self::getShipObjects();
        // Loop through all buildings and return the one with the matching UID
        foreach ($shipObjects as $ship) {
            if ($ship->machine_name === $machine_name) {
                return $ship;
            }
        }

        throw new RuntimeException('Ship object not found with machine name: ' . $machine_name);
    }

    /**
     * Whether a game object (core or joining the core lists) of this id exists.
     *
     * @param int $object_id
     * @return bool
     */
    public static function hasObjectId(int $object_id): bool
    {
        foreach (self::getObjects() as $object) {
            if ($object->id === $object_id) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get specific game object.
     *
     * @param int $object_id
     * @return GameObject
     */
    public static function getObjectById(int $object_id): GameObject
    {
        $byId = self::cachedList('byId', function () {
            $map = [];
            foreach (self::getObjects() as $object) {
                $map[$object->id] ??= $object;
            }
            return $map;
        });
        if (isset($byId[$object_id])) {
            return $byId[$object_id];
        }

        throw new RuntimeException('Game object not found with ID: ' . $object_id);
    }

    /**
     * Get specific game object.
     *
     * @param string $machine_name
     * @return GameObject
     */
    public static function getObjectByMachineName(string $machine_name): GameObject
    {
        $byMachineName = self::cachedList('byMachineName', function () {
            $map = [];
            foreach (self::getObjects() as $object) {
                $map[$object->machine_name] ??= $object;
            }
            return $map;
        });
        if (isset($byMachineName[$machine_name])) {
            return $byMachineName[$machine_name];
        }

        throw new RuntimeException('Game object not found with machine name: ' . $machine_name);
    }

    /**
     * Get specific research object.
     *
     * @param string $machine_name
     * @return ResearchObject
     */
    public static function getResearchObjectByMachineName(string $machine_name): ResearchObject
    {
        // Loop through all buildings and return the one with the matching UID
        $allObjects = self::getResearchObjects();
        foreach ($allObjects as $object) {
            if ($object->machine_name === $machine_name) {
                return $object;
            }
        }

        throw new RuntimeException('Research object not found with machine name: ' . $machine_name);
    }

    /**
     * Get specific research object.
     *
     * @param int $object_id
     * @return ResearchObject
     */
    public static function getResearchObjectById(int $object_id): ResearchObject
    {
        // Loop through all buildings and return the one with the matching UID
        $allObjects = self::getResearchObjects();
        foreach ($allObjects as $object) {
            if ($object->id === $object_id) {
                return $object;
            }
        }

        throw new RuntimeException('Unit object not found with object ID: ' . $object_id);
    }

    /**
     * Get specific unit object.
     *
     * @param int $object_id
     * @return UnitObject
     */
    public static function getUnitObjectById(int $object_id): UnitObject
    {
        $allObjects = self::getUnitObjects();
        foreach ($allObjects as $object) {
            if ($object->id === $object_id) {
                return $object;
            }
        }

        throw new RuntimeException('Unit object not found with object ID: ' . $object_id);
    }

    /**
     * Get specific unit object.
     *
     * @param string $machine_name
     * @return UnitObject
     */
    public static function getUnitObjectByMachineName(string $machine_name): UnitObject
    {
        $allObjects = self::getUnitObjects();

        // Loop through all buildings and return the one with the matching UID
        foreach ($allObjects as $object) {
            if ($object->machine_name === $machine_name) {
                return $object;
            }
        }

        throw new RuntimeException('Unit object not found with machine name: ' . $machine_name);
    }

    /**
     * Get all game objects that have production values.
     *
     * @return array<GameObject>
     */
    public static function getGameObjectsWithProduction(): array
    {
        return array_values(self::cachedList('withProduction', fn () => array_values(array_filter(
            self::getObjects(),
            fn ($object) => !empty($object->production)
        ))));
    }

    /**
     * Get all game objects that have production values.
     *
     * @param string $machine_name
     * @return GameObject
     */
    public static function getGameObjectsWithProductionByMachineName(string $machine_name): GameObject
    {
        foreach (self::getObjects() as $object) {
            if ($object->machine_name === $machine_name && !empty(($object->production))) {
                return $object;
            }
        }

        throw new RuntimeException('Game object not found with production value for machine name: ' . $machine_name);
    }

    /**
     * Get all buildings that have storage values.
     *
     * @return array<BuildingObject>
     */
    public static function getBuildingObjectsWithStorage(): array
    {
        $return = array();

        foreach (self::getBuildingObjects() as $value) {
            if (!empty(($value->storage))) {
                $return[] = $value;
            }
        }

        return $return;
    }

    /**
     * Check if object requirements are met (for building it).
     *
     * @param string $machine_name
     * @param PlanetService $planet
     * @return bool
     */
    public static function objectRequirementsMet(string $machine_name, PlanetService $planet): bool
    {
        $object = self::getObjectByMachineName($machine_name);
        if (!self::objectOrionConditionsMet($object, $planet)) {
            return false;
        }

        return count(self::filterCompletedRequirements($object->requirements, $planet)) === 0;
    }

    /**
     * Check if character class requirements are met for class-specific ships.
     *
     * @param string $machine_name
     * @param PlanetService $planet
     * @return bool
     */
    public static function objectCharacterClassMet(string $machine_name, PlanetService $planet): bool
    {
        $player = $planet->getPlayer();
        if ($player === null) {
            throw new Exception('Planet has no owner.');
        }

        $user = $player->getUser();
        $characterClassService = app(CharacterClassService::class);

        // Check reaper - only General class can build
        if ($machine_name === 'reaper') {
            return $characterClassService->isGeneral($user);
        }

        // Check pathfinder - only Discoverer class can build
        if ($machine_name === 'pathfinder') {
            return $characterClassService->isDiscoverer($user);
        }

        // Check crawler - only Collector class can build
        if ($machine_name === 'crawler') {
            return $characterClassService->isCollector($user);
        }

        // All other ships/units have no character class restrictions
        return true;
    }

    /**
     * Check if object requirements are met (for building it) with previous levels completed.
     *
     * @param string $machine_name
     * @param PlanetService $planet
     * @param int $target_level
     * @return bool
     */
    public static function objectRequirementsWithLevelsMet(string $machine_name, int $target_level, PlanetService $planet): bool
    {
        try {
            $object = self::getObjectByMachineName($machine_name);

            // Check that the object's previous level exists.
            if ($target_level) {
                if (!self::hasPreviousLevels($target_level, $object, $planet)) {
                    return false;
                }
            }
        } catch (Exception $e) {
            return false;
        }

        if (!self::objectOrionConditionsMet($object, $planet)) {
            return false;
        }

        return count(self::filterCompletedRequirements($object->requirements, $planet)) === 0;
    }

    /**
     * Check if object requirements are met (for building it) with existing and queued items.
     *
     * @param string $machine_name
     * @param PlanetService $planet
     * @param int $target_level
     * @return bool
     */
    public static function objectRequirementsMetWithQueue(string $machine_name, int $target_level, PlanetService $planet): bool
    {
        $object = self::getObjectByMachineName($machine_name);

        if (!self::objectOrionConditionsMet($object, $planet)) {
            return false;
        }

        // Check object's previous levels against queued objects
        if (!self::hasPreviousLevelsInQueue($target_level, $object, $planet)) {
            return false;
        }

        // Check object's requirements against built objects
        $missingRequirements = self::filterCompletedRequirements($object->requirements, $planet);

        if (count($missingRequirements) === 0) {
            return true;
        }

        // Check object's requirements against queued objects
        return count(self::filterQueuedRequirements($missingRequirements, $planet)) === 0;
    }

    /**
     * Registration key (registerObjects()) of the Orion module's Interstellar Anomaly Scanner.
     */
    public const string ORION_SCANNER_KEY = 'orion_scanner';

    /**
     * Registration key (registerObjects()) of the Orion module's Control Centre buildings.
     */
    public const string ORION_CONTROL_CENTRE_KEY = 'orion_control_centre';

    /**
     * Check if an object is part of Orion (the Interstellar Anomaly Scanner or a Control Centre building). False for
     * every object while the Orion module is disabled (its objects are not registered then).
     *
     * @param string $machine_name
     * @return bool
     */
    public static function isOrionObject(string $machine_name): bool
    {
        return self::isJoinedObject(self::ORION_SCANNER_KEY, $machine_name) || self::isControlCentreObject($machine_name);
    }

    /**
     * Check if an object is one of the Orion Control Centre buildings (ids 4001–4007): no "+5", no tear-down. False
     * for every object while the Orion module is disabled.
     *
     * @param string $machine_name
     * @return bool
     */
    public static function isControlCentreObject(string $machine_name): bool
    {
        return self::isJoinedObject(self::ORION_CONTROL_CENTRE_KEY, $machine_name);
    }

    /**
     * Check the Orion conditions of an object. Orion objects can only be built when Orion is enabled
     * in this universe, and each Control Centre building also needs a completed anomaly mission of
     * its unlock level. Objects that are not part of Orion always pass.
     *
     * @param GameObject $object
     * @param PlanetService $planet
     * @return bool
     */
    public static function objectOrionConditionsMet(GameObject $object, PlanetService $planet): bool
    {
        if (!self::isOrionObject($object->machine_name)) {
            return true;
        }

        return resolve(Orion::class)->objectConditionsMet($object, $planet);
    }

    /**
     * Check if building can be built on this planet type (planet or moon).
     *
     * @param string $machine_name
     * @param PlanetService $planet
     * @return bool
     */
    public static function objectValidPlanetType(string $machine_name, PlanetService $planet): bool
    {
        $object = self::getObjectByMachineName($machine_name);

        if (empty($object->valid_planet_types)) {
            return true;
        }

        return in_array($planet->getPlanetType(), $object->valid_planet_types);
    }

    /**
     * Calculates the max build amount of an object (unit) based on available
     * planet resources.
     *
     * @param string $machine_name
     * @param PlanetService $planet
     * @param bool $requirements_met
     * @return int
     * @throws Exception
     */
    public static function getObjectMaxBuildAmount(string $machine_name, PlanetService $planet, bool $requirements_met): int
    {
        // If requirements are false, the max build amount is 0
        if (!$requirements_met) {
            return 0;
        }

        // Objects only be able to be built once
        if ($machine_name === 'small_shield_dome' || $machine_name === 'large_shield_dome') {
            return $planet->getObjectAmount($machine_name) ? 0 : 1;
        }

        // Check missile silo capacity for IPM and ABM
        if ($machine_name === 'interplanetary_missile' || $machine_name === 'anti_ballistic_missile') {
            $silo_level = $planet->getObjectLevel('missile_silo');
            $total_capacity = $silo_level * 10; // Each silo level provides 10 slots

            // Calculate current silo usage from built missiles
            $current_ipm = $planet->getObjectAmount('interplanetary_missile');
            $current_abm = $planet->getObjectAmount('anti_ballistic_missile');

            // Get queued missiles from the unit queue
            $ipm_object_id = self::getObjectByMachineName('interplanetary_missile')->id;
            $abm_object_id = self::getObjectByMachineName('anti_ballistic_missile')->id;

            $queued_ipm = UnitQueue::where('planet_id', $planet->getPlanetId())
                ->where('object_id', $ipm_object_id)
                ->where('processed', 0)
                ->sum('object_amount');

            $queued_abm = UnitQueue::where('planet_id', $planet->getPlanetId())
                ->where('object_id', $abm_object_id)
                ->where('processed', 0)
                ->sum('object_amount');

            // Calculate total usage including queue
            $total_ipm = $current_ipm + $queued_ipm;
            $total_abm = $current_abm + $queued_abm;
            $used_capacity = ($total_ipm * 2) + $total_abm; // IPM = 2 slots, ABM = 1 slot

            $remaining_capacity = $total_capacity - $used_capacity;

            // Calculate max build amount based on silo capacity
            if ($machine_name === 'interplanetary_missile') {
                // IPM takes 2 slots, so divide remaining capacity by 2
                $max_from_silo = floor($remaining_capacity / 2);
            } else {
                // ABM takes 1 slot
                $max_from_silo = $remaining_capacity;
            }

            // Make sure we don't return negative numbers
            if ($max_from_silo <= 0) {
                return 0;
            }
        }
        $price = self::getObjectPrice($machine_name, $planet);

        // Calculate max build amount based on price
        $max_build_amount = [];
        if ($price->metal->get() > 0) {
            $max_build_amount[] = floor($planet->metal()->get() / $price->metal->get());
        }

        if ($price->crystal->get() > 0) {
            $max_build_amount[] = floor($planet->crystal()->get() / $price->crystal->get());
        }

        if ($price->deuterium->get() > 0) {
            $max_build_amount[] = floor($planet->deuterium()->get() / $price->deuterium->get());
        }

        if ($price->energy->get() > 0) {
            // Terraformer and Space Dock only require total energy production capacity.
            // All other objects (e.g. Graviton Technology) require free/net energy surplus.
            $energyAvailable = in_array($machine_name, ['terraformer', 'space_dock'])
                ? $planet->energyProduction()->get()
                : $planet->energy()->get();
            $max_build_amount[] = floor($energyAvailable / $price->energy->get());
        }

        // Add silo capacity limit to the array for missiles
        if (($machine_name === 'interplanetary_missile' || $machine_name === 'anti_ballistic_missile') && isset($max_from_silo)) {
            $max_build_amount[] = $max_from_silo;
        }

        // Get the lowest divided value which is the maximum amount of times this ship
        // can be built right now.
        if (count($max_build_amount) === 0) {
            return 0;
        }

        return (int)min($max_build_amount);
    }

    /**
     * Gets the cost of the next level of a building or research on this planet, or the price of one unit, as the
     * player pays it: lifeform cost discounts included (Mineral Research Centre on its planet's mines, Improved
     * Stellarator on plasma technology; see Lifeforms::getCostReduction()).
     *
     * @param string $machine_name
     * @param PlanetService $planet
     * @return Resources
     * @throws Exception
     */
    public static function getObjectPrice(string $machine_name, PlanetService $planet): Resources
    {
        $object = self::getObjectByMachineName($machine_name);

        $level = self::getNextLevel($object, $planet);
        if ($level === null) {
            return self::getObjectRawPrice($machine_name);
        }

        $reduction = resolve(Lifeforms::class)->getCostReduction($planet, $object->id);

        return $object->price->forLevel($level, $reduction);
    }

    /**
     * The cost of one given level of a building or research on a planet, with the lifeform cost discount.
     *
     * @throws Exception
     */
    public static function getObjectPriceForLevel(string $machine_name, PlanetService $planet, int $level): Resources
    {
        $object = self::getObjectByMachineName($machine_name);
        $reduction = resolve(Lifeforms::class)->getCostReduction($planet, $object->id);

        return $object->price->forLevel($level, $reduction);
    }

    /**
     * Gets the full cost of the next level of a building or research (or of one unit), without lifeform cost
     * discounts. Build and research times are derived from this price.
     *
     * @param string $machine_name
     * @param PlanetService $planet
     * @return Resources
     * @throws Exception
     */
    public static function getObjectFullPrice(string $machine_name, PlanetService $planet): Resources
    {
        $object = self::getObjectByMachineName($machine_name);

        $level = self::getNextLevel($object, $planet);
        if ($level === null) {
            return self::getObjectRawPrice($machine_name);
        }

        return self::getObjectRawPrice($machine_name, $level);
    }

    /**
     * Next level of a building, station (planet level) or research (player level); null for units.
     *
     * @param GameObject $object
     * @param PlanetService $planet
     * @return int|null
     * @throws Exception
     */
    private static function getNextLevel(GameObject $object, PlanetService $planet): int|null
    {
        if ($object->type === GameObjectType::Building || $object->type === GameObjectType::Station) {
            return $planet->getObjectLevel($object->machine_name) + 1;
        }

        if ($object->type === GameObjectType::Research) {
            $player = $planet->getPlayer();
            if ($player === null) {
                throw new Exception('Planet has no owner.');
            }

            return $player->getResearchLevel($object->machine_name) + 1;
        }

        return null;
    }

    /**
     * Gets the cost of downgrading a building on this planet by one level.
     *
     * @param string $machine_name
     * @param PlanetService $planet
     * @return Resources
     * @throws Exception
     */
    public static function getObjectDowngradePrice(string $machine_name, PlanetService $planet, int|null $target_level = null): Resources
    {
        $object = self::getObjectByMachineName($machine_name);

        // Only buildings and stations can be downgraded
        if ($object->type !== GameObjectType::Building && $object->type !== GameObjectType::Station) {
            return new Resources(0, 0, 0, 0);
        }

        $current_level = $planet->getObjectLevel($object->machine_name);

        // If target_level is provided, use it (for calculating downgrade price when upgrades are in queue)
        // Otherwise, use current_level
        $level_for_calculation = $target_level ?? $current_level;

        // Cannot downgrade if already at level 0
        if ($level_for_calculation <= 0) {
            return new Resources(0, 0, 0, 0);
        }

        // Get the construction cost for the level (cost to build from level-1 to level)
        // The downgrade cost equals the construction cost of the level
        $base_downgrade_cost = self::getObjectRawPrice($machine_name, $level_for_calculation);

        // Apply Ion technology bonus (each level reduces cost by 4%)
        $player = $planet->getPlayer();
        if ($player !== null) {
            $ion_technology_level = $player->getResearchLevel('ion_technology');
            $ion_bonus = $ion_technology_level * 0.04;

            // Apply bonus: reduce cost by ion_bonus percentage
            $final_cost = new Resources(
                max(0, floor($base_downgrade_cost->metal->get() * (1 - $ion_bonus))),
                max(0, floor($base_downgrade_cost->crystal->get() * (1 - $ion_bonus))),
                max(0, floor($base_downgrade_cost->deuterium->get() * (1 - $ion_bonus))),
                0 // Energy is not used for downgrade
            );

            return $final_cost;
        }

        // If no player, return base cost without bonus
        return new Resources(
            floor($base_downgrade_cost->metal->get()),
            floor($base_downgrade_cost->crystal->get()),
            floor($base_downgrade_cost->deuterium->get()),
            0 // Energy is not used for downgrade
        );
    }

    /**
     * Gets the cost of building a building of a certain level or a unit.
     *
     * @param string $machine_name
     * @param int $level
     * @return Resources
     */
    public static function getObjectRawPrice(string $machine_name, int $level = 0): Resources
    {
        try {
            $object = self::getAnyObjectByMachineName($machine_name);
        } catch (Exception $e) {
            return new Resources(0, 0, 0, 0);
        }

        // Price calculation for buildings, research and lifeform objects (price depends on level)
        if (self::isLeveledType($object->type)) {
            return $object->price->forLevel($level);
        }

        // Price calculation for fleet or defense (regular price per unit)
        $metal = $object->price->resources->metal->get();
        $crystal = $object->price->resources->crystal->get();
        $deuterium = $object->price->resources->deuterium->get();
        $energy = $object->price->resources->energy->get();

        return new Resources($metal, $crystal, $deuterium, $energy);
    }

    /**
     * Whether objects of this type have levels (price depends on the level) rather than unit amounts.
     *
     * @param GameObjectType $type
     * @return bool
     */
    private static function isLeveledType(GameObjectType $type): bool
    {
        return match ($type) {
            GameObjectType::Building, GameObjectType::Station, GameObjectType::Research,
            GameObjectType::LifeformBuilding, GameObjectType::LifeformResearch => true,
            GameObjectType::Ship, GameObjectType::Defense => false,
        };
    }

    /**
     * Gets the cumulative cost of all levels from 1 to the specified level for a building, research or lifeform
     * building/research (lifeform levels cost base * factor^(L-1) * L, see GameObjectPrice::forLevel()).
     *
     * This is the exact sum of what each level costs (GameObjectPrice::forLevel(), so per-level flooring and
     * Astrophysics' rounding to 100 are included). Prefix sums are built lazily per object and cached, so
     * repeated lookups (highscore, points) are O(1) after the first call.
     *
     * @param string $machine_name
     * @param int $level
     * @return Resources (with energy excluded)
     */
    public static function getObjectCumulativeCost(string $machine_name, int $level): Resources
    {
        if ($level <= 0) {
            return new Resources(0, 0, 0, 0);
        }

        if (!array_key_exists($machine_name, self::$cumulativeCostCache)) {
            try {
                $object = self::getAnyObjectByMachineName($machine_name);
            } catch (Exception $e) {
                return new Resources(0, 0, 0, 0);
            }

            if (!self::isLeveledType($object->type)) {
                return new Resources(0, 0, 0, 0);
            }

            self::$cumulativeCostCache[$machine_name] = [
                'price' => $object->price,
                'sums' => [[0.0, 0.0, 0.0]],
            ];
        }

        $price = self::$cumulativeCostCache[$machine_name]['price'];
        $sums = &self::$cumulativeCostCache[$machine_name]['sums'];
        for ($i = count($sums); $i <= $level; $i++) {
            $levelPrice = $price->forLevel($i);
            $previous = $sums[$i - 1];
            $sums[$i] = [
                $previous[0] + $levelPrice->metal->get(),
                $previous[1] + $levelPrice->crystal->get(),
                $previous[2] + $levelPrice->deuterium->get(),
            ];
        }

        [$metal, $crystal, $deuterium] = $sums[$level];

        return new Resources($metal, $crystal, $deuterium, 0);
    }

    /**
     * Filter out completed requirements.
     *
     * @param array<GameObjectRequirement> $requirements
     * @param PlanetService $planet
     * @return array<GameObjectRequirement>
     */
    private static function filterCompletedRequirements(array $requirements, PlanetService $planet): array
    {
        return array_filter($requirements, function ($requirement) use ($planet) {
            try {
                $object = self::getObjectByMachineName($requirement->object_machine_name);

                if ($object->type === GameObjectType::Research) {
                    $player = $planet->getPlayer();
                    if ($player === null) {
                        throw new Exception('Planet has no owner.');
                    }

                    // Check if requirements are met with existing technology.
                    if ($player->getResearchLevel($requirement->object_machine_name) < $requirement->level) {
                        return true;
                    }
                } else {
                    // Check if requirements are met with existing buildings.
                    if ($planet->getObjectLevel($requirement->object_machine_name) < $requirement->level) {
                        return true;
                    }
                }

                return false;
            } catch (Exception $e) {
                return true;
            }
        });
    }

    /**
     * Filter out queued requirements.
     *
     * @param array<GameObjectRequirement> $requirements
     * @param PlanetService $planet
     * @return array<GameObjectRequirement>
     */
    private static function filterQueuedRequirements(array $requirements, PlanetService $planet): array
    {
        return array_filter($requirements, function ($requirement) use ($planet) {
            try {
                $object = self::getObjectByMachineName($requirement->object_machine_name);

                // Skip the queue check for the research lab, as it must be present for research objects.
                if ($requirement->object_machine_name === 'research_lab') {
                    return ($planet->getObjectLevel('research_lab') !== $requirement->level);
                }

                if ($object->type === GameObjectType::Research) {
                    $player = $planet->getPlayer();
                    if ($player === null) {
                        throw new Exception('Planet has no owner.');
                    }

                    // Check if the requirements are met by the items in the research queue.
                    if (!$player->isResearchingTech($requirement->object_machine_name, $requirement->level)) {
                        return true;
                    }
                } else {
                    // Check if the requirements are met by the items in the building queue.
                    // The building queue is checked only for building queue objects, not for unit queue objects.
                    if (!$planet->isBuildingObject($requirement->object_machine_name, $requirement->level)) {
                        return true;
                    }
                }

                return false;
            } catch (Exception $e) {
                return true;
            }
        });
    }

    /**
     * Check if object previous level requirements are met (for building it).
     *
     * @param int $target_level
     * @param GameObject $object
     * @param PlanetService $planet
     * @return bool
     */
    private static function hasPreviousLevels(int $target_level, GameObject $object, PlanetService $planet): bool
    {
        $current_level = 0;

        if ($object->type === GameObjectType::Research) {
            $player = $planet->getPlayer();
            if ($player === null) {
                throw new Exception('Planet has no owner.');
            }

            $current_level = $player->getResearchLevel($object->machine_name);
        } else {
            $current_level = $planet->getObjectLevel($object->machine_name);
        }

        // Check if target level is current or next level
        if ($current_level === $target_level || $current_level + 1 === $target_level) {
            return true;
        }

        return false;
    }

    /**
     * Check if object previous level requirements are met (for building it).
     *
     * @param int $target_level
     * @param GameObject $object
     * @param PlanetService $planet
     * @return bool
     */
    private static function hasPreviousLevelsInQueue(int $target_level, GameObject $object, PlanetService $planet): bool
    {
        $player = $planet->getPlayer();
        if ($player === null) {
            throw new Exception('Planet has no owner.');
        }

        // Check prior levels from queues.
        if ($object->type === GameObjectType::Research) {
            $current_level = $player->getResearchLevel($object->machine_name);
        } else {
            $current_level = $planet->getObjectLevel($object->machine_name);
        }

        for ($i = $current_level + 1; $i < $target_level; $i++) {
            if (!$planet->isBuildingObject($object->machine_name, $i) && !$player->isResearchingTech($object->machine_name, $i)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get all requirements recursively for a game object.
     * Returns an array of [machine_name => minimum_level] for all prerequisites.
     *
     * @param string $machineName
     * @param array<string, int> $collected Already collected requirements (for recursion)
     * @return array<string, int>
     */
    public static function getRecursiveRequirements(string $machineName, array &$collected = []): array
    {
        try {
            $object = self::getObjectByMachineName($machineName);
        } catch (Exception $e) {
            return $collected;
        }

        foreach ($object->requirements as $requirement) {
            $reqName = $requirement->object_machine_name;
            $reqLevel = $requirement->level;

            if (!isset($collected[$reqName]) || $collected[$reqName] < $reqLevel) {
                $collected[$reqName] = $reqLevel;
            }

            self::getRecursiveRequirements($reqName, $collected);
        }

        return $collected;
    }

    /**
     * Check if a building can be downgraded (no other buildings/research require it at current level).
     *
     * @param string $machine_name
     * @param PlanetService $planet
     * @return bool
     */
    public static function canDowngradeBuilding(string $machine_name, PlanetService $planet): bool
    {
        try {
            $object = self::getObjectByMachineName($machine_name);

            // Only buildings and stations can be downgraded; Control Centre buildings cannot be torn down.
            if (($object->type !== GameObjectType::Building && $object->type !== GameObjectType::Station) || self::isControlCentreObject($machine_name)) {
                return false;
            }

            $current_level = $planet->getObjectLevel($machine_name);

            // Cannot downgrade if already at level 0
            if ($current_level <= 0) {
                return false;
            }

            // Special case: Terraformer cannot be downgraded once built
            if ($machine_name === 'terraformer') {
                return false;
            }

            // Special case: Missile Silo cannot be downgraded if it contains missiles
            if ($machine_name === 'missile_silo') {
                $ipm_count = $planet->getObjectAmount('interplanetary_missile');
                $abm_count = $planet->getObjectAmount('anti_ballistic_missile');

                if ($ipm_count > 0 || $abm_count > 0) {
                    return false; // Cannot downgrade silo while it contains missiles
                }
            }

            // Check all buildings, stations, and research objects for requirements
            $allObjects = [...self::getBuildingObjects(), ...self::getStationObjects(), ...self::getResearchObjects()];

            foreach ($allObjects as $checkObject) {
                // Skip checking requirements for the same object
                if ($checkObject->machine_name === $machine_name) {
                    continue;
                }

                // Check if this object has requirements
                if (empty($checkObject->requirements)) {
                    continue;
                }

                // Check each requirement
                foreach ($checkObject->requirements as $requirement) {
                    // If this requirement matches the building we want to downgrade
                    if ($requirement->object_machine_name === $machine_name) {
                        // Check if the requirement level matches or exceeds current level
                        if ($requirement->level >= $current_level) {
                            // Get the current level of the requiring object
                            $requiring_object_level = 0;
                            if ($checkObject->type === GameObjectType::Research) {
                                $player = $planet->getPlayer();
                                if ($player === null) {
                                    throw new Exception('Planet has no owner.');
                                }

                                $requiring_object_level = $player->getResearchLevel($checkObject->machine_name);
                            } else {
                                $requiring_object_level = $planet->getObjectLevel($checkObject->machine_name);
                            }

                            // If the requiring object exists at a level that needs this building at current level or higher
                            // Only block if the requiring object's level meets or exceeds the requirement level
                            if ($requiring_object_level >= $requirement->level) {
                                return false; // Cannot downgrade, dependency exists
                            }
                        }
                    }
                }
            }

            return true; // No dependencies found, can downgrade
        } catch (Exception $e) {
            return false; // On error, don't allow downgrade
        }
    }
}
