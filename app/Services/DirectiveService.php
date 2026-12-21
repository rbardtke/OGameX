<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Contracts\Lifeforms;
use OGame\Contracts\Orion;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Enums\LifeformSpecies;
use OGame\GameConstants\DirectiveConstants;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Models\UserDirectiveChapter;
use OGame\Models\UserDirectiveTask;

/**
 * Directives (live's guided tasks): which missions a player has done, the state of each task, and collecting the
 * rewards of tasks and directives. The tasks and their missions are in DirectiveConstants.
 *
 * Task states (as live's Directives script names them): none, tracked (shown in the left menu), completed (every
 * mission done, rewards to collect) and collected. A mission once done stays done.
 */
class DirectiveService
{
    public function __construct(private SettingsService $settings)
    {
    }

    public function enabled(): bool
    {
        return $this->settings->directivesEnabled();
    }

    /**
     * Mark the missions the player's state now fulfils (buildings, energy) in the tasks not collected yet.
     */
    public function refresh(PlayerService $player): void
    {
        if (!$this->enabled()) {
            return;
        }

        $rows = $this->rows($player->getId());
        $listed = array_merge(...array_values(array_map(fn (array $chapter): array => $chapter['tasks'], $this->chapters())));
        foreach (DirectiveConstants::TASKS as $taskId => $task) {
            if (!in_array($taskId, $listed, true)) {
                continue;
            }
            $row = $rows->get($taskId);
            if ($row?->collected_at !== null) {
                continue;
            }
            $done = $row->done_actions ?? [];
            foreach ($task['actions'] as $index => $action) {
                if (!in_array($index, $done, true) && $this->isFulfilled($player, $action)) {
                    $this->markDone($player->getId(), $taskId, $index);
                }
            }
        }
    }

    /**
     * Something the player did that a mission asks for (opening the overview, setting a production percentage):
     * the matching missions of the tasks not collected yet are done.
     */
    public function recordEvent(int $userId, string $type, string $object = '', int $value = 0): void
    {
        if (!$this->enabled()) {
            return;
        }

        $rows = $this->rows($userId);
        foreach (DirectiveConstants::TASKS as $taskId => $task) {
            if ($rows->get($taskId)?->collected_at !== null) {
                continue;
            }
            foreach ($task['actions'] as $index => $action) {
                if ($action['type'] !== $type) {
                    continue;
                }
                if ($type === 'percent' && (($action['object'] ?? '') !== $object || (int)($action['percent'] ?? 0) !== $value)) {
                    continue;
                }
                if ($type !== 'percent' && isset($action['object']) && $action['object'] !== $object) {
                    continue;
                }
                if (isset($action['amount']) && $type === 'artefacts_found') {
                    // A counted mission: done once the total reaches the amount.
                    $this->count($userId, $taskId, $index, $value, (int)$action['amount']);
                    continue;
                }
                $this->markDone($userId, $taskId, $index);
            }
        }
    }

    /**
     * The directives listed: those whose module (if any) is on.
     *
     * @return array<int, array{roman: string, title: string, tasks: list<int>, reward: array<string, int>, requires?: string}>
     */
    public function chapters(): array
    {
        return array_filter(DirectiveConstants::CHAPTERS, fn (array $chapter): bool => match ($chapter['requires'] ?? null) {
            'lifeforms' => resolve(Lifeforms::class)->enabled(),
            'orion' => resolve(Orion::class)->enabled(),
            default => true,
        });
    }

    /**
     * The state of every task of a directive for the player.
     *
     * @return list<array{id: int, state: string, done: list<bool>, progress: int, total: int}>
     */
    public function chapterTasks(int $userId, int $chapterId): array
    {
        $rows = $this->rows($userId);
        $tracked = (int)(User::where('id', $userId)->value('directive_tracked_task_id') ?? 0);
        $tasks = [];
        foreach ($this->chapters()[$chapterId]['tasks'] ?? [] as $taskId) {
            $actions = DirectiveConstants::TASKS[$taskId]['actions'];
            $doneIndexes = $rows->get($taskId)->done_actions ?? [];
            $done = [];
            foreach (array_keys($actions) as $index) {
                $done[] = in_array($index, $doneIndexes, true);
            }
            $progress = count(array_filter($done));
            $tasks[] = [
                'id' => $taskId,
                'state' => $this->state($rows->get($taskId), $progress === count($actions), $tracked === $taskId),
                'done' => $done,
                'progress' => $progress,
                'total' => count($actions),
            ];
        }

        return $tasks;
    }

