<?php

namespace OGame\Services;

use OGame\Enums\HonourFightType;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameMissions\BattleEngine\Models\BattleResult;
use OGame\GameMissions\Models\BattleHonour;
use OGame\GameMissions\Models\HonourFightSide;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Highscore;
use OGame\Models\User;

/**
 * Class HonourService.
 *
 * Honour points earned and lost in combat (highscore type 7).
 */
class HonourService
{
    /**
     * Units that never count for honour: Small and Large Cargo, Colony Ship, Recycler, Espionage Probe,
     * Solar Satellite and Crawler.
     *
     * Live OGame: reproduces the honour value of 401 real combat reports exactly.
     */
    public const EXCLUDED_UNITS = [
        'small_cargo',
        'large_cargo',
        'colony_ship',
        'recycler',
        'espionage_probe',
        'solar_satellite',
        'crawler',
    ];

    /**
     * A player whose honour points are below this value holds a Bandit rank.
     *
     * wiki-unverified: the source only says "negative honour points".
     */
    public const BANDIT_BELOW_HONOUR_POINTS = 0;

    /**
     * Honourable when the target has more than this share of the aggressor's military points.
     *
     * wiki-unverified.
     */
    public const HONOURABLE_MILITARY_POINTS_SHARE = 0.5;

    /**
     * Honourable when the target is at most this many military points behind the aggressor.
     *
     * wiki-unverified.
     */
    public const HONOURABLE_MILITARY_POINTS_MARGIN = 10;

    /**
     * Honourable when the target is at most this many military ranks behind the aggressor.
     *
     * wiki-unverified.
     */
    public const HONOURABLE_MILITARY_RANK_MARGIN = 100;

    /**
     * Highscore columns holding a player's current military points and military rank, which the
     * classification compares. Change these if the military highscore columns are renamed.
     */
    private const MILITARY_POINTS_COLUMN = 'military';
    private const MILITARY_RANK_COLUMN = 'military_rank';

    public function __construct(
        private SettingsService $settings,
        private PlayerServiceFactory $playerServiceFactory,
        private BuddyService $buddyService,
    ) {
    }

    /**
     * Honour points for destroying units worth $value resources: floor(value^0.9 / 1000).
     *
     * Live OGame: reproduces the honour value of 401 real combat reports exactly.
     */
    public function honourPoints(float $value): int
    {
        if ($value <= 0) {
            return 0;
        }

        return (int) floor(($value ** 0.9) / 1000);
    }

    /**
     * The value of destroyed units that counts for honour: every unit at its full cost
     * (metal + crystal + deuterium) without the excluded civil ships. Defence only counts for the
     * share that is not rebuilt after the fight: × (1 − the owner's defence repair rate).
     *
     * Live OGame: reproduces the honour value of 401 real combat reports exactly.
     *
     * @param  UnitCollection  $lost  Units one side lost.
     * @param  int  $defenceRepairRate  Defence repair rate of the owner of these units, in percent.
     */
    public function destroyedValue(UnitCollection $lost, int $defenceRepairRate): float
    {
        $keepPercent = 100 - max(0, min(100, $defenceRepairRate));

        $value = 0.0;
        foreach ($lost->units as $entry) {
            if ($entry->amount <= 0 || in_array($entry->unitObject->machine_name, self::EXCLUDED_UNITS, true)) {
                continue;
            }

            $cost = $entry->unitObject->price->resources->sum() * $entry->amount;
            if ($entry->unitObject->type === GameObjectType::Defense) {
                $value += $cost * $keepPercent / 100;
            } else {
                $value += $cost;
            }
        }

        return $value;
    }

    /**
     * Defence repair rate (percent) of a defending player.
     *
     * OGameX rebuilds defence at one server-wide rate (see DefenseRepairService), so this is the
     * same for every player. Keep it in step with that service if per-player bonuses are added.
     */
    public function defenceRepairRate(int $ownerId): int
    {
        return max(0, min(100, $this->settings->defenseRepairRate()));
    }

    /**
     * Classify a fight for honour, for the attackers and for the defenders.
     *
     * Confidence: wiki-unverified. These are the live OGame rules as fan sources describe them;
     * they have not been checked against real combat reports yet.
     *
     * - Neutral for both sides (no honour for anyone): the defender is inactive, or a 1-on-1 fight
     *   between members of the same alliance or buddies.
     * - For the attackers the fight is honourable when the defenders are an honourable target (see
     *   isHonourableTarget()), otherwise dishonourable.
     * - A defence is never dishonourable: for the defenders it is honourable when the attackers would be
     *   an honourable target for them, otherwise neutral (the defenders are much stronger).
     *
     * In an ACS fight the sums of the military points of all players on each side are compared
     * (the in-game ACS description says so).
     *
     * @return array{attackers: HonourFightType, defenders: HonourFightType}
     */
    public function classifyFight(HonourFightSide $attackers, HonourFightSide $defenders): array
    {
        $neutral = ['attackers' => HonourFightType::neutral, 'defenders' => HonourFightType::neutral];

        if ($defenders->inactive) {
            return $neutral;
        }

        $oneOnOne = count($attackers->playerIds) === 1 && count($defenders->playerIds) === 1;
        if ($oneOnOne) {
            $sameAlliance = $attackers->allianceId !== null && $attackers->allianceId === $defenders->allianceId;
            if ($sameAlliance || $this->buddyService->areBuddies($attackers->leadPlayerId, $defenders->leadPlayerId)) {
                return $neutral;
            }
        }

        return [
            'attackers' => $this->isHonourableTarget($attackers, $defenders) ? HonourFightType::honourable : HonourFightType::dishonourable,
            'defenders' => $this->isHonourableTarget($defenders, $attackers) ? HonourFightType::honourable : HonourFightType::neutral,
        ];
    }

