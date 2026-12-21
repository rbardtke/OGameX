<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Enums\DarkMatterTransactionType;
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
        foreach (DirectiveConstants::TASKS as $taskId => $task) {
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
                $this->markDone($userId, $taskId, $index);
            }
        }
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
        foreach (DirectiveConstants::CHAPTERS[$chapterId]['tasks'] ?? [] as $taskId) {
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
        foreach (array_keys(DirectiveConstants::CHAPTERS) as $id) {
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
        $chapter = DirectiveConstants::CHAPTERS[$chapterId] ?? null;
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
            $scaled[$type] = $type === 'dark_matter' ? $amount : (int)($amount * $factor);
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
        return match ($action['type']) {
            'open_overview' => __('t_directives.action_open_overview'),
            'energy_positive' => __('t_directives.action_energy_positive'),
            'percent' => __('t_directives.action_percent', [
                'building' => ObjectService::getObjectByMachineName((string)$action['object'])->title,
                'percent' => (int)$action['percent'],
            ]),
            default => __('t_directives.action_building', [
                'building' => ObjectService::getObjectByMachineName((string)$action['object'])->title,
                'level' => (int)$action['level'],
            ]),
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
            default:
                return false;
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
    }
}
