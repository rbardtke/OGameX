<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use Log;
use OGame\Enums\AllianceClass;
use OGame\Facades\AppUtil;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameConstants\DiscoveryConstants;
use OGame\GameConstants\OrionConstants;
use OGame\Models\Alliance;
use OGame\Models\Anomaly;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Highscore;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\User;
use OGame\Services\AllianceClassService;
use OGame\Services\AnomalyScannerService;
use OGame\Services\AnomalyService;
use OGame\Services\BuddyService;
use OGame\Services\CharacterClassService;
use OGame\Services\CoordinateDistanceCalculator;
use OGame\Services\DebrisFieldService;
use OGame\Services\DiscoveryService;
use OGame\Services\PhalanxService;
use OGame\Services\PlanetMoveService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use OGame\Services\SystemEspionageService;
use OGame\Services\UniverseRewardsService;
use RuntimeException;

class GalaxyController extends OGameController
{
    /**
     * @var PlayerService
     */
    private PlayerService $playerService;

    /**
     * @var PlanetServiceFactory
     */
    private PlanetServiceFactory $planetServiceFactory;

    /**
     * @var BuddyService
     */
    private BuddyService $buddyService;

    /**
     * Shows the galaxy index page.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param SettingsService $settingsService
     * @param PlanetServiceFactory $planetServiceFactory
     * @return View
     */
    public function index(Request $request, PlayerService $player, SettingsService $settingsService, PlanetServiceFactory $planetServiceFactory): View
    {
        $this->playerService = $player;
        $this->planetServiceFactory = $planetServiceFactory;

        // Get current galaxy and system from current planet.
        $planet = $player->planets->current();
        $coordinates = $planet->getPlanetCoordinates();
        $galaxy = $coordinates->galaxy;
        $system = $coordinates->system;

        // Get galaxy and system querystring params if set instead.
        $galaxy_qs = $request->input('galaxy', '0');
        $system_qs = $request->input('system', '0');
        if (!empty($galaxy_qs) && !empty($system_qs)) {
            $galaxy = (int)$galaxy_qs;
            $system = (int)$system_qs;
        }

        return view('ingame.galaxy.index')->with([
            'orionEnabled' => app(SettingsService::class)->orionEnabled(),
            'current_galaxy' => $galaxy,
            'current_system' => $system,
            'espionage_probe_count' => $planet->getObjectAmount('espionage_probe'),
            'recycler_count' => $planet->getObjectAmount('recycler'),
            'interplanetary_missiles_count' => $planet->getObjectAmount('interplanetary_missile'),
            'used_slots' => $player->getFleetSlotsInUse(),
            'discovery_counter' => app(DiscoveryService::class)->counter($player->getUser()),
            'discovery_unlocked' => app(DiscoveryService::class)->unlocked($player),
            'system_phalanx_allowed' => app(AllianceClassService::class)->isResearcher($player->getUser()),
            'system_espionage_allowed' => app(AllianceClassService::class)->isWarrior($player->getUser()),
            'espionage_probes' => $player->getEspionageProbesAmount() ?? 1,
            'max_slots' => $player->getFleetSlotsMax(),
            'max_galaxies' => $settingsService->numberOfGalaxies(),
            'max_systems' => $settingsService->numberOfSystems(),
            'galaxy_wrap_around' => $settingsService->galaxyWrapAround(),
            'system_wrap_around' => $settingsService->systemWrapAround(),
            'is_in_vacation_mode' => $player->isInVacationMode(),
            'planet_relocation_cost' => (int)$settingsService->get('planet_relocation_cost', 240000),
        ]);
    }

    /**
     * Get galaxy table (used for both static and AJAX requests).
     *
     * @param int $galaxy
     * @param int $system
     * @param PlayerService $player
     * @param PlanetServiceFactory $planetServiceFactory
     * @param PhalanxService $phalanxService
     *
     * @return array<mixed>
     * @throws Exception
     */
    public function getGalaxyArray(int $galaxy, int $system, PlayerService $player, PlanetServiceFactory $planetServiceFactory, PhalanxService $phalanxService): array
    {
        $this->playerService = $player;
        $this->planetServiceFactory = $planetServiceFactory;

        // Retrieve all planets from this galaxy and system.
        $planet_list = Planet::where([
            'galaxy' => $galaxy,
            'system' => $system,
            'planet_type' => PlanetType::Planet->value
        ])->get();

        $planets = [];
        foreach ($planet_list as $planet) {
            $planetService = $planetServiceFactory->makeFromModel($planet);
            $planets[$planet->planet] = $planetService;
        }

        // Render galaxy rows.
        $galaxy_rows = [];
        for ($i = 1; $i <= 15; $i++) {
            if (!empty($planets[$i])) {
                $galaxy_rows[] = $this->createPlanetRow($galaxy, $system, $i, $planets[$i], $phalanxService);
            } else {
                $galaxy_rows[] = $this->createEmptySpaceRow($galaxy, $system, $i);
            }
        }

        // Lifeform discovery (mission 18) for every position 1-15.
        $discovery = app(DiscoveryService::class);
        $from = $player->planets->current();
        $counter = $discovery->counter($player->getUser());
        foreach ($galaxy_rows as &$row) {
            $status = $discovery->status($player, $from, new Coordinate($galaxy, $system, (int)$row['position']));
            $row['availableMissions'][] = [
                'missionType' => DiscoveryConstants::MISSION_TYPE,
                'canSend' => $status,
                'link' => route('galaxy.discover'),
                'discoveryCount' => $counter,
            ];
        }
        unset($row);

        // Add position 16 (expedition position) with debris field if Discoverer class
        $characterClassService = app(CharacterClassService::class);
        if ($characterClassService->hasExpeditionDebrisFieldsVisible($player->getUser())) {
            $expeditionDebrisRow = $this->createExpeditionDebrisRow($galaxy, $system, 16);
            // Only add the row if there's actually debris at position 16
            if ($expeditionDebrisRow['planets'] !== null) {
                $galaxy_rows[] = $expeditionDebrisRow;
            }
        }

        return $galaxy_rows;
    }

