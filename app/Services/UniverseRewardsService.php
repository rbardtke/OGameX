<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Enums\Officer;
use OGame\Models\UniverseRewardProgress;
use OGame\Models\User;
use RuntimeException;
use Throwable;

/**
 * Universe Rewards: a seven-day event in which players complete daily tasks for Tritium and pick one reward per
 * rank they reach; with the Commanding Staff active they earn 20% more Tritium and get each rank's additional
 * rewards too.
 *
 * Live (one saved page and two rank screenshots): ranks 1–7 at 1,000 to 7,000 Tritium, day-1 tasks and their
 * values, new tasks daily at the event's start time, the rank 1 and rank 2 rewards. Other days' tasks, the
 * rewards of ranks 3–7 and the expiry of time-limited rewards are not known; admins set them.
 */
class UniverseRewardsService
{
    public const int EVENT_DAYS = 7;

    /**
     * The most days an admin can give the event (not in live; live runs 7).
     */
    public const int MAX_EVENT_DAYS = 30;

    /**
     * Task types with the target they need (null: none) and whether they count an amount.
     *
     * @var array<string, array{target: string|null, counted: bool}>
     */
    public const array TASK_TYPES = [
        'build_ships' => ['target' => 'ship', 'counted' => true],
        'view_other_galaxy' => ['target' => null, 'counted' => false],
        'send_message' => ['target' => null, 'counted' => false],
        'view_highscore' => ['target' => null, 'counted' => false],
        'visit_officers' => ['target' => null, 'counted' => false],
        'start_building' => ['target' => 'building', 'counted' => true],
        'visit_resource_market' => ['target' => null, 'counted' => false],
        'complete_expedition' => ['target' => null, 'counted' => true],
        'build_defense' => ['target' => 'defense', 'counted' => true],
        'attack_inactive' => ['target' => null, 'counted' => false],
        'buy_officer' => ['target' => null, 'counted' => false],
        'open_inventory' => ['target' => null, 'counted' => false],
        'speed_freak' => ['target' => null, 'counted' => false],
        'view_techtree' => ['target' => null, 'counted' => false],
        'login' => ['target' => null, 'counted' => false],
        // Amount in hours of expedition time.
        'expedition_hours' => ['target' => null, 'counted' => true],
        'shop_purchase' => ['target' => null, 'counted' => false],
        'visit_scrap_merchant' => ['target' => null, 'counted' => false],
        // Amount in units of metal transported to one of the player's own planets.
        'transport_metal' => ['target' => null, 'counted' => true],
        'transport_resources' => ['target' => null, 'counted' => false],
        'visit_shop' => ['target' => null, 'counted' => false],
    ];