    /**
     * Whether $target is an honourable target for $aggressor. Part of classifyFight().
     *
     * Confidence: wiki-unverified. Honourable when any one of these holds: the target has a Bandit
     * rank; the aggressor has fewer military points than the target; the target has more than 50% of
     * the aggressor's military points; the target is within 10 military points of the aggressor; the
     * target is no more than 100 military ranks behind the aggressor.
     */
    private function isHonourableTarget(HonourFightSide $aggressor, HonourFightSide $target): bool
    {
        if ($target->bandit) {
            return true;
        }

        if ($aggressor->militaryPoints < $target->militaryPoints) {
            return true;
        }

        if ($target->militaryPoints > $aggressor->militaryPoints * self::HONOURABLE_MILITARY_POINTS_SHARE) {
            return true;
        }

        if ($aggressor->militaryPoints - $target->militaryPoints <= self::HONOURABLE_MILITARY_POINTS_MARGIN) {
            return true;
        }

        return $aggressor->militaryRank > 0 && $target->militaryRank > 0
            && $target->militaryRank - $aggressor->militaryRank <= self::HONOURABLE_MILITARY_RANK_MARGIN;
    }

    /**
     * Split one side's honour between its players.
     *
     * Confidence: unverified. A combat report shows one number per side; how live OGame divides it
     * between the players of an ACS is not known. Fan sources say "proportionately based on each
     * player's contribution": here each player's share follows the value of the units they brought
     * into the fight. The parts always add up to the side's total (largest remainder).
     *
     * @param  int  $points  The side's honour points (may be negative).
     * @param  array<int, float>  $weights  Contribution per player id, in fight order (lead player first).
     * @return array<int, int> Honour points per player id.
     */
    public function splitBetweenPlayers(int $points, array $weights): array
    {
        if ($weights === []) {
            return [];
        }

        $sign = $points < 0 ? -1 : 1;
        $total = abs($points);
        $weightSum = array_sum($weights);

        if ($weightSum <= 0) {
            // Nobody brought anything of value: the lead player gets it all.
            $shares = array_fill_keys(array_keys($weights), 0);
            $shares[array_key_first($weights)] = $points;

            return $shares;
        }

        $shares = [];
        $remainders = [];
        foreach ($weights as $playerId => $weight) {
            $exact = $total * $weight / $weightSum;
            $shares[$playerId] = (int) floor($exact);
            $remainders[$playerId] = $exact - $shares[$playerId];
        }

        // Hand out what flooring left over, largest remainder first; ties go to the bigger
        // contributor, then to the player who comes first in the fight.
        $order = array_keys($weights);
        usort($order, function (int $a, int $b) use ($remainders, $weights, $order): int {
            return [$remainders[$b], $weights[$b], array_search($a, $order, true)]
                <=> [$remainders[$a], $weights[$a], array_search($b, $order, true)];
        });
        $left = $total - array_sum($shares);
        foreach ($order as $playerId) {
            if ($left <= 0) {
                break;
            }
            $shares[$playerId]++;
            $left--;
        }

        foreach ($shares as $playerId => $share) {
            $shares[$playerId] = $share * $sign;
        }

        return $shares;
    }

