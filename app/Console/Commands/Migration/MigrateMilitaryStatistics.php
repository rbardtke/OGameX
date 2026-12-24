<?php

namespace OGame\Console\Commands\Migration;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\BattleReport;
use OGame\Models\Enums\PlanetType;
use OGame\Models\User;
use OGame\Services\MilitaryStatisticsService;
use OGame\Services\ObjectService;

/**
 * Fills the military points destroyed and lost from the battle reports, for servers whose reports are older than the
 * counting of these points. The game counts more than the reports know, so totals it already counted are only
 * replaced when asked for.
 */
#[Description('Migrates military statistics from existing battle reports (one-time migration)')]
#[Signature('ogamex:migrate:military-statistics
    {--dry-run : Run without saving changes}
    {--overwrite : Replace the totals of all players, also those the game already counted}')]
class MigrateMilitaryStatistics extends Command
{
    /**
     * Reports read at once; each holds all its rounds.
     */
    private const int CHUNK_SIZE = 100;

    /**
     * Execute the console command.
     */
    public function handle(MilitaryStatisticsService $statistics): int
    {
        $dryRun = (bool)$this->option('dry-run');
        $overwrite = (bool)$this->option('overwrite');

        if ($dryRun) {
            $this->warn('Running in DRY RUN mode - no changes will be saved');
        }

        $playersWithTotals = $this->usersWithTotals()->count();
        if ($playersWithTotals > 0) {
            $this->warn("{$playersWithTotals} players already have military statistics.");
            if (!$overwrite && !$dryRun) {
                return $this->refuse();
            }
        }

        $totalReports = BattleReport::query()->count();
        if ($totalReports === 0) {
            $this->warn('No battle reports found. Nothing to migrate.');
            return self::SUCCESS;
        }

        $this->info("Found {$totalReports} battle reports to process.");
        $bar = $this->output->createProgressBar($totalReports);
        $bar->start();

        /** @var array<int, array{destroyed: int, lost: int}> $userStats */
        $userStats = [];
        $skippedReports = 0;
        $reportsWithoutLossData = 0;

        foreach (BattleReport::query()->select(['id', 'planet_type', 'general', 'attacker', 'defender', 'rounds', 'loot'])->lazyById(self::CHUNK_SIZE) as $report) {
            $bar->advance();

            if ($this->givesNoPoints($report)) {
                $skippedReports++;
                continue;
            }
            if (!isset($report->attacker['resource_loss']) && !isset($report->defender['resource_loss'])) {
                // Report predates resource loss tracking, so there is little or nothing to derive.
                $reportsWithoutLossData++;
            }

            $attackers = $this->side($report, 'attacker', $statistics);
            $defenders = $this->side($report, 'defender', $statistics);
            $this->addSide($userStats, $attackers, array_sum(array_column($defenders, 'lost')));
            // Pirates and aliens are the attacker of an expedition report; destroying them gives no points.
            $isExpedition = (bool)($report->general['expedition_battle'] ?? false);
            $this->addSide($userStats, $defenders, $isExpedition ? 0 : array_sum(array_column($attackers, 'lost')));
        }

        $bar->finish();
        $this->newLine(2);

        if (!$dryRun && !$this->store($userStats, $overwrite)) {
            $this->warn('Military statistics were counted while this command ran.');
            return $this->refuse();
        }

        // Display summary
        $this->info('Migration Summary:');
        $this->table(
            ['Metric', 'Value'],
            [
                ['Battle reports processed', number_format($totalReports)],
                ['Reports of fights that give no military points', number_format($skippedReports)],
                ['Reports without loss data', number_format($reportsWithoutLossData)],
                ['Players with statistics', number_format(count($userStats))],
            ]
        );
        $this->showLimits();

        if ($dryRun) {
            $this->warn('DRY RUN complete - no changes were saved');
            $this->info('Run without --dry-run flag to apply changes');
        } else {
            $this->info('Migration completed successfully!');
            $this->info('Next steps:');
            $this->info('1. Run: php artisan ogamex:scheduler:generate-highscores');
            $this->info('2. Run: php artisan ogamex:scheduler:generate-highscore-ranks');
        }

        return self::SUCCESS;
    }

    /**
     * @return Builder<User>
     */
    private function usersWithTotals(): Builder
    {
        return User::query()->where(function (Builder $query): void {
            $query->where('military_units_destroyed_points', '!=', 0)->orWhere('military_units_lost_points', '!=', 0);
        });
    }

    private function refuse(): int
    {
        $this->error('Nothing was changed. --overwrite replaces the totals of all players with what the reports give.');
        $this->showLimits();
        $this->line('With --overwrite, stop the game first (php artisan down): a fight that ends meanwhile would be lost.');

        return self::FAILURE;
    }

