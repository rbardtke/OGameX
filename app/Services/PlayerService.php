<?php

namespace OGame\Services;

use Closure;
use Exception;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\DeadlockException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use OGame\Contracts\Lifeforms;
use OGame\Enums\LifeformSpecies;
use OGame\Enums\Officer;
use OGame\Factories\GameMissionFactory;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameObjects\Models\Calculations\CalculationType;
use OGame\Models\BuildingQueue;
use OGame\Models\FleetMission;
use OGame\Models\Highscore;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\PlanetMove;
use OGame\Models\ResearchQueue;
use OGame\Models\Resources;
use OGame\Models\UnitQueue;
use OGame\Models\User;
use OGame\Models\UserLifeformXp;
use OGame\Models\UserTech;
use RuntimeException;
use Throwable;

/**
 * Class PlayerService.
 *
 * Player object.
 *
 * @package OGame\Services
 */
class PlayerService
{
    /**
     * Additional expedition slots granted by the Admiral officer. Confidence: wiki.
     */
    public const ADMIRAL_EXPEDITION_SLOTS = 1;

    /**
     * Additional fleet slots granted by the Admiral officer ("Max. fleet slots +2").
     */
    public const ADMIRAL_FLEET_SLOTS = 2;

    /**
     * Additional fleet slots granted by the Commanding Staff (all five officers): "Max. fleet slots +1".
     */
    public const COMMANDING_STAFF_FLEET_SLOTS = 1;

    /**
     * Additional espionage levels granted by the Technocrat ("+2 espionage levels").
     */
    public const TECHNOCRAT_ESPIONAGE_LEVELS = 2;

    /**
     * Additional espionage levels granted by the Commanding Staff ("+1 espionage levels").
     */
    public const COMMANDING_STAFF_ESPIONAGE_LEVELS = 1;

    /**
     * The planet list object for this player.
     *
     * @var PlanetListService
     */
    public PlanetListService $planets;

    /**
     * The user object from the model of this player.
     *
     * @var User
     */
    private User $user;

    /**
     * Timestamp at which officers are evaluated; null means now.
     */
    private int|null $officerReferenceTime = null;

    /**
     * The user tech object from the model of this player.
     *
     * @var UserTech
     */
    private UserTech $user_tech;

    /**
     * Private local cached general score for this player.
     *
     * @var int|null
     */
    private int|null $cachedGeneralScore = null;

    /**
     * Lifeform XP levels of this player by species value, loaded lazily.
     *
     * @var array<int, int>|null
     */
    private array|null $lifeformXpLevels = null;

    /**
     * Empire-wide lifeform research weights of this player (research id => sum over planets of level * (1 + XP +
     * tech boost)), computed by LifeformService and cached here until a lifeform level, slot, species or XP changes.
     *
     * @var array<int, float>|null
     */
    private array|null $lifeformResearchWeights = null;

    /**
     * Officer expiry timestamps by column, with the stored value they were parsed from (see hasOfficer()).
     *
     * @var array<string, array{0: mixed, 1: int|null}>
     */
    private array $officerExpiryTimestamps = [];

    /**
     * Player constructor.
     *
     * @param int $player_id
     */
    public function __construct(int $player_id = 0)
    {
        // Load the player object if a positive player ID is given.
        if ($player_id !== 0) {
            $this->load($player_id);
        } else {
            // If no player ID is given then an actual player context will not be available.
            // This is expected for unittests, that's why we create a dummy user object here.
            $this->user = new User();
            $this->user->id = 0;
            $this->planets = resolve(PlanetListService::class, ['player' => $this]);
        }
    }

    /**
     * Checks if this object is equal to another object.
     *
     * @param PlayerService|null $other
     * @return bool
     */
    public function equals(PlayerService|null $other): bool
    {
        return $other !== null && $this->getId() === $other->getId();
    }

    /**
     * Load player object by user ID.
     *
     * @param int $id
     */
    public function load(int $id): void
    {
        // Fetch user from model
        $user = User::with('highscore')->where('id', $id)->first();
        if ($user === null) {
            throw new RuntimeException('User not found.');
        }

        $this->user = $user;
        $this->lifeformXpLevels = null;
        $this->lifeformResearchWeights = null;

        // Fetch user tech from model
        /** @var UserTech $tech */
        $tech = $this->user->tech()->first();
        if (!$tech) {
            $tech = new UserTech();
            $tech->user_id = $user->id;
            $tech->save();
        }
        $this->setUserTech($tech);

        // Fetch all planets of user
        $planet_list_service = resolve(PlanetListService::class, ['player' => $this]);
        $this->planets = $planet_list_service;
    }

    /**
     * Lifeform XP level of this player for a species (0 when never set).
     *
     * @param LifeformSpecies $species
     * @return int
     */
    public function getLifeformXpLevel(LifeformSpecies $species): int
    {
        if ($this->lifeformXpLevels === null) {
            $this->lifeformXpLevels = UserLifeformXp::where('user_id', $this->getId())
                ->pluck('level', 'species')
                ->map(fn ($level) => (int)$level)
                ->all();
        }

        return $this->lifeformXpLevels[$species->value] ?? 0;
    }