    /**
     * Creates a row for a planet in the galaxy view.
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @param PlanetService $planet
     * @param PhalanxService $phalanxService
     * @return array<string, mixed>
     */
    private function createPlanetRow(int $galaxy, int $system, int $position, PlanetService $planet, PhalanxService $phalanxService): array
    {
        $availableMissions = $this->getAvailableMissions($galaxy, $system, $position, $planet);
        $planets_array = $this->createPlanetsArray($planet, $availableMissions);

        $planetPlayer = $planet->getPlayer();

        return [
            'actions' => $this->getPlanetActions($planet, $galaxy, $system, $position, $phalanxService),
            'availableMissions' => [],
            'galaxy' => $galaxy,
            'planets' => $planets_array,
            'player' => $planetPlayer !== null ? $this->getPlayerInfo($planetPlayer) : [],
            'position' => $position,
            'positionFilters' => '',
            'system' => $system,
        ];
    }

    /**
     * Creates an array of planets for the galaxy view.
     *
     * @param PlanetService $planet
     * @param array<int, array<string, string>> $availableMissions
     * @return array<int, mixed>
     */
    private function createPlanetsArray(PlanetService $planet, array $availableMissions): array
    {
        $planets_array = [
            [
                'activity' => $this->getPlanetActivityStatus($planet),
                'availableMissions' => $availableMissions,
                'fleet' => [],
                'imageInformation' => $planet->getPlanetBiomeType() . '_' . $planet->getPlanetImageType(),
                'isDestroyed' => false,
                'planetId' => $planet->getPlanetId(),
                'planetName' => $planet->getPlanetName(),
                'playerId' => $planet->getPlayer()?->getId(),
                'planetType' => 1,
            ]
        ];

        $debrisField = app(DebrisFieldService::class);
        $debrisFieldExists = $debrisField->loadForCoordinates($planet->getPlanetCoordinates());
        if ($debrisFieldExists && $debrisField->getResources()->any()) {
            $planets_array[] = $this->createDebrisFieldArray($debrisField);
        }

        if ($planet->hasMoon()) {
            $planets_array[] = $this->createMoonArray($planet->moon());
        }

        return $planets_array;
    }

    /**
     * Creates an array for a debris field in the galaxy view.
     *
     * @param DebrisFieldService $debrisField
     * @return array<string, mixed>
     */
    private function createDebrisFieldArray(DebrisFieldService $debrisField): array
    {
        $debrisResources = $debrisField->getResources();

        return [
            'planetId' => 0,
            'planetName' => 'debris_field',
            'imageInformation' => 'debris_1',
            'availableMissions' => [
                [
                    'missionType' => 8,
                    'name' => __('t_ingame.galaxy.mission_harvest'),
                ],
            ],
            'requiredShips' => $debrisField->calculateRequiredRecyclers(),
            'planetType' => 2,
            'resources' => [
                'metal' => [
                    'name' => 'Metal',
                    'amount' => $debrisResources->metal->get(),
                ],
                'crystal' => [
                    'name' => 'Crystal',
                    'amount' => $debrisResources->crystal->get(),
                ],
                'deuterium' => [
                    'name' => 'Deuterium',
                    'amount' => $debrisResources->deuterium->get(),
                ],
            ],
            'recyclePossible' => true,
        ];
    }

    /**
     * Creates an array for a moon in the galaxy view.
     *
     * @param PlanetService $moon
     * @return array<string, mixed>
     */
    private function createMoonArray(PlanetService $moon): array
    {
        $availableMissions = $this->getAvailableMissions(
            $moon->getPlanetCoordinates()->galaxy,
            $moon->getPlanetCoordinates()->system,
            $moon->getPlanetCoordinates()->position,
            $moon
        );

        return [
            'activity' => $this->getPlanetActivityStatus($moon),
            'availableMissions' => $availableMissions,
            'fleet' => [],
            // TODO: moon_c appears as red (recently destroyed?)
            'imageInformation' => 'moon_a',
            'isDestroyed' => false,
            'planetId' => $moon->getPlanetId(),
            'planetName' => $moon->getPlanetName(),
            'playerId' => $moon->getPlayer()?->getId(),
            'planetType' => 3,
            'size' => $moon->getPlanetDiameter(),
            'tooltipInfo' => [
                'diameter' => $moon->getPlanetDiameter(),
                'name' => $moon->getPlanetName(),
            ],
        ];
    }