    /**
     * What the game counts and no report tells.
     */
    private function showLimits(): void
    {
        $this->line('Battle reports cannot tell, so these are not in the rebuilt totals:');
        $this->line('- Scrapped units, and fleets lost on an expedition without a fight');
        $this->line('- Deathstars lost while trying to destroy a moon');
        $this->line('Only estimated, from older reports:');
        $this->line('- Fights of several players: without a list of fleets, the lead attacker and the planet owner get everything');
        $this->line('- Reports without rounds: civil ships count in full instead of half');
        $this->line('- Attacks on moons with Deathstars look like moon destructions, which give no points, and are left out');
    }

    /**
     * Whether the game counts no military points for a fight of this kind: spied fleets, moon destructions and
     * anomalies.
     */
    private function givesNoPoints(BattleReport $report): bool
    {
        if ($report->general['expedition_battle'] ?? false) {
            return false;
        }
        if ($report->general['anomaly_battle'] ?? false) {
            return true;
        }
        // Only the reports of destroyed spy probes have no loot percentage.
        if ((int)($report->loot['percentage'] ?? 50) === 0) {
            return true;
        }

        // Reports of attacks say whether the Hamill Manoeuvre happened, those of moon destructions do not.
        return $report->planet_type === PlanetType::Moon->value
            && ($report->attacker['units']['deathstar'] ?? 0) > 0
            && !array_key_exists('hamill_manoeuvre_triggered', $report->general ?? []);
    }

    /**
     * Military points each player of one side brought into the fight and lost.
     *
     * @param 'attacker'|'defender' $name
     * @return array<int, array{start: int, lost: int}> player id => points
     */
    private function side(BattleReport $report, string $name, MilitaryStatisticsService $statistics): array
    {
        $data = ($name === 'attacker' ? $report->attacker : $report->defender) ?? [];
        $side = [];
        foreach ($data['fleets'] ?? [] as $fleet) {
            $start = $fleet['units_start'] ?? [];
            $lost = [];
            foreach ($start as $unit => $amount) {
                $lost[$unit] = $amount - ($fleet['units_result'][$unit] ?? 0);
            }
            $playerId = (int)$fleet['player_id'];
            $side[$playerId]['start'] = ($side[$playerId]['start'] ?? 0) + $statistics->calculateMilitaryPoints($this->units($start));
            $side[$playerId]['lost'] = ($side[$playerId]['lost'] ?? 0) + $statistics->calculateMilitaryPoints($this->units($lost));
        }
        if ($side !== []) {
            return $side;
        }

        // Older reports: the losses up to the last round, and what the total loss holds beyond them (all of it without
        // rounds, else a Deathstar destroyed before the first round).
        $rounds = $report->rounds ?? [];
        $lastRound = end($rounds);
        $units = $this->units(is_array($lastRound) ? ($lastRound[$name . '_losses'] ?? []) : []);
        $unlisted = max(0, (float)($data['resource_loss'] ?? 0) - $units->toResources()->sum());

        return [(int)($data['player_id'] ?? 0) => [
            'start' => 0,
            'lost' => $statistics->calculateMilitaryPoints($units) + (int)floor($unlisted / 1000),
        ]];
    }

    /**
     * @param array<string, int> $amounts machine name => amount
     */
    private function units(array $amounts): UnitCollection
    {
        $units = new UnitCollection();
        foreach ($amounts as $machineName => $amount) {
            if ($amount > 0) {
                $units->addUnit(ObjectService::getUnitObjectByMachineName($machineName), (int)$amount);
            }
        }

        return $units;
    }

    /**
     * Adds one side of a fight: each player's own losses, and what the other side lost shared by what each brought
     * (the same way AttackMission counts a fight).
     *
     * @param array<int, array{destroyed: int, lost: int}> $userStats
     * @param array<int, array{start: int, lost: int}> $side
     */
    private function addSide(array &$userStats, array $side, int $destroyed): void
    {
        $sideStart = array_sum(array_column($side, 'start'));
        foreach ($side as $playerId => $points) {
            // Not a player: pirates, aliens.
            if ($playerId <= 0) {
                continue;
            }
            $share = $sideStart > 0 ? $points['start'] / $sideStart : 1 / count($side);
            $userStats[$playerId] ??= ['destroyed' => 0, 'lost' => 0];
            $userStats[$playerId]['destroyed'] += (int)floor($destroyed * $share);
            $userStats[$playerId]['lost'] += $points['lost'];
        }
    }

    /**
     * Writes all totals or none.
     *
     * @param array<int, array{destroyed: int, lost: int}> $userStats
     * @return bool False when the game counted points since the start and they may not be replaced.
     */
    private function store(array $userStats, bool $overwrite): bool
    {
        return DB::transaction(function () use ($userStats, $overwrite): bool {
            if (!$overwrite && $this->usersWithTotals()->lockForUpdate()->exists()) {
                return false;
            }
            $this->usersWithTotals()->toBase()->update(['military_units_destroyed_points' => 0, 'military_units_lost_points' => 0]);
            foreach ($userStats as $userId => $stats) {
                User::query()->whereKey($userId)->toBase()->update([
                    'military_units_destroyed_points' => $stats['destroyed'],
                    'military_units_lost_points' => $stats['lost'],
                ]);
            }

            return true;
        });
    }
}
