<?php

namespace OGame\Services;

use Closure;
use OGame\GameConstants\DirectiveConstants;

/**
 * The Directives known in this universe: core's (DirectiveConstants) and those modules add while they are enabled
 * (the Lifeform module's Alien Life, Orion's Orion). Modules also add the mission types and reward types only they
 * can check or pay. One instance per application (bound as a singleton), so a module that is off adds nothing.
 *
 * A module registers in its provider's boot():
 *   resolve(DirectiveRegistry::class)->addChapter(6, [...], [5054 => [...], ...]);
 *   resolve(DirectiveRegistry::class)->addMissionType('lf_building', $check, $title);
 * Its texts go in its own lang/en/t_directives.php (merged into core's group): chapter titles, task_<id>,
 * description_<id> and the action texts its title closures use.
 */
class DirectiveRegistry
{
    /** @var array<int, array{roman: string, title: string, tasks: list<int>, reward: array<string, int>}> */
    private array $chapters = [];

    /** @var array<int, array{image: string|null, actions: list<array<string, int|string|bool>>, reward: array<string, int>}> */
    private array $tasks = [];

    /**
     * Mission types added by modules: whether the player's state fulfils a mission (null for event missions, which
     * the module records with DirectiveService::recordEvent()), and the mission's text.
     *
     * @var array<string, array{check: Closure|null, title: Closure}>
     */
    private array $missionTypes = [];

    /**
     * Reward types added by modules: how to pay one and its name.
     *
     * @var array<string, array{pay: Closure, name: Closure}>
     */
    private array $rewardTypes = [];

    public function __construct()
    {
        foreach (DirectiveConstants::CHAPTERS as $id => $chapter) {
            $this->addChapter($id, $chapter, array_intersect_key(DirectiveConstants::TASKS, array_flip($chapter['tasks'])));
        }
    }

    /**
     * Add a directive and its tasks.
     *
     * @param array{roman: string, title: string, tasks: list<int>, reward: array<string, int>} $chapter
     * @param array<int, array{image: string|null, actions: list<array<string, int|string|bool>>, reward: array<string, int>}> $tasks
     */
    public function addChapter(int $id, array $chapter, array $tasks): void
    {
        $this->chapters[$id] = $chapter;
        ksort($this->chapters);
        $this->tasks = $tasks + $this->tasks;
    }

    /**
     * Add a mission type only a module can check.
     *
     * @param Closure(PlayerService, array<string, int|string|bool>): bool|null $check Null for an event mission.
     * @param Closure(array<string, int|string|bool>): string $title
     */
    public function addMissionType(string $type, Closure|null $check, Closure $title): void
    {
        $this->missionTypes[$type] = ['check' => $check, 'title' => $title];
    }

    /**
     * Add a reward type only a module can pay (e.g. Orion's Lithium).
     *
     * @param Closure(PlayerService, int): void $pay
     * @param Closure(): string $name
     */
    public function addRewardType(string $type, Closure $pay, Closure $name): void
    {
        $this->rewardTypes[$type] = ['pay' => $pay, 'name' => $name];
    }

    /**
     * @return array<int, array{roman: string, title: string, tasks: list<int>, reward: array<string, int>}>
     */
    public function chapters(): array
    {
        return $this->chapters;
    }

    /**
     * @return array<int, array{image: string|null, actions: list<array<string, int|string|bool>>, reward: array<string, int>}>
     */
    public function tasks(): array
    {
        return $this->tasks;
    }

    /**
     * The directive a task belongs to.
     */
    public function chapterOf(int $taskId): int|null
    {
        foreach ($this->chapters as $id => $chapter) {
            if (in_array($taskId, $chapter['tasks'], true)) {
                return $id;
            }
        }

        return null;
    }

    /**
     * @return array{check: Closure|null, title: Closure}|null
     */
    public function missionType(string $type): array|null
    {
        return $this->missionTypes[$type] ?? null;
    }

    /**
     * @return array{pay: Closure, name: Closure}|null
     */
    public function rewardType(string $type): array|null
    {
        return $this->rewardTypes[$type] ?? null;
    }
}
