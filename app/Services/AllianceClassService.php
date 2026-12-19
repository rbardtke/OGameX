<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Enums\AllianceClass;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Alliance;
use OGame\Models\AllianceMember;
use OGame\Models\AllianceRank;
use OGame\Models\User;

/**
 * Alliance classes (Warriors, Traders, Researchers): selection by the alliance and the bonuses every member gets.
 *
 * Values are the ones the alliance class page lists (live OGame texts) and the public player wiki:
 * - Traders: +10% transporter speed, +5% mine production, +5% energy production, +10% storage on planets and moons.
 * - Warriors: +10% speed between alliance members, +1 combat research levels, +1 espionage level, system espionage.
 * - Researchers: +5% planet size on colonisation, +10% expedition speed, system phalanx.
 * The Traders' production and energy bonuses use the same base as Geologist and Commanding Staff (reproduces a live
 * resource settings page exactly). The other bonuses: wiki, confidence unverified. System espionage and the system
 * phalanx (galaxy view tools) are not implemented.
 */
class AllianceClassService
{
    /**
     * Dark Matter for any class selection after the first (the first is free). Live alliance class text: an alliance
     * class change item for 500,000 Dark Matter; first selection free: player wiki.
     */
    public const CHANGE_COST_DARK_MATTER = 500000;

    /**
     * Minimum seconds between two class changes. Confidence: player wiki (5 minutes), unverified.
     */
    public const CHANGE_COOLDOWN_SECONDS = 300;

    public const TRADER_PRODUCTION_BONUS = 0.05;

    public const TRADER_ENERGY_BONUS = 0.05;

    public const TRADER_STORAGE_BONUS = 0.10;

    /**
     * Trader transporter speed bonus in percent of the base speed (Small and Large Cargo).
     */
    public const TRADER_TRANSPORTER_SPEED_PERCENT = 10;

    public const WARRIOR_COMBAT_RESEARCH_LEVELS = 1;

    public const WARRIOR_ESPIONAGE_LEVELS = 1;

    /**
     * Warrior speed bonus for flights to another alliance member's planet or moon, as a fraction of the base speed.
     */
    public const WARRIOR_MEMBER_SPEED_BONUS = 0.10;

    /**
     * Researcher expedition speed bonus, as a fraction of the base speed (there and back: the return flight takes as
     * long as the outbound one).
     */
    public const RESEARCHER_EXPEDITION_SPEED_BONUS = 0.10;

    /**
     * Researcher planet size bonus on colonisation, added to other planet size bonuses (Discoverer).
     */
    public const RESEARCHER_PLANET_SIZE_BONUS = 0.05;

    public function __construct(private DarkMatterService $darkMatterService)
    {
    }

    /**
     * The class of the user's alliance, or null without an alliance or class.
     *
     * @param User $user
     * @return AllianceClass|null
     */
    public function getAllianceClass(User $user): AllianceClass|null
    {
        if ($user->alliance_id === null) {
            return null;
        }

        $alliance = $user->alliance;
        if (!$alliance instanceof Alliance || $alliance->alliance_class === null) {
            return null;
        }

        return AllianceClass::tryFrom($alliance->alliance_class);
    }

    public function isTrader(User $user): bool
    {
        return $this->getAllianceClass($user) === AllianceClass::TRADER;
    }

    public function isWarrior(User $user): bool
    {
        return $this->getAllianceClass($user) === AllianceClass::WARRIOR;
    }

    public function isResearcher(User $user): bool
    {
        return $this->getAllianceClass($user) === AllianceClass::RESEARCHER;
    }

    /**
     * Mine production bonus (fraction of the mine base production).
     */
    public function getProductionBonus(User $user): float
    {
        return $this->isTrader($user) ? self::TRADER_PRODUCTION_BONUS : 0.0;
    }

    /**
     * Energy production bonus (fraction of the energy sources).
     */
    public function getEnergyBonus(User $user): float
    {
        return $this->isTrader($user) ? self::TRADER_ENERGY_BONUS : 0.0;
    }

    /**
     * Storage capacity multiplier for planets and moons.
     */
    public function getStorageMultiplier(User $user): float
    {
        return $this->isTrader($user) ? 1 + self::TRADER_STORAGE_BONUS : 1.0;
    }

    /**
     * Speed bonus in percent of the base speed for a ship: Traders +10% for Small and Large Cargo.
     */
    public function getShipSpeedBonusPercent(User $user, int $object_id): float
    {
        if (($object_id === 202 || $object_id === 203) && $this->isTrader($user)) {
            return self::TRADER_TRANSPORTER_SPEED_PERCENT;
        }

        return 0.0;
    }

    /**
     * Extra weapons, shielding and armour levels.
     */
    public function getAdditionalCombatResearchLevels(User $user): int
    {
        return $this->isWarrior($user) ? self::WARRIOR_COMBAT_RESEARCH_LEVELS : 0;
    }

    /**
     * Extra espionage technology levels.
     */
    public function getAdditionalEspionageLevels(User $user): int
    {
        return $this->isWarrior($user) ? self::WARRIOR_ESPIONAGE_LEVELS : 0;
    }

    /**
     * Effective espionage technology level of a player: research plus the Warriors' extra level and the officers'
     * levels (Technocrat, Commanding Staff).
     */
    public function getEffectiveEspionageLevel(PlayerService $player): int
    {
        return $player->getResearchLevel('espionage_technology') + $this->getAdditionalEspionageLevels($player->getUser())
            + $player->getOfficerEspionageLevels();
    }