    /**
     * Work out and award the honour points of a player-versus-player fight (attack, ACS attack).
     *
     * Each side gets floor(value^0.9 / 1000) of what it destroyed of the other side. Honourable fights
     * give both sides honour, the loser too; a dishonourable fight takes the same amount from the
     * attackers; a defender never loses honour and only gains when the fight is honourable from its own
     * point of view. The outcome (win, loss, draw) does not matter.
     *
     * @param  int  $targetOwnerId  The owner of the attacked planet or moon.
     */
    public function awardBattleHonour(BattleResult $battleResult, int $targetOwnerId): BattleHonour
    {
        $attackerWeights = [];
        foreach ($battleResult->attackerFleetResults as $fleetResult) {
            $attackerWeights[$fleetResult->playerId] = ($attackerWeights[$fleetResult->playerId] ?? 0.0)
                + $fleetResult->unitsStart->toResources()->sum();
        }

        // The planet owner leads the defending side, ACS defend fleets follow.
        $defenderWeights = [$targetOwnerId => 0.0];
        foreach ($battleResult->defenderFleetResults as $fleetResult) {
            $defenderWeights[$fleetResult->ownerId] = ($defenderWeights[$fleetResult->ownerId] ?? 0.0)
                + $fleetResult->unitsStart->toResources()->sum();
        }

        if ($attackerWeights === []) {
            return new BattleHonour(HonourFightType::neutral, 0, 0, []);
        }

        $attackers = $this->buildFightSide(array_keys($attackerWeights));
        $defenders = $this->buildFightSide(array_keys($defenderWeights));

        $fightTypes = $this->classifyFight($attackers, $defenders);
        $attackerFightType = $fightTypes['attackers'];

        $attackerPoints = 0;
        if ($attackerFightType !== HonourFightType::neutral) {
            $attackerHonour = $this->honourPoints(
                $this->destroyedValue($battleResult->defenderUnitsLost, $this->defenceRepairRate($targetOwnerId))
            );
            $attackerPoints = $attackerFightType === HonourFightType::honourable ? $attackerHonour : -$attackerHonour;
        }

        $defenderPoints = 0;
        if ($fightTypes['defenders'] === HonourFightType::honourable) {
            $defenderPoints = $this->honourPoints($this->destroyedValue($battleResult->attackerUnitsLost, 0));
        }

        $playerPoints = [];
        foreach ([[$attackerPoints, $attackerWeights], [$defenderPoints, $defenderWeights]] as [$points, $weights]) {
            foreach ($this->splitBetweenPlayers($points, $weights) as $playerId => $share) {
                $playerPoints[$playerId] = ($playerPoints[$playerId] ?? 0) + $share;
            }
        }

        foreach ($playerPoints as $playerId => $points) {
            $this->addHonourPoints($playerId, $points);
        }

        return new BattleHonour($attackerFightType, $attackerPoints, $defenderPoints, $playerPoints);
    }

    /**
     * Work out and award the honour points of an expedition fight against pirates or aliens.
     * The player (the attacking side of the battle) only gets honour when it wins.
     *
     * Live OGame: the value is reproduced by real combat reports, which also show that only a win
     * gives honour.
     *
     * @return int The honour points awarded.
     */
    public function awardExpeditionHonour(BattleResult $battleResult, int $playerId): int
    {
        if (!$this->playerWonExpeditionFight($battleResult)) {
            return 0;
        }

        $points = $this->honourPoints($this->destroyedValue($battleResult->defenderUnitsLost, 0));
        $this->addHonourPoints($playerId, $points);

        return $points;
    }

    /**
     * Whether the player won an expedition fight: the enemy is gone and the player has ships left.
     * Mutual destruction and fights that last all rounds are draws, not wins.
     */
    public function playerWonExpeditionFight(BattleResult $battleResult): bool
    {
        return $battleResult->defenderUnitsResult->getAmount() === 0
            && $battleResult->attackerUnitsResult->getAmount() > 0;
    }

    /**
     * Add (or with a negative amount, take away) honour points. Atomic, so concurrent fights of the
     * same player cannot overwrite each other.
     */
    public function addHonourPoints(int $playerId, int $points): void
    {
        // NPCs (pirates, aliens) have no user record.
        if ($playerId <= 0 || $points === 0) {
            return;
        }

        if ($points > 0) {
            User::whereKey($playerId)->increment('honour_points', $points);
        } else {
            User::whereKey($playerId)->decrement('honour_points', -$points);
        }
    }

    /**
     * Gather what the classification needs to know about one side of a fight.
     *
     * Military points and ranks come from the last highscore run; a player without a highscore entry
     * counts as 0 points and unranked.
     *
     * @param  array<int, int>  $playerIds  Players on this side, lead player first.
     */
    public function buildFightSide(array $playerIds): HonourFightSide
    {
        $leadPlayerId = $playerIds[0];

        $militaryPoints = 0;
        $militaryRank = 0;
        foreach (Highscore::whereIn('player_id', $playerIds)->get() as $highscore) {
            $militaryPoints += (int) $highscore->getAttribute(self::MILITARY_POINTS_COLUMN);
            $rank = (int) $highscore->getAttribute(self::MILITARY_RANK_COLUMN);
            if ($rank > 0 && ($militaryRank === 0 || $rank < $militaryRank)) {
                $militaryRank = $rank;
            }
        }

        $lead = User::find($leadPlayerId);
        $bandit = $lead !== null && (int) $lead->honour_points < self::BANDIT_BELOW_HONOUR_POINTS;
        $allianceId = $lead?->alliance_id;
        $inactive = $lead !== null && $this->playerServiceFactory->make($leadPlayerId)->isInactive();

        return new HonourFightSide(
            playerIds: $playerIds,
            leadPlayerId: $leadPlayerId,
            militaryPoints: $militaryPoints,
            militaryRank: $militaryRank,
            bandit: $bandit,
            inactive: $inactive,
            allianceId: $allianceId !== null ? (int) $allianceId : null,
        );
    }
}