    /**
     * Store the lifeform XP level of this player for a species. Validation is done by LifeformService.
     *
     * @param LifeformSpecies $species
     * @param int $level
     * @return void
     */
    public function setLifeformXpLevel(LifeformSpecies $species, int $level): void
    {
        UserLifeformXp::updateOrCreate(
            ['user_id' => $this->getId(), 'species' => $species->value],
            ['level' => $level]
        );

        $this->getLifeformXpLevel($species);
        $this->lifeformXpLevels[$species->value] = $level;
        $this->forgetLifeformResearchWeights();
    }

    /**
     * Cached empire-wide lifeform research weights (see LifeformService::getResearchWeights()), or null when they
     * have to be computed.
     *
     * @return array<int, float>|null
     */
    public function getCachedLifeformResearchWeights(): array|null
    {
        return $this->lifeformResearchWeights;
    }

    /**
     * Cache the empire-wide lifeform research weights.
     *
     * @param array<int, float> $weights
     * @return void
     */
    public function cacheLifeformResearchWeights(array $weights): void
    {
        $this->lifeformResearchWeights = $weights;
    }

    /**
     * Drop the cached lifeform research weights. Called whenever a lifeform level, research slot pick, species or
     * XP of this player changes.
     *
     * @return void
     */
    public function forgetLifeformResearchWeights(): void
    {
        $this->lifeformResearchWeights = null;
    }

    /**
     * Checks is the supplied password is valid for this user. This method is used as
     * a security measure for critical operations like abandoning a planet.
     *
     * @param string $password
     * @return bool
     */
    public function isPasswordValid(string $password): bool
    {
        // Only compare: Auth::attempt() would log the player in again, which selects the homeworld.
        return Hash::check($password, $this->user->password);
    }

    /**
     * Set user tech object.
     *
     * @param UserTech $userTech
     * @return void
     */
    public function setUserTech(UserTech $userTech): void
    {
        $this->user_tech = $userTech;
    }

    /**
     * Get current player ID.
     */
    public function getId(): int
    {
        return $this->user->id;
    }

    /**
     * Get the user model instance.
     *
     * @return User
     */
    public function getUser(): User
    {
        return $this->user;
    }

    /**
     * Reload the user model from the database.
     *
     * @return void
     */
    public function refreshUser(): void
    {
        $user = User::where('id', $this->user->id)->first();
        if ($user === null) {
            throw new RuntimeException('User not found.');
        }

        $this->user = $user;
    }

    /**
     * Saves current player object to DB.
     */
    public function save(): void
    {
        $this->user->save();
    }

    /**
     * Checks if the player is an admin.
     *
     * @return bool
     */
    public function isAdmin(): bool
    {
        return $this->user->hasRole('admin');
    }

    /**
     * Checks if the player is treated as an admin in game play: shown with admin marking and protected from or
     * hidden for the actions that admins are exempt from (espionage icon, missiles, phalanx, buddy requests,
     * highscore). Admin rights are checked with isAdmin() instead and do not depend on this.
     *
     * With the "admins play as normal players" server setting on, admins are treated like any other player here.
     * Legor, the universe's own account, keeps its admin treatment either way.
     *
     * @return bool
     */
    public function isAdminInGamePlay(): bool
    {
        if (!$this->isAdmin()) {
            return false;
        }

        return $this->user->username === 'Legor' || !app(SettingsService::class)->adminsPlayAsNormalPlayers();
    }

    /**
     * Whether the player's planets can't be attacked, probed, hit by missiles or lose their moon: Legor always, admins
     * unless they play as normal players.
     *
     * @return bool
     */
    public function isProtectedFromAttacks(): bool
    {
        return $this->user->username === 'Legor' || $this->isAdminInGamePlay();
    }

    /**
     * Checks if the player is currently banned.
     *
     * @return bool
     */
    public function isBanned(): bool
    {
        return $this->user->isBanned();
    }

    /**
     * Checks if the player is inactive.
     *
     * @return bool
     */
    public function isInactive(): bool
    {
        $lastActivity = Date::createFromTimestamp((int)$this->user->time);

        // If the player has not logged in in the last 7 days, then they are considered inactive.
        if ($lastActivity->diffInDays(now()) >= 7) {
            return true;
        }

        return false;
    }

    /**
     * Checks if the player is long inactive.
     *
     * @return bool
     */
    public function isLongInactive(): bool
    {
        $lastActivity = Date::createFromTimestamp((int)$this->user->time);

        // If the player has not logged in in the last 28 days, then they are considered long inactive.
        if ($lastActivity->diffInDays(now()) >= 28) {
            return true;
        }

        return false;
    }

    /**
     * Checks if the player is a newbie.
     *
     * @param PlayerService $comparedTo
     * @return bool
     */
    public function isNewbie(PlayerService $comparedTo): bool
    {
        // Sanity check: if player is inactive, then they cannot have the newbie status.
        if ($this->isInactive()) {
            return false;
        }

        $currentPlayerPoints = $this->getCachedGeneralScore();
        $comparedToPoints = $comparedTo->getCachedGeneralScore();

        // If the current player has less than 20% of points compared to the provided player, then they are considered weak / newbie.
        if ($currentPlayerPoints < ($comparedToPoints * 0.2)) {
            return true;
        }

        return false;
    }

