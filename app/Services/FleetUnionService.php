<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\FleetUnion;
use OGame\Models\FleetUnionInvite;
use OGame\Models\User;

/**
 * Class FleetUnionService.
 *
 * Handles fleet union creation and management for ACS Attack missions.
 *
 * @package OGame\Services
 */
class FleetUnionService
{
    /**
     * Maximum delay percentage (30% of remaining time).
     */
    private const MAX_DELAY_PERCENTAGE = 0.30;

    /**
     * FleetUnionService constructor.
     */
    public function __construct(
        private readonly BuddyService $buddyService,
        private readonly AllianceService $allianceService,
    ) {
    }

    /**
     * Create a new fleet union from an existing attack mission.
     *
     * @param FleetMission $mission The initial attack mission to convert to a union
     * @param string|null $name Optional name for the union
     * @return FleetUnion
     * @throws Exception
     */
    public function createUnion(FleetMission $mission, string|null $name = null): FleetUnion
    {
        return DB::transaction(function () use ($mission, $name): FleetUnion {
            $this->lockMission($mission);

            return $this->createUnionLocked($mission, $name);
        }, 3);
    }

    /**
     * Lock the fleet for the rest of the transaction and reload it, then check that it can start or join a union: an
     * attack on its way to a planet or moon that is in no union yet.
     *
     * @throws Exception
     */
    private function lockMission(FleetMission $mission): void
    {
        $current = FleetMission::whereKey($mission->id)->lockForUpdate()->first();
        if ($current === null) {
            throw new Exception(__('t_acs.error_mission_not_found'));
        }
        $mission->setRawAttributes($current->getAttributes(), true);
        $mission->setRelations([]);

        if (!in_array($mission->mission_type, [1, 2], true)) {
            throw new Exception(__('t_acs.error_invalid_mission_type'));
        }

        // A return trip keeps the mission type, but flies home.
        if ($mission->parent_id !== null || $mission->processed || $mission->canceled || $mission->time_arrival <= (int)Date::now()->timestamp) {
            throw new Exception(__('t_acs.error_mission_not_active'));
        }

        // The slot 1 fleet fights the union's battle: a fleet that changed its slot or union would leave it without one.
        if ($mission->isInUnion()) {
            throw new Exception(__('t_acs.error_already_in_union'));
        }

        // An attack on an anomaly in deep space is fought by each fleet alone.
        if (!self::isUnionTarget((int)$mission->type_to)) {
            throw new Exception(__('t_acs.error_invalid_target'));
        }
    }

    /**
     * Whether fleets can attack this type of target (PlanetType value) together.
     */
    public static function isUnionTarget(int $planetType): bool
    {
        return in_array($planetType, [PlanetType::Planet->value, PlanetType::Moon->value], true);
    }

    private function createUnionLocked(FleetMission $mission, string|null $name): FleetUnion
    {
        // Create the union
        $union = FleetUnion::create([
            'user_id' => $mission->user_id,
            'name' => $name,
            'galaxy_to' => $mission->galaxy_to,
            'system_to' => $mission->system_to,
            'position_to' => $mission->position_to,
            'planet_type_to' => $mission->type_to,
            'time_arrival' => $mission->time_arrival,
            'max_fleets' => 16,
            'max_players' => 5,
        ]);

        // Link the mission to the union and convert to ACS Attack
        $mission->union_id = $union->id;
        $mission->union_slot = 1; // Initiator always gets slot 1
        $mission->mission_type = 2; // Convert to ACS Attack
        $mission->save();

        return $union;
    }