    /**
     * Live's tasks of the later days (as the user sent them, day by day); days not listed repeat day 1.
     *
     * @var array<int, array<int, array{type: string, target: string|null, amount: int, tritium: int}>>
     */
    public const array DAY_TASKS = [
        2 => [
            ['type' => 'build_ships', 'target' => 'espionage_probe', 'amount' => 1337, 'tritium' => 100],
            ['type' => 'build_defense', 'target' => 'rocket_launcher', 'amount' => 1337, 'tritium' => 100],
            ['type' => 'attack_inactive', 'target' => null, 'amount' => 1, 'tritium' => 100],
            ['type' => 'build_defense', 'target' => 'light_laser', 'amount' => 200, 'tritium' => 100],
            ['type' => 'build_defense', 'target' => 'heavy_laser', 'amount' => 50, 'tritium' => 100],
            ['type' => 'buy_officer', 'target' => null, 'amount' => 1, 'tritium' => 100],
            ['type' => 'open_inventory', 'target' => null, 'amount' => 1, 'tritium' => 100],
            ['type' => 'start_building', 'target' => null, 'amount' => 1, 'tritium' => 200],
            ['type' => 'speed_freak', 'target' => null, 'amount' => 1, 'tritium' => 300],
        ],
        3 => [
            ['type' => 'send_message', 'target' => null, 'amount' => 1, 'tritium' => 100],
            ['type' => 'view_techtree', 'target' => null, 'amount' => 1, 'tritium' => 100],
            ['type' => 'login', 'target' => null, 'amount' => 1, 'tritium' => 100],
            ['type' => 'build_ships', 'target' => 'recycler', 'amount' => 20, 'tritium' => 100],
            ['type' => 'open_inventory', 'target' => null, 'amount' => 1, 'tritium' => 100],
            ['type' => 'view_highscore', 'target' => null, 'amount' => 1, 'tritium' => 100],
            ['type' => 'visit_resource_market', 'target' => null, 'amount' => 1, 'tritium' => 200],
            ['type' => 'visit_officers', 'target' => null, 'amount' => 1, 'tritium' => 200],
            ['type' => 'expedition_hours', 'target' => null, 'amount' => 2, 'tritium' => 200],
        ],
        4 => [
            ['type' => 'build_ships', 'target' => 'espionage_probe', 'amount' => 1337, 'tritium' => 100],
            ['type' => 'view_techtree', 'target' => null, 'amount' => 1, 'tritium' => 100],
            ['type' => 'build_defense', 'target' => 'light_laser', 'amount' => 200, 'tritium' => 100],
            ['type' => 'open_inventory', 'target' => null, 'amount' => 1, 'tritium' => 100],
            ['type' => 'view_highscore', 'target' => null, 'amount' => 1, 'tritium' => 100],
            ['type' => 'shop_purchase', 'target' => null, 'amount' => 1, 'tritium' => 100],
            ['type' => 'visit_officers', 'target' => null, 'amount' => 1, 'tritium' => 200],
            ['type' => 'visit_scrap_merchant', 'target' => null, 'amount' => 1, 'tritium' => 200],
            ['type' => 'transport_metal', 'target' => null, 'amount' => 1337, 'tritium' => 200],
        ],
        5 => [
            ['type' => 'send_message', 'target' => null, 'amount' => 1, 'tritium' => 100],
            ['type' => 'build_ships', 'target' => 'espionage_probe', 'amount' => 1337, 'tritium' => 100],
            ['type' => 'start_building', 'target' => null, 'amount' => 1, 'tritium' => 200],
            ['type' => 'visit_scrap_merchant', 'target' => null, 'amount' => 1, 'tritium' => 200],
            ['type' => 'start_building', 'target' => 'alliance_depot', 'amount' => 1, 'tritium' => 200],
            ['type' => 'expedition_hours', 'target' => null, 'amount' => 2, 'tritium' => 200],
            ['type' => 'transport_resources', 'target' => null, 'amount' => 1, 'tritium' => 200],
        ],
        6 => [
            ['type' => 'open_inventory', 'target' => null, 'amount' => 1, 'tritium' => 100],
            ['type' => 'login', 'target' => null, 'amount' => 1, 'tritium' => 100],
            ['type' => 'start_building', 'target' => 'shipyard', 'amount' => 1, 'tritium' => 200],
            ['type' => 'start_building', 'target' => 'robot_factory', 'amount' => 1, 'tritium' => 200],
            ['type' => 'visit_shop', 'target' => null, 'amount' => 1, 'tritium' => 200],
            ['type' => 'start_building', 'target' => null, 'amount' => 1, 'tritium' => 200],
            ['type' => 'transport_resources', 'target' => null, 'amount' => 1, 'tritium' => 200],
        ],
    ];

    /**
     * How long a job must have run before finishing it early counts for Speed Freak.
     */
    public const int SPEED_FREAK_MIN_SECONDS = 60;

    /**
     * Live's day-1 tasks.
     *
     * @var array<int, array{type: string, target: string|null, amount: int, tritium: int}>
     */
    public const array DEFAULT_TASKS = [
        ['type' => 'build_ships', 'target' => 'espionage_probe', 'amount' => 1337, 'tritium' => 100],
        ['type' => 'view_other_galaxy', 'target' => null, 'amount' => 1, 'tritium' => 100],
        ['type' => 'send_message', 'target' => null, 'amount' => 1, 'tritium' => 100],
        ['type' => 'view_highscore', 'target' => null, 'amount' => 1, 'tritium' => 100],
        ['type' => 'visit_officers', 'target' => null, 'amount' => 1, 'tritium' => 200],
        ['type' => 'start_building', 'target' => 'alliance_depot', 'amount' => 1, 'tritium' => 200],
        ['type' => 'visit_resource_market', 'target' => null, 'amount' => 1, 'tritium' => 200],
        ['type' => 'complete_expedition', 'target' => null, 'amount' => 1, 'tritium' => 200],
    ];