    /**
     * Checks if the player is strong.
     *
     * @param PlayerService $comparedTo
     * @return bool
     */
    public function isStrong(PlayerService $comparedTo): bool
    {
        // Sanity check: if player is inactive, then they cannot have the newbie status.
        if ($this->isInactive()) {
            return false;
        }

        $currentPlayerPoints = $this->getCachedGeneralScore();
        $comparedToPoints = $comparedTo->getCachedGeneralScore();

        // If the current player has more than 500% of points compared to the provided player, then they are considered strong.
        if ($currentPlayerPoints > ($comparedToPoints * 5)) {
            return true;
        }

        return false;
    }

    /**
     * Set username property.
     *
     * @param string $username
     */
    public function setUsername(string $username): void
    {
        $this->user->username = $username;
        $this->user->username_updated_at = now();
    }

    /**
     * Validates a username.
     *
     * @param string $username
     * @return false|int
     */
    public function validateUsername(string $username): false|int
    {
        if (strlen($username) < 3) {
            return false;
        }

        return preg_match('/^[A-Za-z][A-Za-z0-9\s]*(?:_[A-Za-z0-9\s]+)*$/', $username);
    }

    /**
     * Validates if a username is already taken.
     *
     * @param string $username
     * @return bool
     */
    public function isUsernameAlreadyTaken(string $username): bool
    {
        return User::where('username', $username)->exists();
    }

    /**
     * Validates a username.
     *
     * @param string $username
     * @return array<string, mixed>
     */
    public function isUsernameValid(string $username): array
    {
        if (!$this->validateUsername($username)) {
            return [
                'valid' => false,
                'error' => __('Nickname :username contains invalid characters or your nickname has an invalid length!', ['username' => $username])
            ];
        }

        if ($this->isUsernameAlreadyTaken($username)) {
            return [
                'valid' => false,
                'error' => __('Player name already in use or invalid.')
            ];
        }

        return [
            'valid' => true,
            'error' => null
        ];
    }

    /**
     * Get the user's username.
     *
     * @param bool $formatted
     * @return string
     */
    public function getUsername(bool $formatted = true): string
    {
        if ($formatted && $this->isAdminInGamePlay()) {
            return '<span class="status_abbr_admin">' . $this->user->username . '</span>';
        }
        return $this->user->username;
    }

    /**
     * Get the timestamp of the latest username change.
     *
     * @return Carbon|null
     */
    public function getLastUsernameChange(): Carbon|null
    {
        return $this->user->username_updated_at ? Date::parse($this->user->username_updated_at) : null;
    }

    /**
     * Set email address.
     *
     * @param string $email
     */
    public function setEmail(string $email): void
    {
        $this->user->email = $email;
    }

    /**
     * Validates whether input matches current users password.
     *
     * @param string $password
     * @return bool
     */
    public function validatePassword(string $password): bool
    {
        return $this->isPasswordValid($password);
    }

    /**
     * Get email address.
     *
     * @return string
     */
    public function getEmail(): string
    {
        return $this->user->email;
    }

    /**
     * Get espionage probes amount preference.
     *
     * @return int|null
     */
    public function getEspionageProbesAmount(): int|null
    {
        return $this->user->espionage_probes_amount;
    }

    /**
     * Set espionage probes amount preference.
     *
     * @param int|null $amount
     */
    public function setEspionageProbesAmount(int|null $amount): void
    {
        $this->user->espionage_probes_amount = $amount;
    }

    /**
     * Gets the level of a research technology for this player.
     *
     * @param string $machine_name
     * @return int
     */
    public function getResearchLevel(string $machine_name): int
    {
        $research = ObjectService::getResearchObjectByMachineName($machine_name);

        $research_level = $this->user_tech->{$research->machine_name} ?? 0;
        if ($research_level) {
            return $research_level;
        } else {
            return 0;
        }
    }

    /**
     * Set the level of a research technology for this player.
     *
     * @param string $machine_name
     * @param int $level
     * @param bool $save_to_db
     * @return void
     */
    public function setResearchLevel(string $machine_name, int $level, bool $save_to_db = true): void
    {
        $research = ObjectService::getResearchObjectByMachineName($machine_name);
        $this->user_tech->{$research->machine_name} = $level;

        if ($save_to_db) {
            $this->user_tech->save();
        }
    }

    /**
     * Calculate the maximum range for interplanetary missiles based on Impulse Drive research level.
     *
     * Formula: (impulse_drive_level × 5) - 1
     *
     * Examples:
     *   - Level 0: 0 systems (no Impulse Drive = no missiles)
     *   - Level 1: 4 systems
     *   - Level 2: 9 systems
     *   - Level 5: 24 systems
     *   - Level 10: 49 systems
     *
     * @return int Maximum range in systems within same galaxy
     */
    public function getMissileRange(): int
    {
        $impulseDriveLevel = $this->getResearchLevel('impulse_drive');

        // If no Impulse Drive research, missiles cannot be launched
        if ($impulseDriveLevel === 0) {
            return 0;
        }

        // Calculate range: (level × 5) - 1
        return ($impulseDriveLevel * 5) - 1;
    }

    /**
     * Session key holding the planet or moon selected in this login session.
     */
    public const CURRENT_PLANET_SESSION_KEY = 'current_planet';