    /**
     * Gets available missions for a planet
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @param PlanetService $planet
     * @return array<int, mixed>
     */
    private function getAvailableMissions(int $galaxy, int $system, int $position, PlanetService $planet): array
    {
        $this->buddyService = app(BuddyService::class);
        $availableMissions = [];

        // Transport.
        $availableMissions[] = [
            'missionType' => 3,
            'link' => route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 3]),
            'name' => __('t_ingame.fleet.mission_transport'),
        ];

        $targetPlayer = $planet->getPlayer();
        if ($targetPlayer === null) {
            return $availableMissions;
        }

        if ($targetPlayer->getId() !== $this->playerService->getId()) {
            // Skip aggressive missions (Espionage, Attack) against Legor
            $isLegor = $targetPlayer->getUsername(false) === 'Legor';

            if (!$isLegor) {
                // Espionage (only if foreign planet and not Legor).
                $availableMissions[] = [
                    'missionType' => 6,
                    'canSpy' => true,
                    'reportId' => '',
                    'reportLink' => '',
                    'link' => route('fleet.dispatch.sendfleet', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 6, 'am210' => 1]),
                    'name' => __('t_ingame.fleet.mission_espionage'),
                ];

                // Attack (only if foreign planet and not Legor).
                $availableMissions[] = [
                    'missionType' => 1,
                    'link' => route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 1]),
                    'name' => __('t_ingame.fleet.mission_attack'),
                ];
            }

            // Check if target player is a buddy or ally member
            $currentUserId = $this->playerService->getUser()->id;
            $targetUserId = $targetPlayer->getUser()->id;

            $isBuddy = $this->buddyService->areBuddies($currentUserId, $targetUserId);

            // ACS Defend (only if target is buddy or ally member).
            if ($isBuddy) {
                $availableMissions[] = [
                    'missionType' => 5,
                    'link' => route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 5]),
                    'name' => __('t_ingame.fleet.mission_acs_defend'),
                ];
            }

            // Moon destruction (only if planet is a moon).
            if ($planet->isMoon()) {
                $availableMissions[] = [
                    'missionType' => 10,
                    'link' => route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 10]),
                    'name' => __('t_ingame.fleet.mission_destroy_moon'),
                ];
            }
        } else {
            // Deployment (only if own planet).
            $availableMissions[] = [
                'missionType' => 4,
                'link' => route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 4]),
                'name' => __('t_ingame.fleet.mission_deploy'),
            ];
        }

        return $availableMissions;
    }

    /**
     * Gets available actions for a planet.
     *
     * @param PlanetService $planet
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @param PhalanxService $phalanxService
     * @return array<string, bool|string>
     */
    private function getPlanetActions(PlanetService $planet, int $galaxy, int $system, int $position, PhalanxService $phalanxService): array
    {
        // Check if the current planet of the player has enough espionage probes and research level
        // to be able to spy on the target planet.
        $canEspionage = $this->playerService->planets->current()->getObjectAmount('espionage_probe') > 0 && $this->playerService->getResearchLevel('espionage_technology') > 0;

        // Check if current planet is a moon with sensor phalanx and target is in range
        // Note: Moons cannot be scanned (OGame rule)
        // Note: Cannot scan own planets
        // Note: Admin planets cannot be scanned
        $can_phalanx = false;
        $phalanx_inactive_reason = '';
        $current_planet = $this->playerService->planets->current();

        // Check if phalanx can be used: must be on moon, target must be planet, not own planet, not admin
        if ($current_planet->isMoon()
            && !$planet->isMoon()
            && $planet->getPlayer()?->getId() !== $this->playerService->getId()
            && !$planet->getPlayer()?->isAdmin()) {
            // All basic checks passed, now check phalanx level and range
            $phalanx_level = $current_planet->getObjectLevel('sensor_phalanx');
            if ($phalanx_level > 0) {
                $target_coordinate = new Coordinate($galaxy, $system, $position);
                $moon_coordinates = $current_planet->getPlanetCoordinates();
                $in_range = $phalanxService->canScanTarget(
                    $moon_coordinates->galaxy,
                    $moon_coordinates->system,
                    $phalanx_level,
                    $target_coordinate
                );

                if ($in_range) {
                    // Check deuterium
                    $has_deuterium = $phalanxService->hasEnoughDeuterium($current_planet->deuterium()->get());
                    if ($has_deuterium) {
                        $can_phalanx = true;
                    } else {
                        $phalanx_inactive_reason = __('t_ingame.galaxy.phalanx_no_deut');
                    }
                }
            }
        }

        // Check if buddy request can be sent:
        // - Must be foreign planet (not own)
        // - Target player must not be admin (can't send requests to admins)
        $canBuddyRequest = $planet->getPlayer()?->getId() !== $this->playerService->getId()
            && !$planet->getPlayer()?->isAdmin();

        // Check if missile attack is possible:
        // - Must be foreign planet (not own)
        // - Target must be within range (missiles = 0 is allowed: overlay shows disabled button)
        $canMissileAttack = false;
        $missileAttackLink = route('galaxy.index');

        if ($planet->getPlayer()?->getId() !== $this->playerService->getId()) {
            $currentPlanet = $this->playerService->planets->current();
            $missileRange = $this->playerService->getMissileRange();
            $targetCoordinate = new Coordinate($galaxy, $system, $position);
            $distance = $this->calculateSystemDistance($currentPlanet->getPlanetCoordinates(), $targetCoordinate);

            if ($distance <= $missileRange) {
                $canMissileAttack = true;
                $missileAttackLink = route('galaxy.missile-attack.overlay', [
                    'galaxy' => $galaxy,
                    'system' => $system,
                    'position' => $position,
                    'type' => $planet->getPlanetType()->value,
                ]);
            }
        }

        return [
            'canBeIgnored' => false,
            'canBuddyRequests' => $canBuddyRequest,
            'canEspionage' => $canEspionage,
            'canMissileAttack' => $canMissileAttack,
            'canPhalanx' => $can_phalanx || !empty($phalanx_inactive_reason),
            'phalanxActive' => $can_phalanx,
            'phalanxInactive' => !empty($phalanx_inactive_reason),
            'phalanxInactiveReason' => $phalanx_inactive_reason,
            'canSendProbes' => $canEspionage,
            'canWrite' => false,
            'discoveryUnlocked' => app(DiscoveryService::class)->unlocked($this->playerService) ? true : (string)__('t_galaxy.discovery.locked'),
            'missileAttackLink' => $missileAttackLink,
        ];
    }

    /**
     * Gets player information for the galaxy view.
     *
     * @param PlayerService $player
     * @return array<string, mixed>
     */
    private function getPlayerInfo(PlayerService $player): array
    {
        // Check if this is a foreign player (not self)
        $isForeignPlayer = $player->getId() !== $this->playerService->getId();

        // Check if target player is admin (cannot send buddy requests or ignore admins)
        $isTargetAdmin = $player->isAdmin();

        // Get player's highscore rank
        /** @var Highscore|null $highscore */
        $highscore = $player->getUser()->highscore;
        $playerRank = $highscore?->general_rank;

        // Calculate which page this player is on in the highscore (100 players per page)
        $highscorePage = $playerRank !== null ? (int)ceil($playerRank / 100) : 1;

        // Get player's alliance information
        $alliance = null;
        $allianceTag = null;
        $allianceName = null;
        $allianceData = null;

        if ($player->getUser()->alliance_id) {
            $alliance = Alliance::with(['highscore', 'members'])->find($player->getUser()->alliance_id);
            if ($alliance) {
                $allianceTag = $alliance->alliance_tag;
                $allianceName = $alliance->alliance_name;

                // Get member count
                $memberCount = $alliance->member_count;

                // Get highscore rank (default to general rank)
                $highscoreRank = $alliance->highscore->general_rank ?? '?';

                // Calculate which page this alliance is on in the highscore
                $highscorePage = $highscoreRank !== '?' ? (int)ceil($highscoreRank / 100) : 1;

                // Check if current player is in same alliance
                $isAllianceMember = $player->getUser()->alliance_id === $this->playerService->getUser()->alliance_id;

                $allianceData = [
                    'available' => true,
                    'allianceId' => $alliance->id,
                    'allianceTag' => $allianceTag,
                    'allianceName' => $allianceName,
                    'memberCount' => $memberCount,
                    'highscoreLink' => route('highscore.index', ['category' => 2, 'page' => $highscorePage]),
                    'highscoreTitle' => (string)$highscoreRank,
                    'infoPageLink' => route('alliance.index'),
                    'infoPageTitle' => __('t_ingame.galaxy.alliance_page'),
                    'allianceClassName' => $alliance->alliance_class !== null ? AllianceClass::tryFrom($alliance->alliance_class)?->getName() : null,
                    'allianceClassCss' => $alliance->alliance_class !== null ? AllianceClass::tryFrom($alliance->alliance_class)?->getMachineName() : null,
                    // Application link - show if alliance is open and player is not in an alliance
                    'applicationLink' => (!$this->playerService->getUser()->alliance_id && $alliance->is_open)
                        ? route('alliance.index', ['alliance_id' => $alliance->id])
                        : null,
                    'applicationTitle' => (!$this->playerService->getUser()->alliance_id && $alliance->is_open)
                        ? __('t_ingame.galaxy.apply')
                        : null,
                ];
            }
        }

        return [
            'actions' => [
                'alliance' => $allianceData ?? [
                    'available' => false,
                ],
                'buddies' => [
                    'available' => $isForeignPlayer && !$isTargetAdmin,
                    'playerId' => $player->getId(),
                    'link' => 'javascript:void(0);',
                    'title' => __('t_buddies.ui.buddy_request_to_player'),
                    'playerName' => $player->getUsername(),
                ],
                'ignore' => [
                    'available' => $isForeignPlayer && !$isTargetAdmin,
                    'playerId' => $player->getId(),
                    'link' => 'javascript:void(0);',
                    'title' => __('t_buddies.ui.ignore_player_title'),
                    'playerName' => $player->getUsername(),
                ],
                'support' => [
                    'available' => $isTargetAdmin,
                    'playerId' => $player->getId(),
                    'link' => 'javascript:void(0);', // TODO: Implement proper support contact link when messaging system is ready
                    'title' => __('t_ingame.galaxy.contact_support'),
                    'playerName' => $player->getUsername(),
                ],
                'highscore' => [
                    'available' => $playerRank !== null,
                    'rank' => $playerRank,
                    'title' => __('t_ingame.galaxy.ranking'),
                    'link' => route('highscore.index', ['category' => 1, 'page' => $highscorePage]),
                ],
                'message' => [
                    'available' => $isForeignPlayer && !$isTargetAdmin,
                    'disabledChatBar' => false,
                    'title' => __('t_ingame.highscore.write_message'),
                    'link' => 'javascript:void(0);',
                    'playerId' => $player->getId(),
                ],
            ],
            'playerId' => $player->getId(),
            'playerName' => $player->getUsername(),
            'isAdmin' => $player->isAdmin(),
            'isInactive' => $player->isInactive(),
            'isLongInactive' => $player->isLongInactive(),
            'isNewbie' => $player->isNewbie($this->playerService),
            'isStrong' => $player->isStrong($this->playerService),
            'isOnVacation' => $player->isInVacationMode(),
            'allianceId' => $alliance?->id,
            'allianceTag' => $allianceTag,
            'allianceName' => $allianceName,
            'isAllianceMember' => $alliance !== null && $player->getUser()->alliance_id === $this->playerService->getUser()->alliance_id,

            'isBanned' => $player->isBanned(),
            // Not implemented yet:
            //'isHonorableTarget' => $player->isHonorableTarget(),
            //'isOutlaw' => $player->isOutlaw(),
        ];
    }

    /**
     * Creates a row for an empty space in the galaxy view.
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @return array<string, mixed>
     */
    private function createEmptySpaceRow(int $galaxy, int $system, int $position): array
    {
        $planet_description = $this->planetServiceFactory->getPlanetDescription(new Coordinate($galaxy, $system, $position));
        $has_colonize_ship = $this->playerService->planets->current()->getObjectAmount('colony_ship') > 0;
        $colonize_ship_message = "<br><div><img src='/img/galaxy/activity.gif' />" . __('t_galaxy.mission.colonize.no_ship') . "</div>";

        $astrophysicsLevel = $this->playerService->getResearchLevel('astrophysics');
        $canColonizePosition = $this->playerService->canColonizePosition($position);
        $usedFleetSlots = $this->playerService->getFleetSlotsInUse();
        $maximumFleetSlots = $this->playerService->getFleetSlotsMax();
        $canFly = $usedFleetSlots < $maximumFleetSlots;
        $hasAdmiral = $this->playerService->hasAdmiral();

        $description = __('t_galaxy.mission.colonize.name') . "<br>{$planet_description}";
        if (!$has_colonize_ship) {
            $description .= $colonize_ship_message;
        }
        if ($astrophysicsLevel === 0 || !$canColonizePosition) {
            $description .= '<br>' . __('t_ingame.galaxy.astro_required');
        }
        if (!$canFly) {
            $description .= '<br>' . __('t_ingame.fleet.no_free_slots');
            if (!$hasAdmiral) {
                $description .= '<br>' . __('t_ingame.galaxy.hire_admiral');
            }
        }

        $canColonize = $has_colonize_ship
            && $astrophysicsLevel > 0
            && $canColonizePosition
            && $canFly;

        // Check if the current planet already has a pending move.
        $planetMoveService = app(PlanetMoveService::class);
        $activeMove = $planetMoveService->getActiveMoveForPlanet($this->playerService->planets->current());
        $planetMovePossible = $activeMove === null;

        $missions_available = [
            [
                'missionType' => 0,
                'planetMovePossible' => $planetMovePossible,
                'moveAction' => 'prepareMove',
                'moveLink' => route('planetMove.move'),
                'galaxyLink' => route('galaxy.index', ['galaxy' => $galaxy, 'system' => $system]),
                'title' => __('t_ingame.galaxy.relocate_action')
            ],
            [
                'missionType' => 7,
                'link' => $canColonize ? "/fleet?galaxy={$galaxy}&system={$system}&position={$position}&type=1&mission=7" : '#',
                'description' => $description,
            ]
        ];

        // A debris field without a planet (left by a battle at an anomaly, or by a planet that is gone).
        $planets = [];
        $debrisField = app(DebrisFieldService::class);
        if ($debrisField->loadForCoordinates(new Coordinate($galaxy, $system, $position)) && $debrisField->getResources()->any()) {
            $planets[] = $this->createDebrisFieldArray($debrisField);
        }

        return [
            'actions' => [],
            'availableMissions' => $missions_available,
            'galaxy' => $galaxy,
            'planets' => $planets,
            'player' => [
                'playerId' => 99999,
                'playerName' => __('t_ingame.fleet.deep_space')
            ],
            'playerId' => 99999,
            'playerName' => __('t_ingame.fleet.deep_space'),
            'position' => $position,
            'positionFilters' => 'empty_filter',
            'system' => $system
        ];
    }

    /**
     * Creates a row for the expedition position (16) with debris field if it exists.
     * Only visible to Discoverer class.
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @return array<string, mixed>
     */
    private function createExpeditionDebrisRow(int $galaxy, int $system, int $position): array
    {
        // Check if there's a debris field at position 16
        $debrisField = app(DebrisFieldService::class);
        $debrisFieldExists = $debrisField->loadForCoordinates(new Coordinate($galaxy, $system, $position));

        // For expedition debris (position 16), the JavaScript expects 'planets' to be a single debris field object,
        // not an array. This is different from normal positions where 'planets' is an array.
        $debrisFieldObject = null;
        if ($debrisFieldExists && $debrisField->getResources()->any()) {
            $debrisFieldObject = $this->createDebrisFieldArray($debrisField);
        }

        return [
            'actions' => [],
            'availableMissions' => [],
            'galaxy' => $galaxy,
            'planets' => $debrisFieldObject,
            'player' => [
                'playerId' => 99999,
                'playerName' => __('t_ingame.fleet.deep_space')
            ],
            'playerId' => 99999,
            'playerName' => __('t_ingame.fleet.deep_space'),
            'position' => $position,
            'positionFilters' => 'expedition_debris',
            'system' => $system
        ];
    }

    /**
     * Handles AJAX requests for the galaxy view.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param PlanetServiceFactory $planetServiceFactory
     * @param PhalanxService $phalanxService
     * @return JsonResponse
     */
    public function ajax(Request $request, PlayerService $player, PlanetServiceFactory $planetServiceFactory, PhalanxService $phalanxService): JsonResponse
    {
        $this->playerService = $player;
        $this->planetServiceFactory = $planetServiceFactory;

        if ($player->isInVacationMode()) {
            return response()->json([
                'success' => false,
                'error' => __('t_ingame.galaxy.vacation_error'),
            ], 403);
        }

        $planet = $player->planets->current();
        $galaxy = $request->input('galaxy');
        $system = $request->input('system');
        if ((int)$galaxy !== $planet->getPlanetCoordinates()->galaxy) {
            resolve(UniverseRewardsService::class)->track($player->getId(), 'view_other_galaxy');
        }
        $galaxyContent = $this->getGalaxyArray($galaxy, $system, $player, $planetServiceFactory, $phalanxService);
        $slotsColonized = $this->calculateColonizedSlots($galaxyContent);

        // Check if current planet is a moon with sensor phalanx
        $can_system_phalanx = false;
        if ($planet->isMoon()) {
            $phalanx_level = $planet->getObjectLevel('sensor_phalanx');
            $can_system_phalanx = $phalanx_level > 0;
        }

        $usedFleetSlots = $player->getFleetSlotsInUse();
        $maximumFleetSlots = $player->getFleetSlotsMax();

        return response()->json([
            'components' => [],
            'filterSettings' => [],
            'lifeformEnabled' => true,
            'newAjaxToken' => csrf_token(),
            'reservedPositions' => $this->getReservedPositions($galaxy, $system),
            'success' => true,
            'system' => [
                'availableMissiles' => $planet->getObjectAmount('interplanetary_missile'),
                'availablePathfinders' => $planet->getObjectAmount('pathfinder'),
                'availableProbes' => $planet->getObjectAmount('espionage_probe'),
                'availableRecyclers' => $planet->getObjectAmount('recycler'),
                'canColonize' => $player->getResearchLevel('astrophysics') > 0,
                'canExpedition' => true,
                'canFly' => $usedFleetSlots < $maximumFleetSlots,
                'canSendSystemDiscovery' => app(DiscoveryService::class)->unlocked($player),
                'canSwitchGalaxy' => true,
                'canSystemEspionage' => false,
                'canSystemPhalanx' => $can_system_phalanx,
                'currentPlanetId' => $planet->getPlanetId(),
                'deuteriumInDebris' => true,
                'galaxy' => $galaxy,
                'system' => $system,
                'galaxyContent' => $galaxyContent,
                'hasAdmiral' => $player->hasAdmiral(),
                'hasBirthdayPlanet' => false,
                'isOutlaw' => false,
                'maximumFleetSlots' => $maximumFleetSlots,
                'playerId' => $player->getId(),
                'settingsProbeCount' => 3,
                'showOutlawWarning' => true,
                'slotsColonized' => $slotsColonized,
                'switchGalaxyDeuteriumCosts' => 10,
                'toGalaxyLink' => route('galaxy.index', ['galaxy' => $galaxy, 'system' => $system]),
                'usedFleetSlots' => $usedFleetSlots,
            ],
            'orionAnomalies' => $this->getOrionAnomalies((int)$galaxy, (int)$system, $player),
        ]);
    }

    /**
     * Anomalies in space in a system (Orion). Everyone sees them (live); the owner gets a link to send
     * a fleet from the IAS page. How the live galaxy row looks has not been captured.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getOrionAnomalies(int $galaxy, int $system, PlayerService $player): array
    {
        if (!app(SettingsService::class)->orionEnabled()) {
            return [];
        }

        $anomalies = [];
        foreach (app(AnomalyService::class)->getInSpaceInSystem($galaxy, $system) as $anomaly) {
            $own = $anomaly->user_id === $player->getId();
            $wavesLeft = $anomaly->waveRows()->where('processed', false)->count();
            $anomalies[] = [
                'position' => $anomaly->position,
                'name' => __('t_orion.galaxy_anomaly'),
                'level' => $anomaly->level,
                'title' => $anomaly->getTypeName(),
                'stars' => $anomaly->stars,
                'pvp' => (bool)$anomaly->pvp,
                'waves' => $anomaly->waves,
                'wavesLeft' => $wavesLeft,
                'owner' => User::where('id', $anomaly->user_id)->value('username') ?? '',
                // Listed rewards for the owner (Control Centre and class bonus as the owner has them).
                'rewards' => $own ? $this->formatAnomalyRewards($player, $anomaly) : null,
                'own' => $own,
                // The fleet page on the anomaly with Anomaly Encounter, as Reinforce Mission.
                'sendFleetLink' => $own ? route('fleet.index', ['galaxy' => $anomaly->galaxy, 'system' => $anomaly->system, 'position' => $anomaly->position, 'type' => PlanetType::DeepSpace->value, 'mission' => OrionConstants::MISSION_ANOMALY_ENCOUNTER]) : null,
                'sendFleetLabel' => __('t_orion.send_fleet'),
            ];
        }

        return $anomalies;
    }

    /**
     * Listed anomaly rewards as text for the galaxy tooltip, e.g. "Crystal ≈43,016,882".
     */
    private function formatAnomalyRewards(PlayerService $player, Anomaly $anomaly): string
    {
        $scanner = app(AnomalyScannerService::class);
        $rewards = $scanner->getShownRewards($player, $anomaly->getPossibleRewards(), (bool)$anomaly->pvp);

        $parts = [];
        foreach (['metal', 'crystal', 'deuterium'] as $resource) {
            if ($rewards->{$resource}->get() > 0) {
                $parts[] = __('t_orion.' . $resource) . ' ≈' . AppUtil::formatNumber($rewards->{$resource}->get());
            }
        }

        $waveFleets = [];
        foreach ($anomaly->waveRows()->get() as $wave) {
            if ($wave->npc_fleet !== null) {
                $waveFleets[$wave->wave] = $wave->npc_fleet;
            }
        }
        $ships = $scanner->getShownShipRange($player->getId(), $waveFleets, (float)$anomaly->ship_share);
        if ($ships !== null) {
            $parts[] = __('t_orion.random_ships', ['min' => AppUtil::formatNumber($ships['min']), 'max' => AppUtil::formatNumber($ships['max'])]);
        }

        return implode(', ', $parts);
    }

    /**
     * Get the activity status of the planet based on the last update time.
     *
     * @param PlanetService $planet
     * @return array{
     *     idleTime: int|null,
     *     showActivity: int|bool,
     *     showMinutes: bool
     * }
     */
    private function getPlanetActivityStatus(PlanetService $planet): array
    {
        $lastActivity = $planet->getMinutesSinceLastUpdate();

        $result = [
            'showMinutes' => true, // TODO need to use the player option (Detailed activity display)
        ];

        if ($lastActivity > 60) {
            $result['idleTime'] = null;
            $result['showActivity'] = false;
        } elseif ($lastActivity >= 15) {
            $result['idleTime'] = $lastActivity;
            $result['showActivity'] = 60;
        } else {
            $result['idleTime'] = null;
            $result['showActivity'] = 15;
        }

        return $result;
    }

    /**
     * Calculate the number of colonized slots in the galaxy.
     *
     * @param array<int, array<string, mixed>> $galaxyContent
     * @return int
     */
    private function calculateColonizedSlots(array $galaxyContent): int
    {
        $slotsColonized = 0;

        foreach ($galaxyContent as $record) {
            if (!empty($record['planets'])) {
                $activePlanets = array_filter($record['planets'], function ($planet) {
                    return empty($planet['isDestroyed']) && !empty($planet['playerId']);
                });
                $slotsColonized += count($activePlanets);
            }
        }

        return $slotsColonized;
    }

    /**
     * Get reserved positions for a galaxy+system (positions with pending planet moves).
     *
     * @param int $galaxy
     * @param int $system
     * @return array<int, array<string, mixed>>
     */
    private function getReservedPositions(int $galaxy, int $system): array
    {
        $planetMoveService = app(PlanetMoveService::class);
        $activeMoves = $planetMoveService->getActiveMovesForSystem($galaxy, $system);

        $reserved = [];
        foreach ($activeMoves as $move) {
            $planet = Planet::find($move->planet_id);
            $reserved[$move->target_position] = [
                'isReserved' => true,
                'user_id' => $planet?->user_id,
                'cooldown' => max(0, $move->time_arrive - time()),
            ];
        }

        return $reserved;
    }

    /**
     * Shows the missile attack overlay.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param PlanetServiceFactory $planetServiceFactory
     * @return View
     */
    public function missileAttackOverlay(Request $request, PlayerService $player, PlanetServiceFactory $planetServiceFactory): View
    {
        $this->playerService = $player;
        $this->planetServiceFactory = $planetServiceFactory;

        // Get target coordinates from request
        $galaxy = (int)$request->input('galaxy');
        $system = (int)$request->input('system');
        $position = (int)$request->input('position');
        $type = (int)$request->input('type', PlanetType::Planet->value);

        $data = [
            'galaxy' => $galaxy,
            'system' => $system,
            'position' => $position,
            'type' => $type,
            'target_coords' => "$galaxy:$system:$position",
            'target_planet_name' => '',
            'target_player_name' => '',
            'available_missiles' => 0,
            'missile_range' => 0,
            'target_abm_count' => 0,
            'error' => null,
        ];

        // Get current planet and missile info
        $currentPlanet = $player->planets->current();
        $data['available_missiles'] = $currentPlanet->getObjectAmount('interplanetary_missile');
        $data['missile_range'] = $player->getMissileRange();

        // Load target planet
        $targetCoordinate = new Coordinate($galaxy, $system, $position);
        $targetPlanetType = PlanetType::from($type);
        $targetPlanet = $planetServiceFactory->makeForCoordinate($targetCoordinate, true, $targetPlanetType);

        if ($targetPlanet === null) {
            $data['error'] = __('Target planet does not exist');
            return view('ingame.galaxy.missileattack', $data);
        }

        // Check if target is own planet
        if ($currentPlanet->getPlayer()?->equals($targetPlanet->getPlayer())) {
            $data['error'] = __('You cannot attack your own planet');
            return view('ingame.galaxy.missileattack', $data);
        }

        // Check if target is within range
        $distance = $this->calculateSystemDistance($currentPlanet->getPlanetCoordinates(), $targetCoordinate);
        if ($distance > $data['missile_range']) {
            $data['error'] = __('Target is out of missile range');
            return view('ingame.galaxy.missileattack', $data);
        }

        // Get target info
        $data['target_planet_name'] = $targetPlanet->getPlanetName();
        $data['target_player_name'] = $targetPlanet->getPlayer()?->getUsername() ?? '';

        // Get ABM count for warning
        $targetAbmCount = $targetPlanet->getObjectAmount('anti_ballistic_missile');

        // If target is a moon, also count parent planet's ABMs
        if ($targetPlanet->isMoon()) {
            $parentPlanet = $planetServiceFactory->makeForCoordinate($targetCoordinate, true, PlanetType::Planet);
            if ($parentPlanet !== null) {
                $targetAbmCount += $parentPlanet->getObjectAmount('anti_ballistic_missile');
            }
        }

        $data['target_abm_count'] = $targetAbmCount;

        $flightTime = resolve(CoordinateDistanceCalculator::class)->getMissileFlightDuration($currentPlanet->getPlanetCoordinates(), $targetCoordinate);
        $arrivalTime = (int)Date::now()->timestamp + $flightTime;

        $data['flight_duration'] = $flightTime;
        $data['flight_duration_formatted'] = AppUtil::formatTimeDuration($flightTime);
        $data['arrival_time'] = date('d.m.y H:i:s', $arrivalTime);

        return view('ingame.galaxy.missileattack', $data);
    }

    /**
     * Handles missile attack submission.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param PlanetServiceFactory $planetServiceFactory
     * @return JsonResponse
     */
    public function missileAttack(Request $request, PlayerService $player, PlanetServiceFactory $planetServiceFactory): JsonResponse
    {
        $this->playerService = $player;
        $this->planetServiceFactory = $planetServiceFactory;

        // Validate input
        $validated = $request->validate([
            'galaxy' => 'required|integer|min:1',
            'system' => 'required|integer|min:1',
            'position' => 'required|integer|min:1|max:15',
            'type' => 'required|integer',
            'missile_count' => 'required|integer|min:0',
            'target_priority' => 'required|integer|min:0|max:7',
        ]);

        $galaxy = $validated['galaxy'];
        $system = $validated['system'];
        $position = $validated['position'];
        $type = $validated['type'];
        $missileCount = $validated['missile_count'];
        $targetPriority = $validated['target_priority'];

        // Get current planet
        $currentPlanet = $player->planets->current();

        // Check if player has enough missiles
        $availableMissiles = $currentPlanet->getObjectAmount('interplanetary_missile');
        if ($missileCount === 0 || $availableMissiles === 0) {
            return response()->json([
                'success' => false,
                'error' => __('t_ingame.galaxy.insufficient_range'),
                'close_overlay' => true,
            ], 400);
        }
        if ($missileCount > $availableMissiles) {
            return response()->json([
                'success' => false,
                'error' => __('t_ingame.galaxy.not_enough_missiles'),
            ], 400);
        }

        // Load target planet
        $targetCoordinate = new Coordinate($galaxy, $system, $position);
        $targetPlanetType = PlanetType::from($type);
        $targetPlanet = $planetServiceFactory->makeForCoordinate($targetCoordinate, true, $targetPlanetType);

        if ($targetPlanet === null) {
            return response()->json([
                'success' => false,
                'error' => __('Target planet does not exist'),
            ], 400);
        }

        // Check if target is own planet
        if ($currentPlanet->getPlayer()?->equals($targetPlanet->getPlayer())) {
            return response()->json([
                'success' => false,
                'error' => __('You cannot attack your own planet'),
            ], 403);
        }

        // Check range
        $missileRange = $player->getMissileRange();
        $distance = $this->calculateSystemDistance($currentPlanet->getPlanetCoordinates(), $targetCoordinate);
        if ($distance > $missileRange) {
            return response()->json([
                'success' => false,
                'error' => __('Target is out of missile range'),
            ], 400);
        }

        $flightTime = resolve(CoordinateDistanceCalculator::class)->getMissileFlightDuration($currentPlanet->getPlanetCoordinates(), $targetCoordinate);

        // Create fleet mission
        $mission = new FleetMission();
        $mission->user_id = $player->getId();
        $mission->planet_id_from = $currentPlanet->getPlanetId();
        $mission->planet_id_to = $targetPlanet->getPlanetId();
        $mission->galaxy_from = $currentPlanet->getPlanetCoordinates()->galaxy;
        $mission->system_from = $currentPlanet->getPlanetCoordinates()->system;
        $mission->position_from = $currentPlanet->getPlanetCoordinates()->position;
        $mission->galaxy_to = $galaxy;
        $mission->system_to = $system;
        $mission->position_to = $position;
        $mission->type_from = $currentPlanet->getPlanetType()->value;
        $mission->type_to = $type;
        $mission->mission_type = 10; // Missile attack mission
        // Use the application clock (as fleet dispatch does), so mission times follow Carbon in tests.
        $now = (int)Date::now()->timestamp;
        $mission->time_departure = $now;
        $mission->time_arrival = $now + $flightTime;
        $mission->canceled = 0;
        $mission->processed = 0;

        // Store missile count and priority in dedicated columns
        $mission->interplanetary_missile = $missileCount;
        $mission->target_priority = $targetPriority;

        // Save mission
        $mission->save();

        // Remove missiles from planet
        $currentPlanet->removeUnit('interplanetary_missile', $missileCount);
        $currentPlanet->save();

        Log::info('Missile Attack Launched', [
            'player_id' => $player->getId(),
            'mission_id' => $mission->id,
            'from' => $currentPlanet->getPlanetCoordinates()->asString(),
            'to' => "$galaxy:$system:$position",
            'missile_count' => $missileCount,
            'target_priority' => $targetPriority,
            'flight_time' => $flightTime,
        ]);

        return response()->json([
            'success' => true,
            'message' => __('Missiles launched successfully!'),
            'mission_id' => $mission->id,
            'arrival_time' => $mission->time_arrival,
        ]);
    }

    /**
     * Calculate distance in systems between two coordinates.
     *
     * @param Coordinate $from
     * @param Coordinate $to
     * @return int
     */
    private function calculateSystemDistance(Coordinate $from, Coordinate $to): int
    {
        // Same galaxy only, with system wrap-around.
        return resolve(CoordinateDistanceCalculator::class)->getMissileSystemDistance($from, $to);
    }

    /**
     * Send an Exploration Ship to one position (the DNA icon of the galaxy view).
     */
    public function discover(Request $request, PlayerService $player, DiscoveryService $discovery): JsonResponse
    {
        $target = new Coordinate((int)$request->input('galaxy'), (int)$request->input('system'), (int)$request->input('position'));
        $from = $player->planets->current();
        try {
            $discovery->send($player, $from, $target);
            $success = true;
            $message = __('t_ingame.galaxy.discovery_success');
        } catch (RuntimeException $e) {
            $success = false;
            $message = $e->getMessage();
        }

        return response()->json([
            'response' => [
                'success' => $success,
                'message' => $message,
                'coordinates' => ['galaxy' => $target->galaxy, 'system' => $target->system, 'position' => $target->position],
                'discovery' => $this->discoveryInfo($player, $discovery, $from, $target),
            ],
            'newAjaxToken' => csrf_token(),
        ]);
    }

    /**
     * Send Exploration Ships to every possible position of a system.
     */
    public function discoverSystem(Request $request, PlayerService $player, DiscoveryService $discovery): JsonResponse
    {
        $galaxy = (int)$request->input('galaxy');
        $system = (int)$request->input('system');
        $from = $player->planets->current();
        $sent = $discovery->unlocked($player) ? $discovery->sendSystem($player, $from, $galaxy, $system) : [];

        return response()->json([
            'response' => [
                'success' => $sent !== [],
                'message' => $sent !== [] ? __('t_ingame.galaxy.discovery_success') : __('t_ingame.galaxy.discovery_unavailable'),
                'shipsSent' => count($sent),
                'sentToCoordinates' => array_map(fn (int $p): array => ['galaxy' => $galaxy, 'system' => $system, 'position' => $p], $sent),
                'discovery' => $this->discoveryInfo($player, $discovery, $from, new Coordinate($galaxy, $system, 1)),
            ],
            'newAjaxToken' => csrf_token(),
        ]);
    }

    /**
     * @return array{canSendDiscovery: true|string, discoveryCount: string, galaxyHeader: array{LOCA_GALAXY_LIFEFORM_DISCOVERY_COUNT: string}}
     */
    private function discoveryInfo(PlayerService $player, DiscoveryService $discovery, PlanetService $from, Coordinate $target): array
    {
        $user = $player->getUser()->fresh() ?? $player->getUser();
        $allowance = $discovery->allowance($user);
        // Whether another position could still be explored (the target itself is then on cooldown).
        $canSend = match (true) {
            $allowance['used'] >= $allowance['total'] => (string)__('t_ingame.galaxy.discovery_none_left'),
            $player->getFleetSlotsInUse() >= $player->getFleetSlotsMax() => (string)__('t_ingame.galaxy.discovery_fleet_slots'),
            default => true,
        };

        return [
            'canSendDiscovery' => $canSend,
            'discoveryCount' => $discovery->counter($user),
            'galaxyHeader' => ['LOCA_GALAXY_LIFEFORM_DISCOVERY_COUNT' => __('t_ingame.galaxy.discoveries') . ': ' . $allowance['used'] . '/' . $allowance['total']],
        ];
    }

    /**
     * System espionage (Warriors alliance class): probes to every matching target of the system.
     */
    public function spySystem(Request $request, PlayerService $player, SystemEspionageService $espionage): JsonResponse
    {
        $galaxy = (int)$request->input('galaxy');
        $system = (int)$request->input('system');
        try {
            $sent = $espionage->send($player, $player->planets->current(), $galaxy, $system, [
                'probes' => (int)$request->input('probes', $player->getEspionageProbesAmount() ?? 1),
                'bodies' => (string)$request->input('bodies', 'planets'),
                'hours' => max(0, (int)$request->input('hours', 0)),
                'activity' => (string)$request->input('activity', 'all'),
            ]);
            $message = $sent === [] ? __('t_ingame.galaxy.system_espionage_none') : __('t_ingame.galaxy.system_espionage_sent', ['count' => count($sent)]);
            $success = $sent !== [];
        } catch (RuntimeException $e) {
            $sent = [];
            $message = $e->getMessage();
            $success = false;
        }

        return response()->json(['response' => ['success' => $success, 'message' => $message, 'sentToCoordinates' => $sent], 'newAjaxToken' => csrf_token()]);
    }
}