    /**
     * Live's ranks 1 and 2 (screenshots); ranks 3–7 start empty. A reward is an item (ref), an officer (ref = officer)
     * or Dark Matter, with an amount; days: officer days, or for an item the days until it expires (null: permanent).
     *
     * @var array<int, array{threshold: int, rewards: array<int, array{kind: string, ref: string, amount: int, days: int|null}>, staff: array<int, array{kind: string, ref: string, amount: int, days: int|null}>}>
     */
    public const array DEFAULT_TIERS = [
        ['threshold' => 1000, 'rewards' => [
            ['kind' => 'item', 'ref' => '929d5e15709cc51a4500de4499e19763c879f7f7', 'amount' => 3, 'days' => null],
            ['kind' => 'item', 'ref' => '0968999df2fe956aa4a07aea74921f860af7d97f', 'amount' => 3, 'days' => null],
            ['kind' => 'item', 'ref' => '8a4f9e8309e1078f7f5ced47d558d30ae15b4a1b', 'amount' => 3, 'days' => null],
        ], 'staff' => [
            ['kind' => 'officer', 'ref' => 'geologist', 'amount' => 1, 'days' => 3],
            ['kind' => 'dark_matter', 'ref' => '', 'amount' => 14000, 'days' => null],
        ]],
        ['threshold' => 2000, 'rewards' => [
            ['kind' => 'item', 'ref' => 'a83cfdc15b8dba27c82962d57e50d8101d263cfb', 'amount' => 3, 'days' => null],
            ['kind' => 'item', 'ref' => '35d96e441c21ef112a84c618934d9d0f026998fd', 'amount' => 4, 'days' => null],
            ['kind' => 'item', 'ref' => '4b51d903560edd102467b110586000bd64fdb954', 'amount' => 4, 'days' => null],
        ], 'staff' => [
            ['kind' => 'item', 'ref' => '4760ab92b523487d064790b0b230b1d64b08096e', 'amount' => 2, 'days' => 7],
            ['kind' => 'officer', 'ref' => 'commander', 'amount' => 1, 'days' => 3],
        ]],
        ['threshold' => 3000, 'rewards' => [], 'staff' => []],
        ['threshold' => 4000, 'rewards' => [], 'staff' => []],
        ['threshold' => 5000, 'rewards' => [], 'staff' => []],
        ['threshold' => 6000, 'rewards' => [], 'staff' => []],
        ['threshold' => 7000, 'rewards' => [], 'staff' => []],
    ];

    /**
     * More Tritium with the Commanding Staff active, in percent. Live.
     */
    public const int DEFAULT_STAFF_BONUS = 20;

    private const string SETTING = 'universe_rewards';

    /**
     * @var array<string, mixed>|null
     */
    private array|null $cache = null;

    public function __construct(private SettingsService $settingsService)
    {
    }

    /**
     * The event setup.
     *
     * @return array{event_id: int, start: int|null, end: int|null, staff_bonus: int, day_count: int, tiers: array<int, array{threshold: int, rewards: array<int, array{kind: string, ref: string, amount: int, days: int|null}>, staff: array<int, array{kind: string, ref: string, amount: int, days: int|null}>}>, days: array<int, array<int, array{type: string, target: string|null, amount: int, tritium: int}>>}
     */
    public function config(): array
    {
        if ($this->cache !== null) {
            /** @var array{event_id: int, start: int|null, end: int|null, staff_bonus: int, day_count: int, tiers: array<int, array{threshold: int, rewards: array<int, array{kind: string, ref: string, amount: int, days: int|null}>, staff: array<int, array{kind: string, ref: string, amount: int, days: int|null}>}>, days: array<int, array<int, array{type: string, target: string|null, amount: int, tritium: int}>>} */
            return $this->cache;
        }
        $raw = (string)$this->settingsService->get(self::SETTING, '');
        $config = $raw === '' ? null : json_decode($raw, true);
        $config = is_array($config) ? $config : [];

        $dayCount = min(self::MAX_EVENT_DAYS, max(1, (int)($config['day_count'] ?? self::EVENT_DAYS)));
        $days = [];
        for ($day = 1; $day <= $dayCount; $day++) {
            $tasks = $config['days'][$day] ?? $config['days'][(string)$day] ?? null;
            $days[$day] = is_array($tasks) ? $this->cleanTasks($tasks) : (self::DAY_TASKS[$day] ?? self::DEFAULT_TASKS);
        }

        return $this->cache = [
            'event_id' => (int)($config['event_id'] ?? 1),
            'start' => isset($config['start']) ? (int)$config['start'] : null,
            'end' => isset($config['end']) ? (int)$config['end'] : null,
            'staff_bonus' => (int)($config['staff_bonus'] ?? self::DEFAULT_STAFF_BONUS),
            'day_count' => $dayCount,
            'tiers' => is_array($config['tiers'] ?? null) ? $this->cleanTiers($config['tiers']) : self::DEFAULT_TIERS,
            'days' => $days,
        ];
    }