    /**
     * Join an existing union with a fleet mission.
     *
     * @param FleetUnion $union The union to join
     * @param FleetMission $mission The fleet mission joining the union
     * @return void
     * @throws Exception
     */
    public function joinUnion(FleetUnion $union, FleetMission $mission): void
    {
        DB::transaction(function () use ($union, $mission): void {
            // The union's row lock serialises joins and recalls, so slots stay unique and the limits hold. Always the
            // union before its fleets (see FleetMissionService::cancelMission()).
            $current = FleetUnion::whereKey($union->id)->lockForUpdate()->first();
            if ($current === null) {
                throw new Exception(__('t_acs.error_not_found'));
            }
            $union->setRawAttributes($current->getAttributes(), true);
            $union->setRelations([]);
            $this->lockMission($mission);

            // The battle can be in progress in another request: join only while the fleet that fights it is underway.
            $initiatorUnderway = $union->activeFleetMissions()->lockForUpdate()->get()->contains('union_slot', 1);
            if (!$initiatorUnderway || $union->getRemainingTime() === 0) {
                throw new Exception(__('t_acs.error_mission_not_active'));
            }

            $this->joinUnionLocked($union, $mission);
        }, 3);
    }

    /**
     * @throws Exception
     */
    private function joinUnionLocked(FleetUnion $union, FleetMission $mission): void
    {
        // Validate union hasn't reached max fleets
        if ($union->hasReachedMaxFleets()) {
            throw new Exception(__('t_acs.error_max_fleets_reached'));
        }

        // Validate union hasn't reached max players (if this is a new player)
        $isNewPlayer = !$union->activeFleetMissions()
            ->where('user_id', $mission->user_id)
            ->exists();

        if ($isNewPlayer && $union->hasReachedMaxPlayers()) {
            throw new Exception(__('t_acs.error_max_players_reached'));
        }

        // Validate player is ally or buddy of union creator
        $creatorUserId = $union->user_id;
        $joiningUserId = $mission->user_id;

        if (!$this->isAllyOrBuddy($creatorUserId, $joiningUserId)) {
            throw new Exception(__('t_acs.error_not_buddy_or_ally'));
        }

        // Only the union's creator and the players they invited can join.
        if ($creatorUserId !== $joiningUserId
            && !FleetUnionInvite::where('fleet_union_id', $union->id)->where('user_id', $joiningUserId)->exists()) {
            throw new Exception(__('t_acs.error_not_invited'));
        }

        // Validate fleet targets the same location as the union
        if ($mission->galaxy_to !== $union->galaxy_to
            || $mission->system_to !== $union->system_to
            || $mission->position_to !== $union->position_to
            || $mission->type_to !== $union->planet_type_to) {
            throw new Exception(__('t_ingame.fleet.err_union_target_mismatch'));
        }

        // Validate fleet can arrive within delay limit
        $maxArrival = $union->time_arrival + $this->getMaxDelayTime($union);
        if ($mission->time_arrival > $maxArrival) {
            throw new Exception(__('t_acs.error_exceeds_delay_limit'));
        }

        // Get next available slot
        $nextSlot = $union->activeFleetMissions()->max('union_slot') + 1;

        // Link mission to union
        $mission->union_id = $union->id;
        $mission->union_slot = $nextSlot;
        $mission->mission_type = 2; // ACS Attack

        // Adjust arrival time to match union (if fleet arrives earlier)
        if ($mission->time_arrival < $union->time_arrival) {
            $mission->time_arrival = $union->time_arrival;
        } else {
            // Fleet arrives later - update union arrival time (within delay limit)
            $union->time_arrival = $mission->time_arrival;
            $union->save();

            // Also sync all existing union members to the new (later) arrival time.
            // The mission itself has not been saved yet (union_id not in DB), so
            // activeFleetMissions() only returns already-joined missions.
            $union->activeFleetMissions()->update(['time_arrival' => $mission->time_arrival]);
        }

        $mission->save();
    }

    /**
     * Get the maximum delay time allowed for joining fleets.
     * This is 30% of the remaining flight time.
     *
     * @param FleetUnion $union
     * @return int Delay time in seconds
     */
    public function getMaxDelayTime(FleetUnion $union): int
    {
        $remainingTime = $union->getRemainingTime();
        return (int) floor($remainingTime * self::MAX_DELAY_PERCENTAGE);
    }