    /**
     * Get planet ID that player has currently selected / is looking at.
     *
     * The selection belongs to the login session, as in OGame: every new login starts on the
     * homeworld, and two sessions of one player each keep their own planet. Without a session
     * (queue jobs, console) and when the selected planet is gone, this is the homeworld.
     *
     * @return int
     */
    public function getCurrentPlanetId(): int
    {
        $selected = $this->session()?->get(self::CURRENT_PLANET_SESSION_KEY);
        if (is_array($selected)
            && ($selected['user'] ?? null) === $this->getId()
            && is_int($selected['planet'] ?? null)
            && $this->planets->planetExistsAndOwnedByPlayer($selected['planet'])) {
            return $selected['planet'];
        }

        // The homeworld: the player's first planet.
        $firstPlanet = $this->planets->first();
        if ($firstPlanet === null) {
            throw new RuntimeException('Player has no planets.');
        }

        return $firstPlanet->getPlanetId();
    }

    /**
     * Set current planet ID for this login session.
     *
     * @param int $planet_id
     */
    public function setCurrentPlanetId(int $planet_id): void
    {
        $session = $this->session();
        if ($session === null) {
            return;
        }

        // Planet ID 0 resets the selection to the homeworld.
        if ($planet_id == 0) {
            $session->forget(self::CURRENT_PLANET_SESSION_KEY);
        } elseif ($this->planets->planetExistsAndOwnedByPlayer($planet_id)) {
            $session->put(self::CURRENT_PLANET_SESSION_KEY, ['user' => $this->getId(), 'planet' => $planet_id]);
        }
    }

    /**
     * The session of the request being handled, if it has one.
     *
     * @return Session|null
     */
    private function session(): Session|null
    {
        if (!app()->bound('request')) {
            return null;
        }

        $request = app('request');

        return $request instanceof Request && $request->hasSession() ? $request->session() : null;
    }