    /**
     * Saves the setup; a new start time starts a new event (fresh progress for everyone).
     *
     * @param array<string, mixed> $setup
     */
    public function saveConfig(array $setup): void
    {
        $current = $this->config();
        $start = isset($setup['start']) ? (int)$setup['start'] : null;
        $dayCount = min(self::MAX_EVENT_DAYS, max(1, (int)($setup['day_count'] ?? $current['day_count'])));
        $days = [];
        foreach ((array)($setup['days'] ?? []) as $day => $tasks) {
            if ((int)$day >= 1 && (int)$day <= $dayCount) {
                $days[(int)$day] = $this->cleanTasks((array)$tasks);
            }
        }
        $this->settingsService->set(self::SETTING, (string)json_encode([
            'event_id' => $start !== $current['start'] ? $this->nextEventId() : $current['event_id'],
            'start' => $start,
            'end' => isset($setup['end']) ? (int)$setup['end'] : null,
            'staff_bonus' => max(0, (int)($setup['staff_bonus'] ?? $current['staff_bonus'])),
            'day_count' => $dayCount,
            'tiers' => $this->cleanTiers((array)($setup['tiers'] ?? [])),
            'days' => $days,
        ]));
        $this->cache = null;
    }

    /**
     * Back to live's defaults (no event running). The event number stays, so that the next event gets a new one.
     */
    public function reset(): void
    {
        $this->settingsService->set(self::SETTING, (string)json_encode(['event_id' => $this->config()['event_id']]));
        $this->cache = null;
    }

    /**
     * A number no event had before. The players' rows count too: they outlive a setup that was emptied.
     */
    private function nextEventId(): int
    {
        return max($this->config()['event_id'], (int)UniverseRewardProgress::query()->max('event_id')) + 1;
    }

    public function isActive(int|null $time = null): bool
    {
        $config = $this->config();
        $time ??= (int)Date::now()->timestamp;

        return $config['start'] !== null && $time >= $config['start'] && $time < $this->end();
    }

    /**
     * When the event ends: the set end, else its number of days (7 like live, unless the admin changed it) after the start.
     */
    public function end(): int
    {
        $config = $this->config();

        return $config['end'] ?? (int)$config['start'] + $config['day_count'] * 86400;
    }

    /**
     * How many days the event has (live: 7).
     */
    public function dayCount(): int
    {
        return $this->config()['day_count'];
    }

    /**
     * The event day (1 to the day count) at a time; new tasks come at the event's start time of day.
     */
    public function day(int|null $time = null): int
    {
        $start = $this->config()['start'];
        $time ??= (int)Date::now()->timestamp;
        if ($start === null || $time < $start) {
            return 1;
        }

        return min($this->dayCount(), intdiv($time - $start, 86400) + 1);
    }

    /**
     * When the next day's tasks come (null on the last day or with no event).
     */
    public function nextTasksAt(int|null $time = null): int|null
    {
        $start = $this->config()['start'];
        $day = $this->day($time);
        if ($start === null || $day >= $this->dayCount()) {
            return null;
        }

        return $start + $day * 86400;
    }

    /**
     * The tasks of the current day.
     *
     * @return array<int, array{type: string, target: string|null, amount: int, tritium: int}>
     */
    public function tasksToday(): array
    {
        return $this->config()['days'][$this->day()] ?? [];
    }

    /**
     * A player's progress row of the current event (created on first use).
     */
    public function progress(int $userId): UniverseRewardProgress
    {
        return UniverseRewardProgress::query()->firstOrCreate(
            ['user_id' => $userId, 'event_id' => $this->config()['event_id']],
            ['tritium' => 0, 'tasks' => [], 'claimed' => []]
        );
    }

    /**
     * record(), for the game's code paths: never lets a failure here break the action that triggered it.
     *
     * Counted once the current transaction is committed: a mission locks the player after it has reported the task,
     * claim() locks the player before the progress row, and the two would wait for each other.
     */
    public function track(int|null $userId, string $type, string|null $target = null, int $amount = 1): void
    {
        if ($userId === null) {
            return;
        }
        DB::afterCommit(function () use ($userId, $type, $target, $amount): void {
            try {
                $this->record($userId, $type, $target, $amount);
            } catch (Throwable $e) {
                Log::warning('Universe Rewards task not counted: ' . $e->getMessage());
            }
        });
    }

