<?php

namespace Modules\Lifeform\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use Modules\Lifeform\GameConstants\ArtefactShopConstants;
use Modules\Lifeform\Services\ArtefactShopService;
use OGame\Facades\AppUtil;
use OGame\GameConstants\ItemConstants;
use OGame\Http\Controllers\OGameController;
use OGame\Models\User;
use OGame\Services\ItemService;

/**
 * Admin setup of the Artefact Shop: event time, artefact cap and the reward tiers.
 */
class ArtefactShopController extends OGameController
{
    public function index(ArtefactShopService $shop, ItemService $itemService): View
    {
        $config = $shop->config();
        $options = [];
        foreach (array_keys(ItemConstants::ITEMS) as $ref) {
            $item = $itemService->get($ref);
            $duration = match (true) {
                $item['duration'] === null => __('t_items.duration_permanent'),
                $item['duration'] === 0 => __('t_items.duration_now'),
                default => AppUtil::formatTimeDuration($item['duration']),
            };
            $source = $item['price'] === null ? __('t_items.artefact_shop.admin_not_in_shop') : number_format($item['price'], 0, ',', ',') . ' DM';
            $options[$ref] = $item['title'] . ' (' . $duration . ', ' . $source . ')';
        }
        // Labels must be unique for the game's dropdowns: add the reference where two items read the same.
        $counts = array_count_values($options);
        foreach ($options as $ref => $label) {
            if ($counts[$label] > 1) {
                $options[$ref] = $label . ' [' . substr($ref, 0, 6) . ']';
            }
        }
        asort($options);

        return view('lifeform::admin.artefactshop')->with([
            'config' => $config,
            'start' => $config['start'] === null ? '' : $this->time($config['start'])->format('Y-m-d\TH:i'),
            'end' => $config['end'] === null ? '' : $this->time($config['end'])->format('Y-m-d\TH:i'),
            'options' => $options,
            'tierCount' => max(count($config['tiers']), count(ArtefactShopConstants::DEFAULT_TIERS)),
            'itemsPerTier' => ArtefactShopConstants::ITEMS_PER_TIER,
        ]);
    }

    public function update(Request $request, ArtefactShopService $shop): RedirectResponse
    {
        if ($request->input('reset') === '1') {
            $tiers = ArtefactShopConstants::DEFAULT_TIERS;
        } else {
            $tiers = [];
            foreach ((array)$request->input('tiers', []) as $tier) {
                if (!is_array($tier)) {
                    continue;
                }
                $tiers[] = [
                    'price' => (int)($tier['price'] ?? 0),
                    'items' => array_values(array_filter((array)($tier['items'] ?? []), fn ($r): bool => is_array($r) && ($r['ref'] ?? '') !== '')),
                    'bonus' => is_array($tier['bonus'] ?? null) && ($tier['bonus']['ref'] ?? '') !== '' ? $tier['bonus'] : null,
                ];
            }
        }
        $shop->saveConfig([
            'start' => $this->timestamp($request->input('start')),
            'end' => $this->timestamp($request->input('end')),
            'cap' => (int)$request->input('cap', ArtefactShopConstants::DEFAULT_ARTEFACT_CAP),
            'bonus_per_day' => (int)$request->input('bonus_per_day', ArtefactShopConstants::DEFAULT_BONUS_MISSIONS_PER_DAY),
            'bonus_artefact_chance' => (int)$request->input('bonus_artefact_chance', ArtefactShopConstants::DEFAULT_BONUS_ARTEFACT_CHANCE),
            'tiers' => $tiers,
        ]);

        return redirect()->route('admin.artefactshop.index')->with('success', __('t_items.artefact_shop.admin_saved'));
    }

    public function grant(Request $request, ArtefactShopService $shop): RedirectResponse
    {
        $user = User::query()->where('username', (string)$request->input('username'))->first();
        if ($user === null) {
            return redirect()->route('admin.artefactshop.index')->with('error', __('t_items.artefact_shop.admin_no_user'));
        }
        $added = $shop->addArtefacts($user->id, max(0, (int)$request->input('amount')));

        return redirect()->route('admin.artefactshop.index')->with('success', __('t_items.artefact_shop.admin_granted', ['amount' => $added, 'user' => $user->username]));
    }

    private function timestamp(mixed $value): int|null
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        return (int)Date::createFromFormat('Y-m-d\TH:i', $value, (string)config('app.timezone'))?->timestamp;
    }

    private function time(int $timestamp): Carbon
    {
        return Date::createFromTimestamp($timestamp, (string)config('app.timezone'));
    }
}