    /**
     * Handle a fleet being recalled from a union.
     *
     * @param FleetMission $mission The mission being recalled
     * @return void
     */
    public function handleFleetRecall(FleetMission $mission): void
    {
        if (!$mission->isInUnion()) {
            return;
        }

        // Locked as in joinUnion(), so no fleet joins while the slots are renumbered or the union is deleted.
        $union = FleetUnion::whereKey($mission->union_id)->lockForUpdate()->first();

        // Remove from union and revert to regular attack
        $mission->union_id = null;
        $mission->union_slot = null;
        $mission->mission_type = 1;
        $mission->save();

        if ($union === null) {
            return;
        }

        // Check if union is now empty
        if ($union->activeFleetMissions()->lockForUpdate()->count() === 0) {
            // Delete the empty union
            $union->delete();
            return;
        }

        // Compact remaining slots: renumber by current slot order starting from 1
        $remainingMissions = $union->activeFleetMissions()
            ->orderBy('union_slot')
            ->lockForUpdate()
            ->get();

        $slot = 1;
        foreach ($remainingMissions as $remainingMission) {
            if ($remainingMission->union_slot !== $slot) {
                $remainingMission->union_slot = $slot;
                $remainingMission->save();
            }
            $slot++;
        }

        // Update union ownership to the new slot 1 fleet's owner
        $newInitiator = $union->activeFleetMissions()->where('union_slot', 1)->first();
        if ($newInitiator !== null && $union->user_id !== $newInitiator->user_id) {
            $union->user_id = $newInitiator->user_id;
            $union->save();
        }
    }

    /**
     * Check if a player can join a union (ally/buddy of creator).
     * Used for UI filtering to show available unions.
     *
     * @param FleetUnion $union
     * @param int $playerId
     * @return bool
     */
    public function canPlayerJoinUnion(FleetUnion $union, int $playerId): bool
    {
        return $this->isAllyOrBuddy($union->user_id, $playerId);
    }

    /**
     * Check if two players are allies or buddies.
     *
     * @param int $userId1
     * @param int $userId2
     * @return bool
     */
    public function isAllyOrBuddy(int $userId1, int $userId2): bool
    {
        // Same player is always allowed
        if ($userId1 === $userId2) {
            return true;
        }

        // Check if buddies
        if ($this->buddyService->areBuddies($userId1, $userId2)) {
            return true;
        }

        // Check if in same alliance
        if ($this->allianceService->arePlayersInSameAlliance($userId1, $userId2)) {
            return true;
        }

        return false;
    }

    /**
     * The players a player can invite to an ACS attack, as the invite window's two tabs list them: their buddies and
     * their alliance's members (other than themselves), each sorted by name and with whether they are online.
     *
     * @param int $userId
     * @return array{buddies: list<array{name: string, online: bool}>, alliance: list<array{name: string, online: bool}>}
     */
    public function inviteCandidateLists(int $userId): array
    {
        $buddyIds = [];
        foreach ($this->buddyService->getBuddies($userId) as $request) {
            $buddyIds[] = $request->sender_user_id === $userId ? $request->receiver_user_id : $request->sender_user_id;
        }
        $allianceIds = [];
        $allianceId = User::whereKey($userId)->value('alliance_id');
        if ($allianceId !== null) {
            foreach ($this->allianceService->getAllianceMembers((int)$allianceId) as $member) {
                $allianceIds[] = $member->user_id;
            }
        }
        $list = function (array $ids) use ($userId): array {
            $rows = [];
            foreach (User::whereIn('id', array_diff(array_unique($ids), [$userId]))->orderBy('username')->get() as $user) {
                $rows[] = ['name' => (string)$user->username, 'online' => $user->isOnline()];
            }
            return $rows;
        };

        return ['buddies' => $list($buddyIds), 'alliance' => $list($allianceIds)];
    }
}