    /**
     * Counts something a player did towards today's tasks (no-op without a running event). Completing a task
     * adds its Tritium, 20% more with the Commanding Staff active.
     *
     * @param string|null $target The ship or building it was for, for tasks that name one.
     */
    public function record(int $userId, string $type, string|null $target = null, int $amount = 1): void
    {
        if (!$this->isActive() || $amount < 1) {
            return;
        }
        $day = $this->day();
        $tasks = $this->config()['days'][$day] ?? [];
        $matching = array_filter($tasks, fn (array $task): bool => $task['type'] === $type && ($task['target'] === null || $task['target'] === $target));
        if ($matching === []) {
            return;
        }

        DB::transaction(function () use ($userId, $day, $matching, $amount): void {
            $this->progress($userId);
            $row = UniverseRewardProgress::query()->where('user_id', $userId)->where('event_id', $this->config()['event_id'])->lockForUpdate()->firstOrFail();
            $progress = $row->tasks ?? [];
            $tritium = 0;
            foreach ($matching as $index => $task) {
                $key = 'd' . $day . 't' . $index;
                $entry = $progress[$key] ?? ['progress' => 0, 'done' => false];
                if ($entry['done']) {
                    continue;
                }
                $entry['progress'] = min($task['amount'], $entry['progress'] + $amount);
                if ($entry['progress'] >= $task['amount']) {
                    $entry['done'] = true;
                    $tritium += $this->tritiumFor($userId, $task['tritium']);
                }
                $progress[$key] = $entry;
            }
            $row->tasks = $progress;
            $row->tritium += $tritium;
            $row->save();
        });
    }

    /**
     * The Tritium a task pays a player now: its value, plus the Commanding Staff bonus when all officers are active.
     */
    public function tritiumFor(int $userId, int $value): int
    {
        $user = User::query()->find($userId);
        $bonus = $user !== null && $this->hasCommandingStaff($user) ? $this->config()['staff_bonus'] : 0;

        return (int)round($value * (100 + $bonus) / 100);
    }

    public function hasCommandingStaff(User $user): bool
    {
        $now = Date::now();
        foreach (Officer::cases() as $officer) {
            $until = $user->{$officer->expiryColumn()};
            if ($until === null || $until <= $now) {
                return false;
            }
        }

        return true;
    }

    /**
     * Picks one reward of a rank the player has reached; with the Commanding Staff active the rank's additional
     * rewards come too.
     *
     * @return array{staff: bool}
     */
    public function claim(User $user, int $tier, int $rewardIndex, ItemService $itemService, DarkMatterService $darkMatterService): array
    {
        if (!$this->isActive()) {
            throw new RuntimeException((string)__('t_rewards.error_no_event'));
        }
        $tiers = $this->config()['tiers'];
        $rank = $tiers[$tier - 1] ?? null;
        $reward = $rank['rewards'][$rewardIndex] ?? null;
        if ($rank === null || $reward === null) {
            throw new RuntimeException((string)__('t_rewards.error_unknown_reward'));
        }

        return DB::transaction(function () use ($user, $tier, $rewardIndex, $rank, $reward, $itemService, $darkMatterService): array {
            // The player is locked before the progress row, as everywhere else; the rewards change the player too.
            $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $this->progress($user->id);
            $row = UniverseRewardProgress::query()->where('user_id', $user->id)->where('event_id', $this->config()['event_id'])->lockForUpdate()->firstOrFail();
            $claimed = $row->claimed ?? [];
            if (isset($claimed[(string)$tier])) {
                throw new RuntimeException((string)__('t_rewards.error_claimed'));
            }
            if ($row->tritium < $rank['threshold']) {
                throw new RuntimeException((string)__('t_rewards.error_not_reached'));
            }
            $staff = $this->hasCommandingStaff($user);
            $this->grant($user, $reward, $itemService, $darkMatterService);
            if ($staff) {
                foreach ($rank['staff'] as $extra) {
                    $this->grant($user, $extra, $itemService, $darkMatterService);
                }
            }
            $claimed[(string)$tier] = ['reward' => $rewardIndex, 'staff' => $staff];
            $row->claimed = $claimed;
            $row->save();

            return ['staff' => $staff];
        });
    }