    /**
     * Get the amount of fleet slots that the player is currently using.
     *
     * This corresponds to the amount of fleet missions that are currently active for this player.
     *
     * @return int
     */
    public function getFleetSlotsInUse(): int
    {
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this]);
        $activeMissions = $fleetMissionService->getActiveFleetMissionsSentByCurrentPlayer();

        // Exclude missile attacks (type 10) as they don't use fleet slots
        // All other missions use fleet slots for their entire duration (travel + hold + return)
        $fleetMissions = $activeMissions->filter(function ($mission) {
            // Exclude missile attacks
            if ($mission->mission_type === 10) {
                return false;
            }

            // Exclude missions that take no fleet slot (e.g. the Orion reward delivery: an NPC transport, not a
            // player fleet)
            $missionClass = GameMissionFactory::getMissionClass($mission->mission_type);
            // Nor do fleets that are held because their module is disabled: they cannot even be recalled.
            if ($missionClass === null || !$missionClass::usesFleetSlot()) {
                return false;
            }

            return true;
        });

        return $fleetMissions->count();
    }

    /**
     * Get the (maximum) amount of fleet slots that the player has available.
     *
     * This is calculated based on the player's research level and optional bonuses that may apply.
     *
     * @return int
     */
    public function getFleetSlotsMax(): int
    {
        // Calculate max fleet slots based on the user's computer research level.
        $object = ObjectService::getResearchObjectByMachineName('computer_technology');
        $fleet_slots_from_research = $object->performCalculation(CalculationType::MAX_FLEET_SLOTS, $this->getResearchLevel('computer_technology'));

        // Add General class bonus (+2 fleet slots)
        $characterClassService = app(CharacterClassService::class);
        $user = $this->getUser();
        $fleet_slots_bonus = $characterClassService->getAdditionalFleetSlots($user);

        // Fleet Slots item.
        $item_slots = resolve(ItemActivationService::class)->accountValue($this->getId(), 'fleet_slots');

        // Admiral (+2) and Commanding Staff (+1).
        $officer_slots = ($this->hasAdmiral() ? self::ADMIRAL_FLEET_SLOTS : 0)
            + ($this->hasCommandingStaff() ? self::COMMANDING_STAFF_FLEET_SLOTS : 0);

        return $fleet_slots_from_research + $fleet_slots_bonus + $item_slots + $officer_slots;
    }

    /**
     * Get the amount of expedition slots that the player is currently using.
     *
     * This corresponds to the amount of expedition missions that are currently active for this player.
     *
     * @return int
     */
    public function getExpeditionSlotsInUse(): int
    {
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this]);
        $activeMissions = $fleetMissionService->getActiveFleetMissionsSentByCurrentPlayer();

        // Count only missions that are of type 15 (expedition)
        $expeditionMissions = $activeMissions->filter(function ($mission) {
            return $mission->mission_type === 15;
        });

        return $expeditionMissions->count();
    }

    /**
     * Get the (maximum) amount of expedition slots that the player has available.
     *
     * This is calculated based on the player's research level and optional bonuses that may apply.
     *
     * @return int
     */
    public function getExpeditionSlotsMax(): int
    {
        // Calculate max expedition slots based on the user's astrophysics research level.
        $object = ObjectService::getResearchObjectByMachineName('astrophysics');
        $expedition_slots_from_research = $object->performCalculation(CalculationType::MAX_EXPEDITION_SLOTS, $this->getResearchLevel('astrophysics'));

        // Add bonus expedition slots from settings
        $settingsService = app(SettingsService::class);
        $bonus_slots = $settingsService->bonusExpeditionSlots();

        // Add Discoverer class bonus (+2 expedition slots)
        $characterClassService = app(CharacterClassService::class);
        $user = $this->getUser();
        $expedition_slots_bonus = $characterClassService->getExpeditionSlotsBonus($user, resolve(Lifeforms::class)->getClassEnhancement($this));

        // Admiral: +1 expedition slot (wiki).
        $admiral_slots = $this->hasAdmiral() ? self::ADMIRAL_EXPEDITION_SLOTS : 0;

        // Expedition Slots item.
        $item_slots = resolve(ItemActivationService::class)->accountValue($this->getId(), 'expedition_slots');

        return (int)($expedition_slots_from_research + $bonus_slots + $expedition_slots_bonus + $admiral_slots + $item_slots);
    }

    /**
     * Update the player entity.
     *
     * This method is called every time the player logs in.
     * It updates the player's last IP and time properties.
     * It also updates the research queue.
     *
     * @return void
     * @throws Throwable
     */
    public function update(): void
    {
        $researchFinished = resolve(ResearchQueueService::class)->retrieveFinishedForUser($this)->isNotEmpty();

        DB::transaction(function () use ($researchFinished) {
            if ($researchFinished) {
                // One of the planets pays for the next research, and planets are locked before the player.
                $this->lockPlanets();
            }

            // Attempt to acquire a lock on the row for this user. This is to prevent
            // race conditions when multiple requests are updating the same user and
            // potentially doing double insertions or overwriting each other's changes.
            $playerLock = User::where('id', $this->getId())
                ->lockForUpdate()
                ->first();

            if ($playerLock) {
                // ------
                // 1. Update research queue. Research that ended since the check above waits for the next request.
                // ------
                if ($researchFinished) {
                    $this->updateResearchQueue(false);
                }

                // ------
                // 2. Update last_ip and time properties.
                // ------
                $this->user->time = (string)Date::now()->timestamp;
                $this->user->last_ip = request()->ip();

                $this->user->save();
            } else {
                throw new Exception('Could not acquire player update lock.');
            }
        });
    }

    /**
     * Lock the rows of all planets and moons of the player for the rest of the current transaction, in the order every
     * lock on several planets is taken. The loaded planets are not changed.
     *
     * @return void
     */
    public function lockPlanets(): void
    {
        Planet::whereIn('id', $this->planets->allIds())->orderBy('id')->lockForUpdate()->get(['id']);
    }

    /**
     * Update the research queue for this player.
     *
     * @param bool $save_user
     *   Optional flag whether to save the user in this method. This defaults to TRUE
     *   but can be set to FALSE when update happens in bulk and the caller method calls
     *   the save user itself to prevent on unnecessary multiple updates.
     *
     * @return void
     * @throws Exception
     */
    public function updateResearchQueue(bool $save_user = true): void
    {
        // Skip research queue processing if player is in vacation mode
        if ($this->isInVacationMode()) {
            return;
        }

        $queue = resolve(ResearchQueueService::class);
        $research_queue = $queue->retrieveFinishedForUser($this);

        // @TODO: add DB transaction wrapper
        foreach ($research_queue as $item) {
            // Get object information of research object.
            $object = ObjectService::getResearchObjectById($item->object_id);

            // Update planet and update level of the building that has been processed.
            $this->setResearchLevel($object->machine_name, $item->object_level_target);

            // Update build queue record
            $item->processed = 1;
            $item->save();

            // Build the next item in queue (if there is any)
            $queue->start($this, $item->time_end);
        }

        if ($save_user) {
            $this->user->save();
        }
    }

    /**
     * @throws Throwable
     */
    public function updateFleetMissions(): void
    {
        $attempt = 0;
        DB::transaction(function () use (&$attempt) {
            if (++$attempt > 1) {
                // The database rolled back the previous attempt (deadlock): start again from what is stored.
                resolve(PlanetServiceFactory::class)->flush();
                $this->load($this->getId());
            }

            // Attempt to acquire a lock on the row for this planet. This is to prevent
            // race conditions when multiple requests are updating the fleet missions for the
            // same planet and potentially doing double insertions or overwriting each other's changes.
            $planetIds = $this->planets->allIds();
            $planetMissionUpdateLock = Planet::whereIn('id', $planetIds)
                ->lockForUpdate()
                ->get();

            if ($planetMissionUpdateLock->count() !== count($planetIds)) {
                throw new Exception('Could not acquire update fleet mission planet lock.');
            }

            $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this]);
            $missions = $fleetMissionService->getArrivedMissionsByPlanetIds($planetIds);

            foreach ($missions as $mission) {
                try {
                    // Each mission is all or nothing. updateMission() locks its row, so requests of the players on
                    // both ends cannot process it twice.
                    $fleetMissionService->updateMission($mission);
                } catch (DeadlockException $e) {
                    // The database gave up the whole transaction: try again.
                    throw $e;
                } catch (Throwable $e) {
                    if (!DB::connection()->getPdo()->inTransaction()) {
                        // The same, but the deadlock was hidden in another exception.
                        throw $e;
                    }
                    // One broken mission must not lock the player out of the game. The missions after it wait, because
                    // their outcome can depend on it. Admins see it in the list of stuck missions.
                    $this->reportFailedMission($mission->id, $e);
                    // The rolled back changes are still in the loaded planets and players.
                    resolve(PlanetServiceFactory::class)->flush();
                    break;
                }
            }

            if ($missions->count() > 0) {
                // Update the current player object and all child planets to make sure any changes
                // to the fleet missions are reflected in the player/planet objects.
                $this->load($this->getId());
            }
        }, 3);
    }

    /**
     * Log a fleet mission that could not be processed, at most every ten minutes (it fails on every request).
     */
    private function reportFailedMission(int $missionId, Throwable $e): void
    {
        if (Cache::add('fleet-mission-failed-' . $missionId, true, 600)) {
            report(new RuntimeException('Could not process fleet mission ' . $missionId . ': ' . $e->getMessage(), 0, $e));
        }
    }

    /**
     * Get the cached general score for this player from the database.
     *
     * @return int
     */
    public function getCachedGeneralScore(): int
    {
        if ($this->cachedGeneralScore === null) {
            $this->cachedGeneralScore = Highscore::where('player_id', $this->getId())->first()->general ?? 0;
        }
        return $this->cachedGeneralScore;
    }

    /**
     * Calculate and return planet score based on levels of buildings and amount of units.
     *
     * @return int
     */
    public function getResearchScore(): int
    {
        // For every research in the game, calculate the score based on how much resources it costs to build it.
        // For research it is the sum of resources needed for all levels up to the current level.
        // The score is the sum of all these values.
        $resources_spent = new Resources(0, 0, 0, 0);

        // Create object array
        $research_objects = ObjectService::getResearchObjects();
        foreach ($research_objects as $object) {
            $level = $this->getResearchLevel($object->machine_name);
            if ($level > 0) {
                $cumulative_cost = ObjectService::getObjectCumulativeCost($object->machine_name, $level);
                $resources_spent->add($cumulative_cost);
            }
        }

        // Divide the score by 1000 to get the amount of points. Floor the result.
        $resources_sum = $resources_spent->metal->get() + $resources_spent->crystal->get() + $resources_spent->deuterium->get();
        $score = floor($resources_sum / 1000);

        // Cap at PHP_INT_MAX to prevent overflow on PHP 8.5+
        if ($score > PHP_INT_MAX) {
            return PHP_INT_MAX;
        }

        return (int)$score;
    }

    /**
     * Get array with all research objects that this player has.
     *
     * @return array<string, int>
     */
    public function getResearchArray(): array
    {
        $array = [];
        $objects = ObjectService::getResearchObjects();
        foreach ($objects as $object) {
            if ($this->user_tech->{$object->machine_name} > 0) {
                $array[$object->machine_name] = $this->user_tech->{$object->machine_name};
            }
        }

        return $array;
    }

    /**
     * Get is the player researching any tech or not
     *
     * @return bool
     */
    public function isResearching(): bool
    {
        $research_queue = resolve(ResearchQueueService::class);
        return (bool) $research_queue->activeResearchQueueItemCount($this);
    }

    public function isBuildingShipsOrDefense(): bool
    {
        $unit_queue = resolve(UnitQueueService::class);

        return $unit_queue->isBuildingShipsOrDefense($this->getCurrentPlanetId());
    }

    /**
     * Get is the player researching the tech or not
     *
     * @param string $machine_name
     * @param int $level
     * @return bool
     */
    public function isResearchingTech(string $machine_name, int $level): bool
    {
        $research_queue = resolve(ResearchQueueService::class);
        return $research_queue->objectInResearchQueue($this, $machine_name, $level);
    }

    /**
     * Get the maximum amount of planets that this player can have based on research levels.
     *
     * @return int
     */
    public function getMaxPlanetAmount(): int
    {
        $astrophyicsLevel = $this->getResearchLevel('astrophysics');
        $astrophysicsObject = ObjectService::getResearchObjectByMachineName('astrophysics');

        // +1 to max_colonies to get max_planets because the main planet is not included in the calculation above.
        return 1 + $astrophysicsObject->performCalculation(CalculationType::MAX_COLONIES, $astrophyicsLevel);
    }

    /**
     * Check if the player can colonize a specific planet position based on Astrophysics research level.
     *
     * @param int $position The planet position (1-15)
     * @return bool
     */
    public function canColonizePosition(int $position): bool
    {
        $astrophysicsLevel = $this->getResearchLevel('astrophysics');

        // Positions 1 and 15 require Astrophysics level 8
        if (($position === 1 || $position === 15) && $astrophysicsLevel < 8) {
            return false;
        }

        // Positions 2 and 14 require Astrophysics level 6
        if (($position === 2 || $position === 14) && $astrophysicsLevel < 6) {
            return false;
        }

        // Positions 3 and 13 require Astrophysics level 4
        if (($position === 3 || $position === 13) && $astrophysicsLevel < 4) {
            return false;
        }

        // Positions 4-12 have no special requirements
        return true;
    }

    /**
     * Delete the player and all associated records from the database.
     *
     * @return void
     */
    public function delete(): void
    {
        // All or nothing: a player must not be left without planets.
        DB::transaction(function (): void {
            // Include destroyed planets still awaiting purge so related rows are cleaned up.
            $planetIds = Planet::where('user_id', $this->getId())->orderBy('id')->lockForUpdate()->pluck('id');
            User::whereKey($this->getId())->lockForUpdate()->first();

            foreach ($planetIds as $planetId) {
                // Delete all queue items.
                ResearchQueue::where('planet_id', $planetId)->delete();
                BuildingQueue::where('planet_id', $planetId)->delete();
                UnitQueue::where('planet_id', $planetId)->delete();
                PlanetMove::where('planet_id', $planetId)->delete();
                // Delete all fleet missions.
                // Get all fleet missions for this planet then loop through them and delete them.
                // TODO: this might be a performance bottleneck if there are many missions. Consider using a bulk delete compatible
                // with the foreign key constraints instead.
                $missions = FleetMission::where('planet_id_from', $planetId)->orWhere('planet_id_to', $planetId)->get();
                foreach ($missions as $mission) {
                    // Delete any that have this mission as their parent.
                    FleetMission::where('parent_id', $mission->id)->delete();
                    // Delete mission itself.
                    $mission->delete();
                }
            }

            // Missions whose planets are gone already; a return flight before the mission it belongs to.
            FleetMission::where('user_id', $this->getId())->orderByDesc('id')->delete();

            // Delete all messages. Reports the player shared stay with the players who got them.
            Message::where('user_id', $this->getId())->delete();
            Message::where('sender_user_id', $this->getId())->update(['sender_user_id' => null]);
            Message::whereIn('action_planet_id', $planetIds)->update(['action_planet_id' => null]);

            // Delete highscore record.
            Highscore::where('player_id', $this->getId())->delete();

            // Delete tech record.
            UserTech::where('user_id', $this->getId())->delete();

            // Clear planet_current reference before deleting planets (FK constraint).
            $this->user->planet_current = null;
            $this->user->save();

            // Delete all planets.
            Planet::where('user_id', $this->getId())->delete();

            // Delete the actual user.
            $this->user->delete();
        });
    }

    /**
     * Get is the player building the object or not
     *
     * @return bool
     */
    public function isBuildingObject(string $machine_name): bool
    {
        foreach ($this->planets->all() as $planet) {
            if ($planet->isBuildingObject($machine_name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the given officer is active (hired and not yet expired).
     */
    public function hasOfficer(Officer $officer): bool
    {
        $until = $this->getOfficerExpiryTimestamp($officer);

        return $until !== null && $until > ($this->officerReferenceTime ?? Date::now()->timestamp);
    }

    /**
     * Expiry of an officer as a timestamp (null: never hired), parsed once per stored value: production asks for the
     * officers many times per planet update, and the date cast parses the column on every read.
     *
     * @param Officer $officer
     * @return int|null
     */
    private function getOfficerExpiryTimestamp(Officer $officer): int|null
    {
        $column = $officer->expiryColumn();
        $raw = $this->user->getAttributes()[$column] ?? null;
        $cached = $this->officerExpiryTimestamps[$column] ?? null;
        if ($cached !== null && $cached[0] === $raw) {
            return $cached[1];
        }

        $until = $this->getOfficerExpiry($officer);
        $timestamp = $until?->getTimestamp();
        $this->officerExpiryTimestamps[$column] = [$raw, $timestamp];

        return $timestamp;
    }

    /**
     * The time officers and items are evaluated at: now, or the moment set while resources are accrued in segments.
     */
    public function getReferenceTime(): int
    {
        return $this->officerReferenceTime ?? (int)Date::now()->timestamp;
    }

    /**
     * Evaluate officers as of the given timestamp instead of now (null resets to now). Used to recalculate
     * production at the moment an officer expired while resources are accrued in segments.
     */
    public function setOfficerReferenceTime(int|null $timestamp): void
    {
        $this->officerReferenceTime = $timestamp;
    }

    /**
     * Expiry timestamps of officers that expire after $from and before $to, sorted ascending.
     *
     * @return array<int>
     */
    public function getOfficerExpiriesBetween(int $from, int $to): array
    {
        $expiries = [];
        foreach (Officer::cases() as $officer) {
            $until = $this->getOfficerExpiry($officer);
            if ($until !== null && $until->timestamp > $from && $until->timestamp < $to) {
                $expiries[] = (int)$until->timestamp;
            }
        }

        // Items (boosters) that run out inside the interval split the accrual too.
        foreach (resolve(ItemActivationService::class)->expiriesBetween($this->getId(), $from, $to) as $expiry) {
            $expiries[] = $expiry;
        }

        $expiries = array_values(array_unique($expiries));
        sort($expiries);

        return $expiries;
    }

    /**
     * Expiry time of the given officer, or null if it was never hired.
     */
    public function getOfficerExpiry(Officer $officer): Carbon|null
    {
        $until = $this->user->{$officer->expiryColumn()};

        return $until instanceof Carbon ? $until : null;
    }

    /**
     * Set the expiry time of an officer (null removes the officer) and save the user.
     */
    public function setOfficerUntil(Officer $officer, Carbon|null $until): void
    {
        $this->user->{$officer->expiryColumn()} = $until;
        $this->user->save();
    }

    public function hasCommander(): bool
    {
        return $this->hasOfficer(Officer::COMMANDER);
    }

    public function hasAdmiral(): bool
    {
        return $this->hasOfficer(Officer::ADMIRAL);
    }

    public function hasEngineer(): bool
    {
        return $this->hasOfficer(Officer::ENGINEER);
    }

    public function hasGeologist(): bool
    {
        return $this->hasOfficer(Officer::GEOLOGIST);
    }

    public function hasTechnocrat(): bool
    {
        return $this->hasOfficer(Officer::TECHNOCRAT);
    }

    /**
     * Extra espionage technology levels from officers: Technocrat +2, Commanding Staff +1.
     */
    public function getOfficerEspionageLevels(): int
    {
        return ($this->hasTechnocrat() ? self::TECHNOCRAT_ESPIONAGE_LEVELS : 0)
            + ($this->hasCommandingStaff() ? self::COMMANDING_STAFF_ESPIONAGE_LEVELS : 0);
    }

    public function hasCommandingStaff(): bool
    {
        return $this->hasCommander()
            && $this->hasAdmiral()
            && $this->hasEngineer()
            && $this->hasGeologist()
            && $this->hasTechnocrat();
    }

    public function getDarkMatter(): int
    {
        return $this->user->dark_matter ?? 0;
    }

    /**
     * Checks if the player is in vacation mode.
     *
     * @return bool
     */
    public function isInVacationMode(): bool
    {
        return (bool)$this->user->vacation_mode;
    }

    /**
     * Checks if the player can activate vacation mode.
     * Vacation mode can only be activated if no fleets are in transit. Fleets that are held because their module is
     * disabled do not count: the player cannot recall them.
     *
     * @return bool
     */
    public function canActivateVacationMode(): bool
    {
        // Check if player has any active fleet missions sent by themselves
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this]);
        $activeFleetMissions = $fleetMissionService->getActiveFleetMissionsSentByCurrentPlayer();

        return $activeFleetMissions->filter(fn (FleetMission $mission): bool => GameMissionFactory::isRegistered($mission->mission_type))->isEmpty();
    }

    /**
     * Checks if the player can deactivate vacation mode.
     * Vacation mode can only be deactivated after the minimum duration (48 hours).
     *
     * @return bool
     */
    public function canDeactivateVacationMode(): bool
    {
        if (!$this->isInVacationMode()) {
            return false;
        }

        if ($this->user->vacation_mode_until === null) {
            return false;
        }

        return now()->greaterThanOrEqualTo($this->user->vacation_mode_until);
    }

    /**
     * Get the date when vacation mode can be deactivated.
     *
     * @return Carbon|null
     */
    public function getVacationModeUntil(): Carbon|null
    {
        return $this->user->vacation_mode_until;
    }

    /**
     * When the running vacation mode started, or null when the player is not in vacation mode (or it is not known).
     *
     * @return int|null
     */
    public function getVacationModeStart(): int|null
    {
        if (!$this->isInVacationMode() || $this->user->vacation_mode_activated_at === null) {
            return null;
        }

        return (int)$this->user->vacation_mode_activated_at->timestamp;
    }

    /**
     * Run a change on every planet and moon of the player, each locked and read fresh.
     *
     * @param Closure(PlanetService): void $change
     * @return void
     */
    private function forEachLockedPlanet(Closure $change): void
    {
        foreach ($this->planets->all() as $planet) {
            DB::transaction(function () use ($planet, $change): void {
                resolve(PlanetLockService::class)->lock($planet);
                $change($planet);
            });
        }
    }

    /**
     * Activates vacation mode for the player.
     * Sets all mine production percentages to 0 across all planets.
     *
     * @return void
     */
    public function activateVacationMode(): void
    {
        // What was produced until now is paid at the production before vacation mode.
        $this->forEachLockedPlanet(fn (PlanetService $planet) => $planet->updateResources());

        $this->user->vacation_mode = true;
        $this->user->vacation_mode_activated_at = now();
        // Minimum duration: 48 hours
        $this->user->vacation_mode_until = now()->addHours(48);
        $this->save();

        // Set all production percentages to 0 for all player's planets
        $productionBuildings = ['metal_mine', 'crystal_mine', 'deuterium_synthesizer', 'solar_plant', 'fusion_plant', 'solar_satellite'];
        $this->forEachLockedPlanet(function (PlanetService $planet) use ($productionBuildings): void {
            if ($planet->isPlanet()) {
                foreach ($productionBuildings as $buildingName) {
                    $building = ObjectService::getObjectByMachineName($buildingName);
                    $planet->setBuildingPercent($building->id, 0);
                }
            }
            $planet->updateResourceProductionStats();
        });
    }

    /**
     * Deactivates vacation mode for the player.
     * Production percentages remain at 0 and must be manually reset by the player.
     *
     * @return void
     */
    public function deactivateVacationMode(): void
    {
        // Close the time in vacation mode on every planet while it still counts as such: nothing was produced.
        $this->forEachLockedPlanet(fn (PlanetService $planet) => $planet->updateResources());

        $this->user->vacation_mode = false;
        $this->user->vacation_mode_activated_at = null;
        $this->user->vacation_mode_until = null;
        $this->save();

        // The basic income is back from now on. Production percentages are intentionally left at 0:
        // players must manually reset mine production to 100% after vacation mode ends.
        $this->forEachLockedPlanet(fn (PlanetService $planet) => $planet->updateResourceProductionStats());
    }
}
