<?php

namespace Tests\Unit;

use OGame\Enums\HonourFightType;
use OGame\GameMissions\BattleEngine\Models\AttackerFleetResult;
use OGame\GameMissions\BattleEngine\Models\BattleResult;
use OGame\GameMissions\BattleEngine\Models\DefenderFleetResult;
use OGame\GameMissions\Models\HonourFightSide;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Highscore;
use OGame\Models\User;
use OGame\Services\HonourService;
use OGame\Services\ObjectService;
use Tests\UnitTestCase;

class HonourServiceTest extends UnitTestCase
{
    private HonourService $honourService;

    /**
     * @var array<int, int> Users created by a test.
     */
    private array $createdUserIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->honourService = resolve(HonourService::class);
    }

    protected function tearDown(): void
    {
        // Highscore entries would change the ranks other tests see.
        Highscore::whereIn('player_id', $this->createdUserIds)->delete();
        parent::tearDown();
    }

    private function createUser(): User
    {
        // Recently active, so the fight is not neutral because of an inactive target.
        $user = User::factory()->create(['time' => (string) time()]);
        $this->createdUserIds[] = $user->id;
        return $user;
    }

    /**
     * @param  array<string, int>  $units
     */
    private function units(array $units): UnitCollection
    {
        $collection = new UnitCollection();
        foreach ($units as $machineName => $amount) {
            $collection->addUnit(ObjectService::getUnitObjectByMachineName($machineName), $amount);
        }

        return $collection;
    }

    /**
     * @param  array<int, int>  $playerIds
     */
    private function side(array $playerIds, int $militaryPoints, int $militaryRank = 0, bool $bandit = false, bool $inactive = false, int|null $allianceId = null): HonourFightSide
    {
        return new HonourFightSide($playerIds, $playerIds[0], $militaryPoints, $militaryRank, $bandit, $inactive, $allianceId);
    }

    /**
     * honour = floor(value^0.9 / 1000), checked against values worked out by hand.
     */
    public function testHonourPointsFormula(): void
    {
        $this->assertSame(0, $this->honourService->honourPoints(0));
        // 2154^0.9 = 999.82, 2155^0.9 = 1000.24: the first honour point.
        $this->assertSame(0, $this->honourService->honourPoints(2154));
        $this->assertSame(1, $this->honourService->honourPoints(2155));
        // 400,000^0.9 = 110,116.9
        $this->assertSame(110, $this->honourService->honourPoints(400000));
        // 10,000,000^0.9 = 1,995,262.3
        $this->assertSame(1995, $this->honourService->honourPoints(10000000));
    }

    /**
     * A known destroyed fleet gives a known honour: 100 Light Fighters (4,000 each) = 400,000 -> 110.
     */
    public function testDestroyedFleetValue(): void
    {
        $value = $this->honourService->destroyedValue($this->units(['light_fighter' => 100]), 70);
        $this->assertEquals(400000, $value);
        $this->assertSame(110, $this->honourService->honourPoints($value));

        // One Deathstar: 5,000,000 + 4,000,000 + 1,000,000 = 10,000,000 -> 1995.
        $value = $this->honourService->destroyedValue($this->units(['deathstar' => 1]), 70);
        $this->assertEquals(10000000, $value);
        $this->assertSame(1995, $this->honourService->honourPoints($value));
    }

    /**
     * Small and Large Cargo, Colony Ship, Recycler, Espionage Probe, Solar Satellite and Crawler do not count.
     */
    public function testCivilShipsAreExcluded(): void
    {
        $lost = $this->units([
            'small_cargo' => 50,
            'large_cargo' => 20,
            'colony_ship' => 1,
            'recycler' => 10,
            'espionage_probe' => 100,
            'solar_satellite' => 30,
            'crawler' => 40,
            'cruiser' => 10,
        ]);

        // Only the 10 Cruisers count: 10 x 29,000 = 290,000 -> 290,000^0.9 = 82,443.8 -> 82.
        $value = $this->honourService->destroyedValue($lost, 70);
        $this->assertEquals(290000, $value);
        $this->assertSame(82, $this->honourService->honourPoints($value));

        // The Pathfinder is not a civil ship for honour: 31,000.
        $this->assertEquals(31000, $this->honourService->destroyedValue($this->units(['pathfinder' => 1]), 70));
    }

    /**
     * Destroyed defence counts only for the share that is not rebuilt.
     */
    public function testDefenceCountsWithoutTheRebuiltShare(): void
    {
        $lost = $this->units(['rocket_launcher' => 100, 'plasma_turret' => 10]);

        // (100 x 2,000 + 10 x 130,000) x 30% = 450,000 -> 122,430.9 -> 122.
        $value = $this->honourService->destroyedValue($lost, 70);
        $this->assertEquals(450000, $value);
        $this->assertSame(122, $this->honourService->honourPoints($value));

        // Without repair the whole 1,500,000 counts.
        $this->assertEquals(1500000, $this->honourService->destroyedValue($lost, 0));

        // A single Rocket Launcher without repair (2,000) is below the first point.
        $this->assertSame(0, $this->honourService->honourPoints($this->honourService->destroyedValue($this->units(['rocket_launcher' => 1]), 0)));

        // Ships next to defence keep their full value: 100 LF + 100 RL at 70% repair = 400,000 + 60,000.
        $this->assertEquals(460000, $this->honourService->destroyedValue($this->units(['light_fighter' => 100, 'rocket_launcher' => 100]), 70));
    }

    /**
     * An ACS side's honour is split by the value each player brought; the parts add up to the total.
     */
    public function testSplitBetweenPlayers(): void
    {
        // 3:1 -> 82.5 and 27.5; the tie on the remainder goes to the bigger contributor.
        $this->assertSame([11 => 83, 12 => 27], $this->honourService->splitBetweenPlayers(110, [11 => 300000.0, 12 => 100000.0]));

        // Three equal players: 100 / 3 -> 34, 33, 33 (the leftover point goes to the first player).
        $this->assertSame([5 => 34, 6 => 33, 7 => 33], $this->honourService->splitBetweenPlayers(100, [5 => 1.0, 6 => 1.0, 7 => 1.0]));

        // A loss is split the same way.
        $this->assertSame([11 => -83, 12 => -27], $this->honourService->splitBetweenPlayers(-110, [11 => 300000.0, 12 => 100000.0]));

        // Nobody brought anything of value: the lead player gets it all.
        $this->assertSame([3 => 7, 4 => 0], $this->honourService->splitBetweenPlayers(7, [3 => 0.0, 4 => 0.0]));

        // A single player gets everything.
        $this->assertSame([9 => 110], $this->honourService->splitBetweenPlayers(110, [9 => 4000.0]));
    }

    /**
     * Honourable / dishonourable / neutral classification.
     */
    public function testClassifyFight(): void
    {
        // Attackers weaker than the defender, but with more than half its points: honourable for both.
        $this->assertSame(['attackers' => HonourFightType::honourable, 'defenders' => HonourFightType::honourable], $this->classify($this->side([1], 100), $this->side([2], 150)));
        // Defender has more than 50% of the attacker's military points.
        $this->assertSame(HonourFightType::honourable, $this->classify($this->side([1], 1000), $this->side([2], 501))['attackers']);
        // Exactly 50% and far apart in rank: dishonourable for the attacker, honourable for the weaker defender.
        $this->assertSame(['attackers' => HonourFightType::dishonourable, 'defenders' => HonourFightType::honourable], $this->classify($this->side([1], 1000, 1), $this->side([2], 500, 200)));
        // Within 10 military points.
        $this->assertSame(HonourFightType::honourable, $this->classify($this->side([1], 15), $this->side([2], 5))['attackers']);
        // No more than 100 military ranks behind.
        $this->assertSame(HonourFightType::honourable, $this->classify($this->side([1], 10000, 1), $this->side([2], 100, 101))['attackers']);
        $this->assertSame(HonourFightType::dishonourable, $this->classify($this->side([1], 10000, 1), $this->side([2], 100, 102))['attackers']);
        // A Bandit is always an honourable target.
        $this->assertSame(HonourFightType::honourable, $this->classify($this->side([1], 10000, 1), $this->side([2], 100, 500, bandit: true))['attackers']);
        // A much stronger defender gets nothing (neutral), but never loses honour.
        $this->assertSame(['attackers' => HonourFightType::honourable, 'defenders' => HonourFightType::neutral], $this->classify($this->side([1], 100, 500), $this->side([2], 10000, 1)));
        // Inactive defenders: neutral for both.
        $this->assertSame(['attackers' => HonourFightType::neutral, 'defenders' => HonourFightType::neutral], $this->classify($this->side([1], 100), $this->side([2], 200, inactive: true)));
        // Same alliance, 1-on-1: neutral.
        $this->assertSame(HonourFightType::neutral, $this->classify($this->side([1], 100, allianceId: 7), $this->side([2], 200, allianceId: 7))['attackers']);
        // Same alliance but an ACS: no longer neutral.
        $this->assertSame(HonourFightType::honourable, $this->classify($this->side([1, 3], 100, allianceId: 7), $this->side([2], 200, allianceId: 7))['attackers']);
        // ACS: the sum of the attackers' military points decides (600 + 600 vs 500 -> 500 is not more than 50%).
        $this->assertSame(HonourFightType::dishonourable, $this->classify($this->side([1, 3], 1200, 1), $this->side([2], 500, 300))['attackers']);
    }

    /**
     * @return array{attackers: HonourFightType, defenders: HonourFightType}
     */
    private function classify(HonourFightSide $attackers, HonourFightSide $defenders): array
    {
        return $this->honourService->classifyFight($attackers, $defenders);
    }

    /**
     * Battle honour from a hand-made battle result: an honourable fight gives both sides honour,
     * a dishonourable one takes it from the attacker while the defender keeps its gain.
     */
    public function testAwardBattleHonour(): void
    {
        $this->settingsService->set('defense_repair_rate', 70);
        $attacker = $this->createUser();
        $defender = $this->createUser();

        $result = $this->battleResult(
            [$attacker->id => ['battle_ship' => 100, 'light_fighter' => 50]],
            ['light_fighter' => 50],
            [$defender->id => ['light_fighter' => 100, 'rocket_launcher' => 100]],
            ['light_fighter' => 100, 'rocket_launcher' => 100],
        );

        // No highscore entries: 0 vs 0 military points is within 10 points -> honourable for both.
        // Attacker: 100 LF + 100 RL x 30% = 460,000 -> 460,000^0.9 = 124,876.9 -> 124.
        // Defender: 50 LF = 200,000 -> 200,000^0.9 = 59,010.2 -> 59.
        $honour = $this->honourService->awardBattleHonour($result, $defender->id);
        $this->assertSame(HonourFightType::honourable, $honour->attackerFightType);
        $this->assertSame(124, $honour->attackerPoints);
        $this->assertSame(59, $honour->defenderPoints);
        $this->assertSame(124, (int) $attacker->fresh()?->honour_points);
        $this->assertSame(59, (int) $defender->fresh()?->honour_points);

        // Same fight, now the attacker is far stronger: dishonourable.
        Highscore::updateOrCreate(['player_id' => $attacker->id], ['military' => 100000, 'military_rank' => 1]);
        Highscore::updateOrCreate(['player_id' => $defender->id], ['military' => 1000, 'military_rank' => 500]);
        $honour = $this->honourService->awardBattleHonour($result, $defender->id);
        $this->assertSame(HonourFightType::dishonourable, $honour->attackerFightType);
        $this->assertSame(-124, $honour->attackerPoints);
        // For the much weaker defender the fight is honourable: it still gains.
        $this->assertSame(59, $honour->defenderPoints);
        $this->assertSame(0, (int) $attacker->fresh()?->honour_points);
        $this->assertSame(118, (int) $defender->fresh()?->honour_points);
    }

    /**
     * A much stronger defender gets nothing; an ACS splits each side's honour.
     */
    public function testAwardBattleHonourStrongDefenderAndAcs(): void
    {
        $attackerA = $this->createUser();
        $attackerB = $this->createUser();
        $defender = $this->createUser();

        Highscore::updateOrCreate(['player_id' => $attackerA->id], ['military' => 500, 'military_rank' => 300]);
        Highscore::updateOrCreate(['player_id' => $attackerB->id], ['military' => 500, 'military_rank' => 301]);
        Highscore::updateOrCreate(['player_id' => $defender->id], ['military' => 100000, 'military_rank' => 1]);

        // Attackers bring 300,000 and 100,000 worth of ships.
        $result = $this->battleResult(
            [$attackerA->id => ['battle_ship' => 5], $attackerB->id => ['light_fighter' => 25]],
            ['light_fighter' => 25],
            [$defender->id => ['light_fighter' => 100]],
            ['light_fighter' => 100],
        );

        $honour = $this->honourService->awardBattleHonour($result, $defender->id);

        // Attackers: 400,000 destroyed -> 110, split 3:1 -> 83 and 27.
        $this->assertSame(HonourFightType::honourable, $honour->attackerFightType);
        $this->assertSame(110, $honour->attackerPoints);
        $this->assertSame(83, (int) $attackerA->fresh()?->honour_points);
        $this->assertSame(27, (int) $attackerB->fresh()?->honour_points);

        // The defender has 100 times the attackers' military points: no honour for it.
        $this->assertSame(0, $honour->defenderPoints);
        $this->assertSame(0, (int) $defender->fresh()?->honour_points);
    }

    /**
     * Mutual destruction (a draw) still gives both sides of an honourable fight their honour.
     */
    public function testMutualDestructionGivesBothSidesHonour(): void
    {
        $attacker = $this->createUser();
        $defender = $this->createUser();

        $result = $this->battleResult(
            [$attacker->id => ['light_fighter' => 50]],
            ['light_fighter' => 50],
            [$defender->id => ['light_fighter' => 100]],
            ['light_fighter' => 100],
        );

        // Attacker destroyed 100 LF (400,000 -> 110), defender 50 LF (200,000 -> 59).
        $honour = $this->honourService->awardBattleHonour($result, $defender->id);
        $this->assertSame(110, $honour->attackerPoints);
        $this->assertSame(59, $honour->defenderPoints);
        $this->assertSame(110, (int) $attacker->fresh()?->honour_points);
        $this->assertSame(59, (int) $defender->fresh()?->honour_points);
    }

    /**
     * Expedition fights only give honour when the player wins.
     */
    public function testExpeditionHonourOnlyForAWin(): void
    {
        $player = $this->createUser();

        // Win: pirates gone (100 LF + 10 SC, the cargos do not count), player has ships left.
        $win = $this->battleResult([$player->id => ['cruiser' => 10]], [], [-1 => ['light_fighter' => 100, 'small_cargo' => 10]], ['light_fighter' => 100, 'small_cargo' => 10]);
        $this->assertTrue($this->honourService->playerWonExpeditionFight($win));
        $this->assertSame(110, $this->honourService->awardExpeditionHonour($win, $player->id));
        $this->assertSame(110, (int) $player->fresh()?->honour_points);

        // Mutual destruction is a draw: nothing.
        $draw = $this->battleResult([$player->id => ['cruiser' => 10]], ['cruiser' => 10], [-1 => ['light_fighter' => 100]], ['light_fighter' => 100]);
        $this->assertFalse($this->honourService->playerWonExpeditionFight($draw));
        $this->assertSame(0, $this->honourService->awardExpeditionHonour($draw, $player->id));

        // Pirates survive: nothing.
        $loss = $this->battleResult([$player->id => ['cruiser' => 10]], ['cruiser' => 10], [-1 => ['light_fighter' => 100]], ['light_fighter' => 50]);
        $this->assertSame(0, $this->honourService->awardExpeditionHonour($loss, $player->id));

        $this->assertSame(110, (int) $player->fresh()?->honour_points);
    }

    /**
     * Build a battle result with the given start units and losses per side.
     *
     * @param  array<int, array<string, int>>  $attackersStart  Units per attacking player id.
     * @param  array<string, int>  $attackersLost
     * @param  array<int, array<string, int>>  $defendersStart  Units per defending player id.
     * @param  array<string, int>  $defendersLost
     */
    private function battleResult(array $attackersStart, array $attackersLost, array $defendersStart, array $defendersLost): BattleResult
    {
        $result = new BattleResult();

        $result->attackerUnitsStart = new UnitCollection();
        foreach ($attackersStart as $playerId => $units) {
            $collection = $this->units($units);
            $result->attackerUnitsStart->addCollection($collection);
            $result->attackerFleetResults[] = new AttackerFleetResult(0, $playerId, $collection);
        }
        $result->attackerUnitsLost = $this->units($attackersLost);
        $result->attackerUnitsResult = clone $result->attackerUnitsStart;
        $result->attackerUnitsResult->subtractCollection($result->attackerUnitsLost);

        $result->defenderUnitsStart = new UnitCollection();
        foreach ($defendersStart as $playerId => $units) {
            $collection = $this->units($units);
            $result->defenderUnitsStart->addCollection($collection);
            $result->defenderFleetResults[] = new DefenderFleetResult(0, $playerId, $collection);
        }
        $result->defenderUnitsLost = $this->units($defendersLost);
        $result->defenderUnitsResult = clone $result->defenderUnitsStart;
        $result->defenderUnitsResult->subtractCollection($result->defenderUnitsLost);

        return $result;
    }
}
