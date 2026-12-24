<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use OGame\Models\BattleReport;
use OGame\Models\Enums\PlanetType;
use OGame\Models\User;
use Tests\TestCase;

/**
 * Tests for the one-time military statistics migration command.
 *
 * Battle reports store the fleet as it stood at the start of the battle, so the migration
 * must derive points from the recorded resource loss instead of from those unit lists.
 */
class MigrateMilitaryStatisticsCommandTest extends TestCase
{
    use DatabaseTransactions;

    private User $attacker;
    private User $defender;

    protected function setUp(): void
    {
        parent::setUp();

        // Totals and reports of other tests in this database would be counted or make the command stop.
        DB::table('users')->update(['military_units_destroyed_points' => 0, 'military_units_lost_points' => 0]);
        DB::table('messages')->whereNotNull('battle_report_id')->update(['battle_report_id' => null]);
        BattleReport::query()->delete();

        $this->attacker = User::factory()->create();
        $this->defender = User::factory()->create();
    }

    /**
     * A battle where nothing died must not credit anyone, even though both fleets are
     * listed on the report.
     */
    public function testBattleWithoutLossesCreditsNoPoints(): void
    {
        $this->createBattleReport(attackerResourceLoss: 0, defenderResourceLoss: 0);

        // @phpstan-ignore-next-line
        $this->artisan('ogamex:migrate:military-statistics')->assertSuccessful();

        $this->attacker->refresh();
        $this->defender->refresh();

        $this->assertEquals(0, $this->attacker->military_units_lost_points);
        $this->assertEquals(0, $this->attacker->military_units_destroyed_points);
        $this->assertEquals(0, $this->defender->military_units_lost_points);
        $this->assertEquals(0, $this->defender->military_units_destroyed_points);
    }

    /**
     * Each player is credited their own losses as lost points and the opponent's losses
     * as destroyed points.
     */
    public function testResourceLossIsCreditedToBothPlayers(): void
    {
        $this->createBattleReport(attackerResourceLoss: 1_000_000, defenderResourceLoss: 250_000);

        // @phpstan-ignore-next-line
        $this->artisan('ogamex:migrate:military-statistics')->assertSuccessful();

        $this->attacker->refresh();
        $this->defender->refresh();

        // Losses are a fraction of the fleets on the report: reading the unit lists would
        // have credited 4000 / 1000 points instead.
        $this->assertEquals(1000, $this->attacker->military_units_lost_points);
        $this->assertEquals(250, $this->attacker->military_units_destroyed_points);
        $this->assertEquals(250, $this->defender->military_units_lost_points);
        $this->assertEquals(1000, $this->defender->military_units_destroyed_points);
    }

    /**
     * Reports written before resource loss was tracked must be skipped rather than
     * falling back to the starting fleet.
     */
    public function testReportWithoutResourceLossIsSkipped(): void
    {
        $report = $this->createBattleReport(attackerResourceLoss: 0, defenderResourceLoss: 0);

        $attacker = $report->attacker ?? [];
        $defender = $report->defender ?? [];
        unset($attacker['resource_loss'], $defender['resource_loss']);
        $report->attacker = $attacker;
        $report->defender = $defender;
        $report->save();

        // @phpstan-ignore-next-line
        $this->artisan('ogamex:migrate:military-statistics')->assertSuccessful();

        $this->attacker->refresh();
        $this->defender->refresh();

        $this->assertEquals(0, $this->attacker->military_units_lost_points);
        $this->assertEquals(0, $this->defender->military_units_destroyed_points);
    }

    /**
     * Totals the game already counted hold more than the reports know: without the option nothing is written.
     */
    public function testExistingTotalsAreKeptUnlessAskedFor(): void
    {
        $this->createBattleReport(attackerResourceLoss: 1_000_000, defenderResourceLoss: 250_000);
        $other = User::factory()->create();
        $other->military_units_lost_points = 77;
        $other->save();

        // @phpstan-ignore-next-line
        $this->artisan('ogamex:migrate:military-statistics')->assertFailed();
        $this->assertTotals($other, 0, 77);
        $this->assertTotals($this->attacker, 0, 0);

        // @phpstan-ignore-next-line
        $this->artisan('ogamex:migrate:military-statistics', ['--dry-run' => true, '--overwrite' => true])->assertSuccessful();
        $this->assertTotals($other, 0, 77);

        // The output names what the reports cannot tell.
        $this->assertSame(0, Artisan::call('ogamex:migrate:military-statistics', ['--overwrite' => true]));
        $this->assertStringContainsString('Scrapped units', Artisan::output());
        $this->assertTotals($other, 0, 0);
        $this->assertTotals($this->attacker, 250, 1000);
    }

    /**
     * A fight that ends while the reports are read is not overwritten either.
     */
    public function testTotalsCountedMeanwhileAreKept(): void
    {
        $this->createBattleReport(attackerResourceLoss: 1_000_000, defenderResourceLoss: 250_000);
        BattleReport::retrieved(function (): void {
            DB::table('users')->where('id', $this->defender->id)->update(['military_units_lost_points' => 33]);
        });

        // @phpstan-ignore-next-line
        $this->artisan('ogamex:migrate:military-statistics')->assertFailed();
        $this->assertTotals($this->defender, 0, 33);
        $this->assertTotals($this->attacker, 0, 0);
    }

    /**
     * Without reports there is nothing to rebuild from, so totals stay even when asked to replace them.
     */
    public function testNoReportsChangeNothing(): void
    {
        $this->attacker->military_units_destroyed_points = 55;
        $this->attacker->save();

        // @phpstan-ignore-next-line
        $this->artisan('ogamex:migrate:military-statistics', ['--overwrite' => true])->assertSuccessful();
        $this->assertTotals($this->attacker, 55, 0);
    }

