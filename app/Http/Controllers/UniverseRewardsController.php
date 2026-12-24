<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use OGame\Exceptions\PlayerMessage;
use OGame\Facades\AppUtil;
use OGame\Services\DarkMatterService;
use OGame\Services\ItemService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\UniverseRewardsService;
use RuntimeException;

/**
 * Universe Rewards page: the day's tasks, the rank tabs and picking a reward. The game's own Rewarding script
 * loads the tabs from fetchTasks / fetchRewards and posts the choice.
 */
class UniverseRewardsController extends OGameController
{
    public function index(PlayerService $player, UniverseRewardsService $rewards): View
    {
        $this->setBodyId('rewarding');
        $active = $rewards->isActive();
        $config = $rewards->config();
        $progress = $active ? $rewards->progress($player->getId()) : null;
        $claimed = $progress->claimed ?? [];
        $tiers = [];
        foreach ($config['tiers'] as $i => $tier) {
            $tiers[$i + 1] = $tier['threshold'];
        }
        $currentTier = 1;
        foreach ($tiers as $rank => $threshold) {
            if (isset($claimed[$rank]) || ($progress !== null && $progress->tritium >= $threshold && $rank < count($tiers))) {
                $currentTier = min(count($tiers), $rank + 1);
            }
        }

        return view('ingame.universerewards.index', [
            'active' => $active,
            'tiers' => $tiers,
            'claimed' => $claimed,
            'currentTier' => $currentTier,
            'day' => $rewards->day(),
            'eventDays' => $rewards->dayCount(),
            'nextTasksAt' => $rewards->nextTasksAt(),
        ]);
    }

    /**
     * The Tasks tab.
     */
    public function tasks(PlayerService $player, UniverseRewardsService $rewards): JsonResponse
    {
        $progress = $rewards->isActive() ? $rewards->progress($player->getId()) : null;
        $tasks = [];
        foreach ($rewards->tasksToday() as $index => $task) {
            $entry = $progress?->tasks['d' . $rewards->day() . 't' . $index] ?? ['progress' => 0, 'done' => false];
            $tasks[$task['tritium']][] = $task + [
                'progress' => $entry['progress'],
                'done' => $entry['done'],
                'target_name' => $this->targetName($task['target']),
            ];
        }
        ksort($tasks);

        return $this->tab(view('ingame.universerewards.partials.tasks', [
            'groups' => $tasks,
            'tritium' => $progress->tritium ?? 0,
            'staffBonus' => $rewards->config()['staff_bonus'],
        ])->render());
    }

    /**
     * A rank tab.
     */
    public function rewards(Request $request, PlayerService $player, UniverseRewardsService $rewards, ItemService $itemService): JsonResponse
    {
        $tier = max(1, (int)$request->input('tier', 1));
        $rank = $rewards->config()['tiers'][$tier - 1] ?? ['threshold' => 0, 'rewards' => [], 'staff' => []];
        $progress = $rewards->isActive() ? $rewards->progress($player->getId()) : null;
        $tritium = $progress->tritium ?? 0;
        $claim = $progress?->claimed[$tier] ?? null;

        return $this->tab(view('ingame.universerewards.partials.rank', [
            'tier' => $tier,
            'threshold' => $rank['threshold'],
            'tritium' => $tritium,
            'reached' => $progress !== null && $tritium >= $rank['threshold'],
            'claim' => $claim,
            'rewards' => array_map(fn (array $reward): array => $this->describe($reward, $rewards, $itemService), $rank['rewards']),
            'staff' => array_map(fn (array $reward): array => $this->describe($reward, $rewards, $itemService), $rank['staff']),
            'hasStaff' => $rewards->hasCommandingStaff($player->getUser()),
        ])->render());
    }

    /**
     * Picks a reward of a rank. Answers JSON as text, the way the game's script reads it.
     */
    public function submit(Request $request, PlayerService $player, UniverseRewardsService $rewards, ItemService $itemService, DarkMatterService $darkMatterService): Response
    {
        $tier = (int)$request->input('selectedTier');
        $index = (int)$request->input('selectedReward');
        try {
            $result = $rewards->claim($player->getUser(), $tier, $index, $itemService, $darkMatterService);
            $reward = $rewards->config()['tiers'][$tier - 1]['rewards'][$index];
            $name = $rewards->rewardName($reward, $itemService);
            $data = [
                'status' => 'success',
                'message' => (string)__('t_rewards.reward_selected', ['reward' => $name]),
                'rewardSelected' => (string)__('t_rewards.reward_selected', ['reward' => $name]),
                'selectedTier' => $tier,
                'selectedReward' => $index,
                'allOfficers' => $result['staff'],
            ];
        } catch (RuntimeException $e) {
            $data = ['status' => 'failure', 'errors' => [['message' => PlayerMessage::from($e)]]];
        }
        $data['newAjaxToken'] = csrf_token();

        return response((string)json_encode($data), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * A reward with what the rank tab shows: name, picture and quantity.
     *
     * @param array{kind: string, ref: string, amount: int, days: int|null} $reward
     * @return array<string, mixed>
     */
    private function describe(array $reward, UniverseRewardsService $rewards, ItemService $itemService): array
    {
        return $reward + [
            'name' => $rewards->rewardName($reward, $itemService),
            'image' => $reward['kind'] === 'item' && $itemService->exists($reward['ref']) ? $itemService->pictures($reward['ref'])[0] : null,
            'quantity' => $reward['kind'] === 'officer' ? (string)__('t_rewards.days', ['days' => $reward['days'] ?? 1]) : AppUtil::formatNumber($reward['amount']),
        ];
    }

    private function tab(string $html): JsonResponse
    {
        return response()->json(['target' => 'rewards', 'content' => ['rewards' => $html], 'newAjaxToken' => csrf_token()]);
    }

    private function targetName(string|null $machineName): string
    {
        if ($machineName === null) {
            return '';
        }
        try {
            return ObjectService::getObjectByMachineName($machineName)->title;
        } catch (Exception) {
            return $machineName;
        }
    }
}