    /**
     * The name of a reward as the rank tab shows it.
     *
     * @param array{kind: string, ref: string, amount: int, days: int|null} $reward
     */
    public function rewardName(array $reward, ItemService $itemService): string
    {
        return match ($reward['kind']) {
            'item' => $itemService->exists($reward['ref']) ? $itemService->get($reward['ref'])['title'] : $reward['ref'],
            'officer' => (string)__('t_rewards.officer_' . $reward['ref']),
            default => (string)__('t_rewards.dark_matter'),
        };
    }

    /**
     * @param array{kind: string, ref: string, amount: int, days: int|null} $reward
     */
    private function grant(User $user, array $reward, ItemService $itemService, DarkMatterService $darkMatterService): void
    {
        $now = (int)Date::now()->timestamp;
        switch ($reward['kind']) {
            case 'item':
                $itemService->add($user->id, $reward['ref'], max(1, $reward['amount']), $reward['days'] === null ? null : $now + $reward['days'] * 86400);
                break;
            case 'officer':
                $officer = Officer::tryFrom($reward['ref']);
                if ($officer === null) {
                    throw new RuntimeException('Unknown officer: ' . $reward['ref']);
                }
                $fresh = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $column = $officer->expiryColumn();
                $from = $fresh->{$column} !== null && $fresh->{$column}->timestamp > $now ? $fresh->{$column}->timestamp : $now;
                $fresh->{$column} = Date::createFromTimestamp($from + max(1, (int)$reward['days']) * 86400);
                $fresh->save();
                break;
            case 'dark_matter':
                try {
                    $darkMatterService->credit($user, max(0, $reward['amount']), DarkMatterTransactionType::UNIVERSE_REWARDS->value, 'Universe Rewards');
                } catch (Exception $e) {
                    throw new RuntimeException($e->getMessage());
                }
                break;
            default:
                throw new RuntimeException('Unknown reward kind: ' . $reward['kind']);
        }
    }

    /**
     * @param array<mixed> $tiers
     * @return array<int, array{threshold: int, rewards: array<int, array{kind: string, ref: string, amount: int, days: int|null}>, staff: array<int, array{kind: string, ref: string, amount: int, days: int|null}>}>
     */
    private function cleanTiers(array $tiers): array
    {
        $clean = [];
        foreach (array_values($tiers) as $tier) {
            if (!is_array($tier)) {
                continue;
            }
            $clean[] = [
                'threshold' => max(0, (int)($tier['threshold'] ?? 0)),
                'rewards' => $this->cleanRewards((array)($tier['rewards'] ?? [])),
                'staff' => $this->cleanRewards((array)($tier['staff'] ?? [])),
            ];
        }

        return $clean;
    }

    /**
     * @param array<mixed> $rewards
     * @return array<int, array{kind: string, ref: string, amount: int, days: int|null}>
     */
    private function cleanRewards(array $rewards): array
    {
        $clean = [];
        foreach ($rewards as $reward) {
            if (!is_array($reward) || !in_array($reward['kind'] ?? '', ['item', 'officer', 'dark_matter'], true)) {
                continue;
            }
            if ($reward['kind'] !== 'dark_matter' && (string)($reward['ref'] ?? '') === '') {
                continue;
            }
            $days = $reward['days'] ?? null;
            $clean[] = [
                'kind' => (string)$reward['kind'],
                'ref' => (string)($reward['ref'] ?? ''),
                'amount' => max(1, (int)($reward['amount'] ?? 1)),
                'days' => $days === null || $days === '' || (int)$days <= 0 ? null : (int)$days,
            ];
        }

        return $clean;
    }

    /**
     * @param array<mixed> $tasks
     * @return array<int, array{type: string, target: string|null, amount: int, tritium: int}>
     */
    private function cleanTasks(array $tasks): array
    {
        $clean = [];
        foreach ($tasks as $task) {
            if (!is_array($task) || !isset(self::TASK_TYPES[$task['type'] ?? ''])) {
                continue;
            }
            $type = (string)$task['type'];
            $target = self::TASK_TYPES[$type]['target'] === null ? null : (string)($task['target'] ?? '');
            $clean[] = [
                'type' => $type,
                'target' => $target === '' ? null : $target,
                'amount' => self::TASK_TYPES[$type]['counted'] ? max(1, (int)($task['amount'] ?? 1)) : 1,
                'tritium' => max(0, (int)($task['tritium'] ?? 0)),
            ];
        }

        return $clean;
    }
}