    /**
     * Speed bonus for a flight from $sender to a planet or moon of $target_owner_id (fraction of the base speed):
     * Warriors +10% when the target belongs to another member of the same alliance.
     */
    public function getMemberFlightSpeedBonus(User $sender, int|null $target_owner_id): float
    {
        if ($target_owner_id === null || $target_owner_id === $sender->id || $sender->alliance_id === null || !$this->isWarrior($sender)) {
            return 0.0;
        }

        $targetAllianceId = User::where('id', $target_owner_id)->value('alliance_id');

        return $targetAllianceId === $sender->alliance_id ? self::WARRIOR_MEMBER_SPEED_BONUS : 0.0;
    }

    /**
     * Expedition speed bonus (fraction of the base speed).
     */
    public function getExpeditionSpeedBonus(User $user): float
    {
        return $this->isResearcher($user) ? self::RESEARCHER_EXPEDITION_SPEED_BONUS : 0.0;
    }

    /**
     * Planet size bonus on colonisation (fraction, added to other planet size bonuses).
     */
    public function getPlanetSizeBonus(User $user): float
    {
        return $this->isResearcher($user) ? self::RESEARCHER_PLANET_SIZE_BONUS : 0.0;
    }

    /**
     * Dark Matter the alliance pays for its next class selection: 0 for the first one.
     */
    public function getChangeCost(Alliance $alliance): int
    {
        return $alliance->alliance_class_changed_at === null ? 0 : self::CHANGE_COST_DARK_MATTER;
    }

    /**
     * Seconds until the alliance may change its class again (0 when it may now).
     */
    public function getCooldownRemaining(Alliance $alliance): int
    {
        if ($alliance->alliance_class_changed_at === null) {
            return 0;
        }

        $readyAt = (int)$alliance->alliance_class_changed_at->getTimestamp() + self::CHANGE_COOLDOWN_SECONDS;

        return max(0, $readyAt - (int)Date::now()->timestamp);
    }

    /**
     * Select a class for the alliance. The acting member needs the "manage classes" right (the founder has all
     * rights) and pays the Dark Matter (none for the first selection). The previous class is dropped at once.
     *
     * @param int $alliance_id
     * @param int $user_id Acting member.
     * @param AllianceClass $class
     * @return void
     * @throws Exception
     */
    public function selectClass(int $alliance_id, int $user_id, AllianceClass $class): void
    {
        $this->change($alliance_id, $user_id, $class);
    }

    /**
     * Drop the alliance's class. Selecting one again costs Dark Matter.
     *
     * @param int $alliance_id
     * @param int $user_id Acting member.
     * @return void
     * @throws Exception
     */
    public function deactivateClass(int $alliance_id, int $user_id): void
    {
        $this->change($alliance_id, $user_id, null);
    }

    /**
     * @throws Exception
     */
    private function change(int $alliance_id, int $user_id, AllianceClass|null $class): void
    {
        $now = (int)Date::now()->timestamp;

        DB::transaction(function () use ($alliance_id, $user_id, $class, $now) {
            $alliance = Alliance::where('id', $alliance_id)->lockForUpdate()->first();
            if ($alliance === null) {
                throw new Exception(__('t_ingame.alliance.msg_not_found'));
            }

            $member = AllianceMember::where('alliance_id', $alliance_id)->where('user_id', $user_id)->first();
            if ($member === null || !$member->hasPermission(AllianceRank::PERMISSION_MANAGE_CLASSES)) {
                throw new Exception(__('t_ingame.alliance.class_no_permission'));
            }

            if ($alliance->alliance_class === $class?->value) {
                throw new Exception(__('t_ingame.alliance.class_already_active'));
            }

            if ($this->getCooldownRemaining($alliance) > 0) {
                throw new Exception(__('t_ingame.alliance.class_change_cooldown'));
            }

            if ($class !== null) {
                $cost = $this->getChangeCost($alliance);
                if ($cost > 0) {
                    $user = User::findOrFail($user_id);
                    if (!$this->darkMatterService->canAfford($user, $cost)) {
                        throw new Exception(__('t_ingame.alliance.no_dark_matter'));
                    }
                    $this->darkMatterService->debit($user, $cost, DarkMatterTransactionType::ALLIANCE_CLASS->value, 'Alliance class: ' . $class->getName());
                }
            }

            $alliance->alliance_class = $class?->value;
            $alliance->alliance_class_changed_at = Date::createFromTimestamp($now);
            $alliance->save();

            $this->refreshMemberProduction($alliance->members()->pluck('user_id')->all(), $now);
        });
    }

    /**
     * Recalculate production, energy and storage on every planet and moon of the given users after their alliance
     * class bonus changed (class change, joining or leaving a classed alliance). Each planet first accrues until $at
     * at its old rates. Runs after the current transaction commits and locks one planet at a time.
     *
     * @param array<int, int> $user_ids
     * @param int $at Time of the change.
     * @return void
     */
    public function refreshMemberProduction(array $user_ids, int $at): void
    {
        if ($user_ids === []) {
            return;
        }

        DB::afterCommit(function () use ($user_ids, $at) {
            $planetLockService = app(PlanetLockService::class);
            $playerFactory = app(PlayerServiceFactory::class);
            foreach ($user_ids as $user_id) {
                $player = $playerFactory->make($user_id, true);
                foreach ($player->planets->all() as $planet) {
                    DB::transaction(function () use ($planet, $at, $planetLockService) {
                        $planetLockService->lock($planet);
                        $planet->getPlayer()?->getUser()->unsetRelation('alliance');
                        $planet->updateResourcesUntil($at, false);
                        $planet->updateResourceProductionStats(false);
                        $planet->updateResourceStorageStats(false);
                        $planet->save();
                    });
                }
            }
        });
    }
}