    /**
     * Tasks with rewards to collect, in a directive (or in all).
     */
    public function collectableCount(int $userId, int|null $chapterId = null): int
    {
        $count = 0;
        foreach (array_keys($this->chapters()) as $id) {
            if ($chapterId !== null && $id !== $chapterId) {
                continue;
            }
            foreach ($this->chapterTasks($userId, $id) as $task) {
                $count += $task['state'] === 'completed' ? 1 : 0;
            }
        }

        return $count;
    }

    /**
     * Whether a directive's completion reward was claimed.
     */
    public function chapterCollected(int $userId, int $chapterId): bool
    {
        return UserDirectiveChapter::where('user_id', $userId)->where('chapter_id', $chapterId)->exists();
    }

    /**
     * Whether every task of a directive has its missions done (or was collected).
     */
    public function chapterComplete(int $userId, int $chapterId): bool
    {
        foreach ($this->chapterTasks($userId, $chapterId) as $task) {
            if (!in_array($task['state'], ['completed', 'collected'], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Track a task (shown in the left menu), or stop tracking it.
     *
     * @throws Exception When the task is unknown.
     */
    public function toggleTrack(User $user, int $taskId): void
    {
        if (!isset(DirectiveConstants::TASKS[$taskId])) {
            throw new Exception(__('t_directives.error_unknown_task'));
        }
        $user->directive_tracked_task_id = $user->directive_tracked_task_id === $taskId ? null : $taskId;
        $user->save();
    }

    /**
     * The next mission of the tracked task, for the left menu, or null.
     */
    public function trackedActionTitle(int $userId): string|null
    {
        $taskId = (int)(User::where('id', $userId)->value('directive_tracked_task_id') ?? 0);
        $task = DirectiveConstants::TASKS[$taskId] ?? null;
        if ($task === null) {
            return null;
        }
        $done = $this->rows($userId)->get($taskId)->done_actions ?? [];
        foreach ($task['actions'] as $index => $action) {
            if (!in_array($index, $done, true)) {
                return $this->actionTitle($action);
            }
        }

        return null;
    }

    /**
     * Collect a completed task's rewards.
     *
     * @return array<string, int> The rewards paid.
     * @throws Exception When the task is not completed or already collected.
     */
    public function collectTask(PlayerService $player, int $taskId): array
    {
        $task = DirectiveConstants::TASKS[$taskId] ?? null;
        if (!$this->enabled() || $task === null) {
            throw new Exception(__('t_directives.error_unknown_task'));
        }

        return DB::transaction(function () use ($player, $taskId, $task) {
            User::where('id', $player->getId())->lockForUpdate()->first();
            $row = UserDirectiveTask::where('user_id', $player->getId())->where('task_id', $taskId)->first();
            if ($row === null || $row->collected_at !== null || count($row->done_actions ?? []) < count($task['actions'])) {
                throw new Exception(__('t_directives.error_not_completed'));
            }
            $row->collected_at = (int)Date::now()->timestamp;
            $row->save();

            $reward = $this->scaledReward($task['reward']);
            $this->pay($player, $reward);

            return $reward;
        });
    }

    /**
     * Claim All: collect every task of a directive not collected yet and the directive's own reward. Every task must
     * be completed.
     *
     * @return array<string, int> The rewards paid.
     * @throws Exception When a task is not completed or the directive was claimed.
     */
    public function collectChapter(PlayerService $player, int $chapterId): array
    {
        $chapter = $this->chapters()[$chapterId] ?? null;
        if (!$this->enabled() || $chapter === null) {
            throw new Exception(__('t_directives.error_unknown_task'));
        }

        return DB::transaction(function () use ($player, $chapterId, $chapter) {
            User::where('id', $player->getId())->lockForUpdate()->first();
            if ($this->chapterCollected($player->getId(), $chapterId) || !$this->chapterComplete($player->getId(), $chapterId)) {
                throw new Exception(__('t_directives.error_not_completed'));
            }

            $now = (int)Date::now()->timestamp;
            $total = [];
            foreach ($chapter['tasks'] as $taskId) {
                $row = UserDirectiveTask::where('user_id', $player->getId())->where('task_id', $taskId)->first();
                if ($row === null || $row->collected_at !== null) {
                    continue;
                }
                $row->collected_at = $now;
                $row->save();
                foreach ($this->scaledReward(DirectiveConstants::TASKS[$taskId]['reward']) as $type => $amount) {
                    $total[$type] = ($total[$type] ?? 0) + $amount;
                }
            }
            foreach ($this->scaledReward($chapter['reward']) as $type => $amount) {
                $total[$type] = ($total[$type] ?? 0) + $amount;
            }
            UserDirectiveChapter::create(['user_id' => $player->getId(), 'chapter_id' => $chapterId, 'collected_at' => $now]);

            $this->pay($player, $total);

            return $total;
        });
    }

    /**
     * A reward as paid: resources times the economy speed when the admin setting asks for it (dark matter not).
     *
     * @param array<string, int> $reward
     * @return array<string, int>
     */
    public function scaledReward(array $reward): array
    {
        $factor = $this->settings->directivesScaleWithEconomy() ? max(1, $this->settings->economySpeed()) : 1;
        $scaled = [];
        foreach ($reward as $type => $amount) {
            // Resources scale; dark matter and ships do not.
            $scaled[$type] = in_array($type, ['metal', 'crystal', 'deuterium'], true) ? (int)($amount * $factor) : $amount;
        }

        return $scaled;
    }

    /**
     * The text of a mission ("Upgrade Metal Mine to level 1").
     *
     * @param array<string, int|string> $action
     */
    public function actionTitle(array $action): string
    {
        $object = isset($action['object']) && !in_array($action['type'], ['orion_tab'], true)
            ? ObjectService::getObjectByMachineName((string)$action['object'])
            : null;
        $name = isset($action['name']) ? __((string)$action['name']) : (string)$object?->title;

        return match ($action['type']) {
            'building' => __('t_directives.action_building', ['building' => $name, 'level' => (int)$action['level']]),
            'research' => __('t_directives.action_research', ['research' => $name, 'level' => (int)$action['level']]),
            'ships' => __('t_directives.action_ships', ['ship' => $name, 'amount' => (int)$action['amount']]),
            'teardown' => __('t_directives.action_teardown', ['building' => $name]),
            'building_colony' => __('t_directives.action_building_colony', ['building' => $name, 'level' => (int)$action['level']]),
            'percent' => __('t_directives.action_percent', ['building' => $name, 'percent' => (int)$action['percent']]),
            'techtree', 'expedition', 'orion_tab' => __('t_directives.action_' . $action['type'] . '_' . $action['object']),
            'lf_building' => __('t_directives.action_lf_building', ['building' => $name, 'level' => (int)$action['level']]),
            'lf_research_slot' => __('t_directives.action_lf_research', ['research' => $name, 'level' => (int)$action['level']]),
            'lf_slot_unlocked' => __('t_directives.action_lf_slot_unlocked', ['slot' => (int)$action['slot']]),
            'lf_slot_chosen' => __('t_directives.action_lf_slot_chosen', ['slot' => (int)$action['slot']]),
            'artefacts_found' => __('t_directives.action_artefacts_found', ['amount' => (int)$action['amount']]),
            'building_nth' => __('t_directives.action_building_nth_' . (int)$action['nth'], ['building' => __('t_directives.name_ias'), 'level' => (int)$action['level']]),
            default => __('t_directives.action_' . $action['type']),
        };
    }

    /**
     * @param array<string, int|string> $action
     */
    private function isFulfilled(PlayerService $player, array $action): bool
    {
        switch ($action['type']) {
            case 'building':
                foreach ($player->planets->allPlanets() as $planet) {
                    if ($planet->getObjectLevel((string)$action['object']) >= (int)$action['level']) {
                        return true;
                    }
                }

                return false;
            case 'energy_positive':
                return $player->planets->current()->energy()->get() >= 0;
            case 'research':
                return $player->getResearchLevel((string)$action['object']) >= (int)$action['level'];
            case 'ships':
                $amount = 0;
                foreach ($player->planets->all() as $body) {
                    $amount += $body->getObjectAmount((string)$action['object']);
                }

                return $amount >= (int)$action['amount'];
            case 'alliance':
                return $player->getUser()->alliance_id !== null;
            case 'colonise':
                return count($player->planets->allPlanets()) > 1;
            case 'character_class':
                return $player->getUser()->character_class !== null;
            case 'building_nth':
                $count = 0;
                foreach ($player->planets->allPlanets() as $planet) {
                    $count += $planet->getObjectLevel((string)$action['object']) >= (int)$action['level'] ? 1 : 0;
                }

                return $count >= (int)$action['nth'];
            case 'lf_assigned':
            case 'lf_building':
            case 'lf_research_slot':
            case 'lf_slot_unlocked':
            case 'lf_slot_chosen':
                return $this->lifeformFulfilled($player, $action);
            case 'building_colony':
                $home = $player->planets->first()?->getPlanetId();
                foreach ($player->planets->allPlanets() as $planet) {
                    if ($planet->getPlanetId() !== $home && $planet->getObjectLevel((string)$action['object']) >= (int)$action['level']) {
                        return true;
                    }
                }

                return false;
            default:
                return false;
        }
    }

    /**
     * The lifeform missions, on any of the player's planets (assumed): the planet species' own buildings, and its
     * research slots.
     *
     * @param array<string, int|string> $action
     */
    private function lifeformFulfilled(PlayerService $player, array $action): bool
    {
        $lifeforms = resolve(Lifeforms::class);
        if (!$lifeforms->enabled()) {
            return false;
        }
        foreach ($player->planets->allPlanets() as $planet) {
            $species = $lifeforms->getSpecies($planet);
            if ($species === LifeformSpecies::None) {
                continue;
            }
            $met = match ($action['type']) {
                'lf_assigned' => true,
                'lf_building' => $lifeforms->getBuildingLevel($planet, $species->buildingId((int)$action['index'])) >= (int)$action['level'],
                'lf_research_slot' => $lifeforms->getResearchSlot($planet, (int)$action['slot'])['level'] >= (int)$action['level'],
                'lf_slot_unlocked' => $lifeforms->getResearchSlot($planet, (int)$action['slot'])['unlocked'],
                default => $lifeforms->getResearchSlot($planet, (int)$action['slot'])['research_id'] > 0,
            };
            if ($met) {
                return true;
            }
        }

        return false;
    }

    /**
     * Add to a counted mission's total; it is done once the total reaches $target.
     */
    private function count(int $userId, int $taskId, int $index, int $add, int $target): void
    {
        DB::transaction(function () use ($userId, $taskId, $index, $add) {
            $row = UserDirectiveTask::where('user_id', $userId)->where('task_id', $taskId)->lockForUpdate()->first()
                ?? new UserDirectiveTask(['user_id' => $userId, 'task_id' => $taskId, 'done_actions' => []]);
            $counters = $row->counters ?? [];
            $counters[$index] = (int)($counters[$index] ?? 0) + max(0, $add);
            $row->counters = $counters;
            $row->save();
        });
        $total = (int)(UserDirectiveTask::where('user_id', $userId)->where('task_id', $taskId)->first()?->counters[$index] ?? 0);
        if ($total >= $target) {
            $this->markDone($userId, $taskId, $index);
        }
    }

    private function state(UserDirectiveTask|null $row, bool $allDone, bool $tracked): string
    {
        if ($row?->collected_at !== null) {
            return 'collected';
        }
        if ($allDone) {
            return 'completed';
        }

        return $tracked ? 'tracked' : 'none';
    }

    private function markDone(int $userId, int $taskId, int $index): void
    {
        DB::transaction(function () use ($userId, $taskId, $index) {
            $row = UserDirectiveTask::where('user_id', $userId)->where('task_id', $taskId)->lockForUpdate()->first()
                ?? new UserDirectiveTask(['user_id' => $userId, 'task_id' => $taskId, 'done_actions' => []]);
            $done = $row->done_actions ?? [];
            if (in_array($index, $done, true)) {
                return;
            }
            $done[] = $index;
            sort($done);
            $row->done_actions = $done;
            $row->save();
        });
    }

    /**
     * @return Collection<int, UserDirectiveTask> Keyed by task id.
     */
    private function rows(int $userId): Collection
    {
        return UserDirectiveTask::where('user_id', $userId)->get()->keyBy('task_id');
    }

    /**
     * Pay a reward: resources to the current planet (assumed), dark matter to the player.
     *
     * @param array<string, int> $reward
     */
    private function pay(PlayerService $player, array $reward): void
    {
        $resources = new Resources($reward['metal'] ?? 0, $reward['crystal'] ?? 0, $reward['deuterium'] ?? 0, 0);
        if ($resources->any()) {
            $player->planets->current()->addResources($resources);
        }
        if (($reward['dark_matter'] ?? 0) > 0) {
            resolve(DarkMatterService::class)->credit($player->getUser(), $reward['dark_matter'], DarkMatterTransactionType::DIRECTIVES->value, 'Directives');
        }
        if (($reward['lithium'] ?? 0) > 0) {
            resolve(Orion::class)->creditLithiumIgnoringCap($player->getUser(), $reward['lithium']);
        }
        foreach ($reward as $type => $amount) {
            if (!in_array($type, ['metal', 'crystal', 'deuterium', 'dark_matter', 'lithium'], true) && $amount > 0) {
                $player->planets->current()->addUnit($type, $amount);
            }
        }
    }
}
