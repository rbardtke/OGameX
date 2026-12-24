<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use OGame\Exceptions\PlayerMessage;
use OGame\Facades\AppUtil;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\Services\DirectiveRegistry;
use OGame\Services\DirectiveService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;

/**
 * Directives (live's guided tasks): the overview layer, and tracking and collecting tasks. The layer is driven by
 * live's Directives script (IPI), which reads the JSON answers as text.
 */
class DirectivesController extends OGameController
{
    public function __construct(private DirectiveService $directives, private DirectiveRegistry $registry)
    {
    }

    /**
     * The Directives overview layer of one directive.
     */
    public function overlay(Request $request, PlayerService $player): View
    {
        abort_unless($this->directives->enabled(), 404);

        // Opening the overview is a mission of its own (Welcome Cadet!).
        $this->directives->recordEvent($player->getId(), 'open_overview');
        $this->directives->refresh($player);

        $chapterId = (int)$request->query('chapter', 1);
        if (!isset($this->directives->chapters()[$chapterId])) {
            $chapterId = 1;
        }

        $chapters = [];
        foreach ($this->directives->chapters() as $id => $chapter) {
            $chapters[$id] = [
                'roman' => $chapter['roman'],
                'collected' => $this->directives->chapterCollected($player->getId(), $id),
                'collectable' => $this->directives->collectableCount($player->getId(), $id),
            ];
        }

        $tasks = [];
        foreach ($this->directives->chapterTasks($player->getId(), $chapterId) as $task) {
            $definition = $this->registry->tasks()[$task['id']];
            $actions = [];
            foreach ($definition['actions'] as $index => $action) {
                $actions[] = ['title' => $this->directives->actionTitle($action), 'done' => $task['done'][$index]];
            }
            $tasks[] = $task + [
                'actions' => $actions,
                'reward' => $this->directives->scaledReward($definition['reward']),
                'image' => $this->imageUrl($definition['image']),
            ];
        }

        return view('ingame.directives.overlay')->with([
            'chapterId' => $chapterId,
            'chapter' => $this->directives->chapters()[$chapterId],
            'chapters' => $chapters,
            'tasks' => $tasks,
            'chapterReward' => $this->directives->scaledReward($this->directives->chapters()[$chapterId]['reward']),
            'chapterCollected' => $chapters[$chapterId]['collected'],
            'chapterComplete' => $this->directives->chapterComplete($player->getId(), $chapterId),
        ]);
    }

    /**
     * Track a task, or stop tracking it.
     */
    public function track(Request $request, PlayerService $player): Response
    {
        try {
            $this->directives->toggleTrack($player->getUser(), (int)$request->query('taskId'));
        } catch (Exception $e) {
            return $this->answer(['success' => false, 'error' => PlayerMessage::from($e)]);
        }

        return $this->answer([
            'success' => true,
            'trackedAction' => ['title' => $this->directives->trackedActionTitle($player->getId()) ?? '', 'highlights' => []],
        ]);
    }

    /**
     * Collect a completed task's rewards.
     */
    public function collectTask(Request $request, PlayerService $player): Response
    {
        $taskId = (int)$request->query('taskId');
        try {
            $reward = $this->directives->collectTask($player, $taskId);
        } catch (Exception $e) {
            return $this->answer(['success' => false, 'error' => PlayerMessage::from($e)]);
        }
        $chapterId = $this->registry->chapterOf($taskId);

        return $this->answer([
            'success' => true,
            'unclaimedRewards' => $chapterId !== null ? $this->directives->collectableCount($player->getId(), $chapterId) : 0,
            'claimedRewardsRendered' => $this->rewardText($reward),
        ]);
    }

    /**
     * Claim All: every task and the directive's own reward.
     */
    public function collectChapter(Request $request, PlayerService $player): Response
    {
        try {
            $reward = $this->directives->collectChapter($player, (int)$request->query('chapterId'));
        } catch (Exception $e) {
            return $this->answer(['success' => false, 'error' => PlayerMessage::from($e)]);
        }

        return $this->answer(['success' => true, 'claimedRewardsRendered' => $this->rewardText($reward)]);
    }

    /**
     * The picture of a task: its game object's (null: First Officer Nova, the layer's default).
     */
    private function imageUrl(string|null $machineName): string|null
    {
        if ($machineName === null) {
            return null;
        }
        $object = ObjectService::getObjectByMachineName($machineName);
        $folder = match ($object->type) {
            GameObjectType::Ship, GameObjectType::Defense => 'units',
            GameObjectType::Research => 'research',
            default => 'buildings',
        };

        return '/img/objects/' . $folder . '/' . $object->assets->imgSmall;
    }

    /**
     * Live's script parses the answer itself (JSON.parse), so it is sent as text.
     *
     * @param array<string, mixed> $data
     */
    private function answer(array $data): Response
    {
        return response((string)json_encode($data), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * @param array<string, int> $reward
     */
    private function rewardText(array $reward): string
    {
        $parts = [];
        foreach ($reward as $type => $amount) {
            if ($amount > 0) {
                $moduleReward = $this->registry->rewardType($type);
                $name = match (true) {
                    in_array($type, ['metal', 'crystal', 'deuterium', 'dark_matter'], true) => __('t_directives.reward_' . $type),
                    $moduleReward !== null => (string)($moduleReward['name'])(),
                    default => ObjectService::getUnitObjectByMachineName($type)->title,
                };
                $parts[] = $name . ': ' . AppUtil::formatNumber($amount);
            }
        }

        return __('t_directives.rewards_received') . ' ' . implode(', ', $parts);
    }
}