    /**
     * An expedition report names the pirates or aliens as attacker: the player loses points and earns none.
     */
    public function testExpeditionFightCountsOnlyThePlayersLosses(): void
    {
        $report = $this->createBattleReport(attackerResourceLoss: 900_000, defenderResourceLoss: 300_000);
        $report->general = ['expedition_battle' => true, 'npc_type' => 'pirate'];
        $report->attacker = ['player_id' => -1] + ($report->attacker ?? []);
        $report->save();

        // @phpstan-ignore-next-line
        $this->artisan('ogamex:migrate:military-statistics')->assertSuccessful();
        $this->assertTotals($this->defender, 0, 300);
    }

    /**
     * Every player of an ACS fight gets their own losses and a share of the other side's by what they brought.
     */
    public function testFleetsOfAcsFightAreCountedPerPlayer(): void
    {
        $partner = User::factory()->create();
        $holder = User::factory()->create();
        $report = $this->createBattleReport(attackerResourceLoss: 4_400_000, defenderResourceLoss: 1_600_000);
        // Light Fighter 4 points, Small Cargo 4 points (civil: half), Rocket Launcher 2 points.
        $report->attacker = ['fleets' => [
            $this->fleet($this->attacker, ['light_fighter' => 1000], ['light_fighter' => 0]),
            $this->fleet($partner, ['light_fighter' => 2900, 'small_cargo' => 200], ['light_fighter' => 2900, 'small_cargo' => 100]),
        ]] + ($report->attacker ?? []);
        $report->defender = ['fleets' => [
            $this->fleet($this->defender, ['rocket_launcher' => 500], ['rocket_launcher' => 100]),
            $this->fleet($holder, ['light_fighter' => 750], ['light_fighter' => 550]),
        ]] + ($report->defender ?? []);
        $report->save();

        // @phpstan-ignore-next-line
        $this->artisan('ogamex:migrate:military-statistics')->assertSuccessful();
        // Attackers brought 4000 and 12000 points and lost 4000 and 200; defenders brought 1000 and 3000 and lost 800
        // and 800.
        $this->assertTotals($this->attacker, 400, 4000);
        $this->assertTotals($partner, 1200, 200);
        $this->assertTotals($this->defender, 1050, 800);
        $this->assertTotals($holder, 3150, 800);
    }

    /**
     * Reports without a fleet list still hold the losses of the last round, so civil ships count half.
     */
    public function testCivilShipsOfOlderReportsCountHalf(): void
    {
        $report = $this->createBattleReport(attackerResourceLoss: 1_200_000, defenderResourceLoss: 0);
        $report->rounds = [
            ['attacker_losses' => ['light_fighter' => 50], 'defender_losses' => []],
            ['attacker_losses' => ['light_fighter' => 100, 'small_cargo' => 200], 'defender_losses' => []],
        ];
        $report->save();

        // @phpstan-ignore-next-line
        $this->artisan('ogamex:migrate:military-statistics')->assertSuccessful();
        $this->assertTotals($this->attacker, 0, 800);
        $this->assertTotals($this->defender, 800, 0);
    }

    /**
     * Fights the game gives no military points for are left out.
     */
    public function testFightsWithoutPointsAreSkipped(): void
    {
        $probes = $this->createBattleReport(attackerResourceLoss: 1_000_000, defenderResourceLoss: 0);
        $probes->loot = ['percentage' => 0];
        $probes->save();
        $anomaly = $this->createBattleReport(attackerResourceLoss: 1_000_000, defenderResourceLoss: 500_000);
        $anomaly->general = ['anomaly_battle' => true];
        $anomaly->save();
        $moon = $this->createBattleReport(attackerResourceLoss: 1_000_000, defenderResourceLoss: 500_000);
        $moon->planet_type = PlanetType::Moon->value;
        $moon->attacker = ['units' => ['deathstar' => 1]] + ($moon->attacker ?? []);
        $moon->save();

        // @phpstan-ignore-next-line
        $this->artisan('ogamex:migrate:military-statistics')->assertSuccessful();
        $this->assertTotals($this->attacker, 0, 0);
        $this->assertTotals($this->defender, 0, 0);
    }

    private function assertTotals(User $user, int $destroyed, int $lost): void
    {
        $user->refresh();
        $this->assertSame([$destroyed, $lost], [(int)$user->military_units_destroyed_points, (int)$user->military_units_lost_points]);
    }

    /**
     * @param array<string, int> $start
     * @param array<string, int> $result
     * @return array<string, mixed>
     */
    private function fleet(User $user, array $start, array $result): array
    {
        return ['player_id' => $user->id, 'units_start' => $start, 'units_result' => $result];
    }

    /**
     * Create a battle report between the two test users, with a sizeable fleet on both
     * sides so that reading the unit lists instead of the losses would be obvious.
     */
    private function createBattleReport(int $attackerResourceLoss, int $defenderResourceLoss): BattleReport
    {
        $report = new BattleReport();
        $report->planet_galaxy = 1;
        $report->planet_system = 1;
        $report->planet_position = 1;
        $report->planet_user_id = $this->defender->id;
        $report->general = [];
        $report->attacker = [
            'player_id' => $this->attacker->id,
            'resource_loss' => $attackerResourceLoss,
            // 1000 light fighters = 4,000,000 resources at battle start.
            'units' => ['light_fighter' => 1000],
        ];
        $report->defender = [
            'player_id' => $this->defender->id,
            'resource_loss' => $defenderResourceLoss,
            // 500 rocket launchers = 1,000,000 resources at battle start.
            'units' => ['rocket_launcher' => 500],
        ];
        $report->rounds = [];
        $report->save();

        return $report;
    }
}
