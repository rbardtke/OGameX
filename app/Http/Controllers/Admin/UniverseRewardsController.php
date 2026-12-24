<?php

namespace OGame\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use OGame\Enums\Officer;
use OGame\Http\Controllers\OGameController;
use OGame\Services\ItemService;
use OGame\Services\ObjectService;
use OGame\Services\UniverseRewardsService;

/**
 * Admin setup of Universe Rewards: event time, Tritium bonus with the Commanding Staff, the rewards of each rank and
 * the tasks of each day.
 */
class UniverseRewardsController extends OGameController
{
    private const int REWARD_ROWS = 4;
    private const int STAFF_ROWS = 3;
    private const int TASK_ROWS = 10;

    public function index(UniverseRewardsService $rewards, ItemService $itemService): View
    {
        $config = $rewards->config();

        $rewardOptions = ['dark_matter:' => (string)__('t_rewards.dark_matter')];
        foreach (Officer::cases() as $officer) {
            $rewardOptions['officer:' . $officer->value] = (string)__('t_rewards.officer_' . $officer->value);
        }
        $items = [];
        foreach (array_keys(ItemService::items()) as $ref) {
            $item = $itemService->get($ref);
            $duration = $item['duration'] === null || $item['duration'] === 0 ? '' : ' (' . intdiv($item['duration'], 86400) . 'd)';
            $items['item:' . $ref] = $item['title'] . $duration;
        }
        $counts = array_count_values($items);
        foreach ($items as $key => $label) {
            if ($counts[$label] > 1) {
                $items[$key] = $label . ' [' . substr($key, 5, 6) . ']';
            }
        }
        asort($items);

        $targets = [];
        foreach (ObjectService::getShipObjects() as $ship) {
            $targets[$ship->machine_name] = $ship->title;
        }
        foreach (ObjectService::getDefenseObjects() as $defense) {
            $targets[$defense->machine_name] = $defense->title;
        }
        foreach (array_merge(ObjectService::getBuildingObjects(), ObjectService::getStationObjects()) as $building) {
            $targets[$building->machine_name] = $building->title;
        }

        return view('ingame.admin.universerewards')->with([
            'config' => $config,
            'start' => $config['start'] === null ? '' : Date::createFromTimestamp($config['start'], (string)config('app.timezone'))->format('Y-m-d\TH:i'),
            'end' => $config['end'] === null ? '' : Date::createFromTimestamp($config['end'], (string)config('app.timezone'))->format('Y-m-d\TH:i'),
            'rewardOptions' => $rewardOptions + $items,
            'targets' => $targets,
            'taskTypes' => array_keys(UniverseRewardsService::TASK_TYPES),
            'rewardRows' => self::REWARD_ROWS,
            'staffRows' => self::STAFF_ROWS,
            'taskRows' => self::TASK_ROWS,
        ]);
    }

    public function update(Request $request, UniverseRewardsService $rewards): RedirectResponse
    {
        if ($request->input('reset') === '1') {
            $rewards->reset();

            return redirect()->route('admin.universerewards.index')->with('success', __('t_rewards.admin.reset_done'));
        }

        $tiers = [];
        foreach ((array)$request->input('tiers', []) as $tier) {
            if (!is_array($tier)) {
                continue;
            }
            $tiers[] = [
                'threshold' => (int)($tier['threshold'] ?? 0),
                'rewards' => $this->rewards((array)($tier['rewards'] ?? [])),
                'staff' => $this->rewards((array)($tier['staff'] ?? [])),
            ];
        }
        $days = [];
        // The page sends the tasks as one field (see rewards-days-json.blade.php), a browser without scripts as fields.
        $sentDays = json_decode((string)$request->string('days_json'), true);
        foreach (is_array($sentDays) ? $sentDays : (array)$request->input('days', []) as $day => $tasks) {
            $days[(int)$day] = array_values(array_filter((array)$tasks, fn ($task): bool => is_array($task) && ($task['type'] ?? '') !== ''));
        }

        $rewards->saveConfig([
            'start' => $this->timestamp($request->input('start')),
            'end' => $this->timestamp($request->input('end')),
            'staff_bonus' => (int)$request->input('staff_bonus', UniverseRewardsService::DEFAULT_STAFF_BONUS),
            'day_count' => (int)$request->input('day_count', $rewards->dayCount()),
            'tiers' => $tiers,
            'days' => $days,
        ]);

        return redirect()->route('admin.universerewards.index')->with('success', __('t_rewards.admin.saved'));
    }

    /**
     * Form rows ("kind:ref" choice, amount, days) to rewards.
     *
     * @param array<mixed> $rows
     * @return array<int, array<string, mixed>>
     */
    private function rewards(array $rows): array
    {
        $rewards = [];
        foreach ($rows as $row) {
            if (!is_array($row) || ($row['reward'] ?? '') === '') {
                continue;
            }
            [$kind, $ref] = array_pad(explode(':', (string)$row['reward'], 2), 2, '');
            $rewards[] = ['kind' => $kind, 'ref' => $ref, 'amount' => (int)($row['amount'] ?? 1), 'days' => $row['days'] ?? null];
        }

        return $rewards;
    }

    private function timestamp(mixed $value): int|null
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        return (int)Date::createFromFormat('Y-m-d\TH:i', $value, (string)config('app.timezone'))?->timestamp;
    }
}
