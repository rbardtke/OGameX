<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use OGame\Contracts\Orion;
use OGame\Exceptions\PlayerMessage;
use OGame\Facades\AppUtil;
use OGame\Services\ItemActivationService;
use OGame\Services\ItemPurchaseService;
use OGame\Services\ItemService;
use OGame\Services\PlayerService;
use OGame\Services\ShopCategoryService;
use OGame\Services\UniverseRewardsService;
use RuntimeException;

class ShopController extends OGameController
{
    /**
     * Shows the shop index page
     *
     * @return View
     */
    public function index(PlayerService $player, ItemService $itemService, ItemActivationService $activationService, ShopCategoryService $categories): View
    {
        $this->setBodyId('shop');

        resolve(UniverseRewardsService::class)->track($player->getId(), 'visit_shop');

        return view('ingame.shop.index', [
            'shopGroups' => $this->shopGroups($player, $itemService, $activationService, $categories),
            'inventory' => $inventory = $this->inventory($player, $itemService, $activationService, $categories),
            'inventoryGroups' => $this->inventoryGroups($inventory, $categories),
            'activeItems' => $this->activeItems($player, $itemService, $activationService),
        ]);
    }

    /**
     * The overview's "Items that can be activated" panel (the buff bar's + button): the items the player holds,
     * then the shop's items, each with its details and Activate / Buy & Activate.
     *
     * @return View
     */
    public function activationPanel(Request $request, PlayerService $player, ItemService $itemService, ItemActivationService $activationService, ShopCategoryService $categories): View
    {
        // Items running for this planet or the account, with their time left: they are extended, not activated.
        $now = (int)Date::now()->timestamp;
        $planetId = $player->planets->current()->getPlanetId();
        $running = [];
        foreach ($activationService->running($player->getId()) as $activation) {
            if ($activation->planet_id === null || $activation->planet_id === $planetId) {
                $running[$activation->item_ref] = max($running[$activation->item_ref] ?? 0, (int)$activation->expires_at - $now);
            }
        }

        $items = [];
        $held = [];
        foreach ($this->inventory($player, $itemService, $activationService, $categories) as $row) {
            $items[] = $row + ['kind' => 'inventory'];
            $held[$row['ref']] = true;
        }
        // The shop's items in its order (the 'all' group, or every group when the admin removed it).
        $shopGroups = $this->shopGroups($player, $itemService, $activationService, $categories);
        $shopRows = isset($shopGroups['all']) ? $shopGroups['all']['items'] : array_merge(...array_values(array_column($shopGroups, 'items')));
        foreach ($shopRows as $row) {
            if (!isset($held[$row['ref']])) {
                $items[] = $row + ['kind' => 'shop'];
                $held[$row['ref']] = true;
            }
        }

        // The item opened from the buff bar is selected; a running item that is neither held nor sold is added.
        $selected = (string)$request->input('type');
        if ($selected !== '' && !isset($held[$selected]) && isset($running[$selected]) && $itemService->exists($selected)) {
            $item = $itemService->get($selected);
            $items[] = $item + [
                'kind' => 'shop',
                'amount' => 0,
                'tooltip' => $itemService->tooltip($selected, 0),
                'tile_images' => $this->tileImages($item, []),
                'affordable' => false,
                'refusal' => null,
                'duration_label' => $this->durationLabel($item['duration']),
            ];
        }
        $selectedIndex = 0;
        foreach ($items as $index => $row) {
            $items[$index]['time_left'] = isset($running[$row['ref']]) ? AppUtil::formatTimeDuration(max(0, $running[$row['ref']])) : null;
            if ($row['ref'] === $selected && $selectedIndex === 0) {
                $selectedIndex = $index;
            }
        }

        return view('ingame.overview.activate-items', ['items' => $items, 'selectedIndex' => $selectedIndex]);
    }

    /**
     * Buy an item for Dark Matter, optionally activating it at once on the current planet or moon.
     */
    public function buy(Request $request, PlayerService $player, ItemPurchaseService $purchaseService): JsonResponse
    {
        $ref = (string)$request->input('ref');
        try {
            if ((int)$request->input('activate') === 1) {
                $message = $purchaseService->buyAndActivate($player, $player->planets->current(), $ref);
            } else {
                $purchaseService->buy($player->getId(), $ref);
                $message = __('t_items.shop.bought', ['item' => __('t_items.' . ItemService::items()[$ref]['type'] . '.title')]);
            }
        } catch (RuntimeException $e) {
            return response()->json(['error' => true, 'message' => PlayerMessage::from($e)]);
        }

        return response()->json(['error' => false, 'message' => $message]);
    }

    /**
     * The catalogue items the shop sells, grouped in live's categories (the same as the inventory's).
     *
     * @return array<string, array{label: string, items: array<int, array<string, mixed>>}>
     */
    private function shopGroups(PlayerService $player, ItemService $itemService, ItemActivationService $activationService, ShopCategoryService $categories): array
    {
        $groups = [];
        foreach ($categories->categoriesFor('shop') as $key => $label) {
            $groups[$key] = ['label' => $label, 'items' => []];
        }
        $images = array_column($this->getShopItems(), 'image_hash', 'ref');
        $darkMatter = (int)$player->getUser()->dark_matter;
        $body = $player->planets->current();
        $inventory = $itemService->inventory($player->getId());
        foreach (array_keys(ItemService::items()) as $ref) {
            $item = $itemService->get($ref);
            if ($item['price'] === null) {
                continue;
            }
            $amount = $inventory[$ref] ?? 0;
            $row = $item + [
                'tooltip' => $itemService->tooltip($ref, $amount),
                'image_url' => isset($images[$ref]) ? '/img/icons/' . $images[$ref] . '-100x.png' : null,
                'affordable' => $darkMatter >= $item['price'],
                'refusal' => $activationService->refusal($ref, $body),
                'buy_refusal' => $activationService->universeRefusal($ref),
                'duration_label' => $this->durationLabel($item['duration']),
                'tile_images' => $this->tileImages($item, $images),
                'amount' => $amount,
            ] + $this->packageInfo($player, $ref, $activationService);
            foreach (['all', $categories->categoryOf($item)] as $group) {
                if ($group !== null && isset($groups[$group])) {
                    $groups[$group]['items'][] = $row;
                }
            }
        }

        return $groups;
    }

    /**
     * Activate an item from the inventory on the current planet or moon.
     */
    public function activate(Request $request, PlayerService $player, ItemActivationService $activationService): JsonResponse
    {
        try {
            $message = $activationService->activate($player, $player->planets->current(), (string)$request->input('ref'));
        } catch (RuntimeException $e) {
            return response()->json(['error' => true, 'message' => PlayerMessage::from($e)]);
        }

        return response()->json(['error' => false, 'message' => $message]);
    }

    /**
     * Items the player holds, with whether they can be activated on the current planet or moon.
     *
     * @return array<int, array<string, mixed>>
     */
    private function inventory(PlayerService $player, ItemService $itemService, ItemActivationService $activationService, ShopCategoryService $categories): array
    {
        $images = array_column($this->getShopItems(), 'image_hash', 'ref');
        $body = $player->planets->current();
        $darkMatter = (int)$player->getUser()->dark_matter;
        $limited = $itemService->timeLimited($player->getId());
        $rows = [];
        foreach ($itemService->inventory($player->getId()) as $ref => $amount) {
            if (!$itemService->exists($ref)) {
                continue;
            }
            $item = $itemService->get($ref);
            $row = $item + [
                'tooltip' => $itemService->tooltip($ref, $amount),
                'image_url' => isset($images[$ref]) ? '/img/icons/' . $images[$ref] . '-100x.png' : null,
                'tile_images' => $this->tileImages($item, $images),
                'affordable' => $item['price'] !== null && $darkMatter >= $item['price'],
                'duration_label' => $this->durationLabel($item['duration']),
                'refusal' => $activationService->refusal($ref, $body),
                'buy_refusal' => $activationService->universeRefusal($ref),
            ] + $this->packageInfo($player, $ref, $activationService);
            // Time-limited items get their own tile in Time-Limited Items; the rest stays in the item's category.
            $timeLimited = $limited[$ref]['amount'] ?? 0;
            if ($amount - $timeLimited > 0) {
                $rows[] = $row + ['amount' => $amount - $timeLimited, 'inventory_group' => $categories->categoryOf($item), 'expires_in' => null];
            }
            if ($timeLimited > 0) {
                $rows[] = $row + [
                    'amount' => $timeLimited,
                    'inventory_group' => 'time_limited',
                    'expires_in' => AppUtil::formatTimeDuration(max(0, $limited[$ref]['expires_at'] - (int)Date::now()->timestamp)),
                ];
            }
        }

        return $rows;
    }

    /**
     * The picture layers of an item tile. Speed-up items have only small catalogue pictures; their full-size
     * shop picture is used instead.
     *
     * @param array{ref: string, image: string, image_fallback: string} $item
     * @param array<string, string> $images
     * @return array<int, string>
     */
    private function tileImages(array $item, array $images): array
    {
        return array_map(fn (string $path): string => "url('" . $path . "')", resolve(ItemService::class)->pictures($item['ref']));
    }

    /**
     * For a resource package: live's line with what it gives from all planets, and whether the current planet's
     * storage is too small for it.
     *
     * @return array{package_text: string|null, storage_warning: bool}
     */
    private function packageInfo(PlayerService $player, string $ref, ItemActivationService $activationService): array
    {
        $type = ItemService::types()[ItemService::items()[$ref]['type']];
        if ($type['category'] !== 'resource_package') {
            return ['package_text' => null, 'storage_warning' => false];
        }
        $package = $activationService->packageResources($player, $ref);
        $body = $player->planets->current();
        $tooMuch = $package->metal->get() > $body->metalStorage()->get() - $body->metal()->get()
            || $package->crystal->get() > $body->crystalStorage()->get() - $body->crystal()->get()
            || $package->deuterium->get() > $body->deuteriumStorage()->get() - $body->deuterium()->get();
        $resource = (string)$type['resource'];
        if ($resource === 'all') {
            $text = __('t_items.package_all', [
                'metal' => AppUtil::formatNumber($package->metal->get()),
                'crystal' => AppUtil::formatNumber($package->crystal->get()),
                'deuterium' => AppUtil::formatNumber($package->deuterium->get()),
            ]);
        } else {
            $amount = AppUtil::formatNumber($package->{$resource}->get());
            $title = __('t_items.resource_' . $resource);
            $text = $type['value'] === null
                ? __('t_items.package_one', ['resource' => strtolower($title), 'amount' => $amount, 'resource_title' => $title])
                : __('t_items.package_hours', ['hours' => $type['value'], 'resource' => strtolower($title), 'amount' => $amount, 'resource_title' => $title]);
        }

        return ['package_text' => (string)$text, 'storage_warning' => $tooMuch];
    }

    /**
     * An item's duration as the shop shows it: "now", "Permanent" or a time.
     */
    private function durationLabel(int|null $duration): string
    {
        if ($duration === null) {
            return (string)__('t_items.duration_permanent');
        }

        return $duration === 0 ? (string)__('t_items.duration_now') : AppUtil::formatTimeDuration($duration);
    }

    /**
     * The inventory's categories in order, each with the item amount it holds.
     *
     * @param array<int, array<string, mixed>> $inventory
     * @return array<string, array{label: string, amount: int}>
     */
    private function inventoryGroups(array $inventory, ShopCategoryService $categories): array
    {
        $groups = [];
        foreach ($categories->categoriesFor('inventory') as $key => $label) {
            $groups[$key] = ['label' => $label, 'amount' => 0];
        }
        foreach ($inventory as $row) {
            foreach (['all', $row['inventory_group']] as $group) {
                if (is_string($group) && isset($groups[$group])) {
                    $groups[$group]['amount'] += (int)$row['amount'];
                }
            }
        }

        return $groups;
    }

    /**
     * Running timed items (boosters, slots, Orion items) with their time left.
     *
     * @return array<int, array{title: string, time_left: string, where: string|null}>
     */
    private function activeItems(PlayerService $player, ItemService $itemService, ItemActivationService $activationService): array
    {
        $now = (int)Date::now()->timestamp;
        $rows = [];
        foreach ($activationService->running($player->getId()) as $activation) {
            $where = null;
            if ($activation->planet_id !== null) {
                try {
                    $where = $player->planets->getById($activation->planet_id)->getPlanetName();
                } catch (Exception) {
                    $where = null;
                }
            }
            $rows[] = [
                'title' => $itemService->exists($activation->item_ref) ? $itemService->get($activation->item_ref)['title'] : $activation->item_ref,
                'time_left' => AppUtil::formatTimeDuration(max(0, (int)$activation->expires_at - $now)),
                'where' => $where,
            ];
        }
        foreach (resolve(Orion::class)->getRunningBoosters($player->getId()) as $booster) {
            $rows[] = [
                'title' => __('t_items.' . $booster['item'] . '.title'),
                'time_left' => AppUtil::formatTimeDuration($booster['expires_at'] - $now),
                'where' => null,
            ];
        }

        return $rows;
    }

    /**
     * Returns the static list of shop booster items.
     * Each entry maps to lang keys t_resources.{name_key}.title/description
     * and t_ingame.shop.tier_{tier_key}.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getShopItems(): array
    {
        return [
            // Gold boosters (6h / 7 000 DM)
            ['ref' => '929d5e15709cc51a4500de4499e19763c879f7f7', 'name_key' => 'kraken',  'tier_key' => 'gold',   'rarity' => 'rare',     'duration' => '6h',  'price' => 7000, 'price_label' => '7K',   'image_hash' => '40a1644e104985a3e72da28b76069197128f9fb5'],
            ['ref' => '0968999df2fe956aa4a07aea74921f860af7d97f', 'name_key' => 'detroid', 'tier_key' => 'gold',   'rarity' => 'rare',     'duration' => '6h',  'price' => 7000, 'price_label' => '7K',   'image_hash' => '55d4b1750985e4843023d7d0acd2b9bafb15f0b7'],
            ['ref' => '8a4f9e8309e1078f7f5ced47d558d30ae15b4a1b', 'name_key' => 'newtron', 'tier_key' => 'gold',   'rarity' => 'rare',     'duration' => '6h',  'price' => 7000, 'price_label' => '7K',   'image_hash' => 'd949732b01a7f7f6d92e814f2de99479a324e1e3'],
            // Silver boosters (2h / 2 500 DM)
            ['ref' => '4a58d4978bbe24e3efb3b0248e21b3b4b1bfbd8a', 'name_key' => 'kraken',  'tier_key' => 'silver', 'rarity' => 'uncommon', 'duration' => '2h',  'price' => 2500, 'price_label' => '2.5K', 'image_hash' => '1ee55efe00bb03743ca031a9eaa1374bb936d863'],
            ['ref' => '27cbcd52f16693023cb966e5026d8a1efbbfc0f9', 'name_key' => 'detroid', 'tier_key' => 'silver', 'rarity' => 'uncommon', 'duration' => '2h',  'price' => 2500, 'price_label' => '2.5K', 'image_hash' => 'd0b8fb3d307b815b3182f3872e8eab654fe677df'],
            ['ref' => 'd26f4dab76fdc5296e3ebec11a1e1d2558c713ea', 'name_key' => 'newtron', 'tier_key' => 'silver', 'rarity' => 'uncommon', 'duration' => '2h',  'price' => 2500, 'price_label' => '2.5K', 'image_hash' => 'a92734028d1bf2e75c5c25ae134b4d298a5ca36e'],
            // Bronze boosters (30m / 700 DM)
            ['ref' => '40f6c78e11be01ad3389b7dccd6ab8efa9347f3c', 'name_key' => 'kraken',  'tier_key' => 'bronze', 'rarity' => 'common',   'duration' => '30m', 'price' => 700,  'price_label' => '700',  'image_hash' => '98629d11293c9f2703592ed0314d99f320f45845'],
            ['ref' => 'd3d541ecc23e4daa0c698e44c32f04afd2037d84', 'name_key' => 'detroid', 'tier_key' => 'bronze', 'rarity' => 'common',   'duration' => '30m', 'price' => 700,  'price_label' => '700',  'image_hash' => '56724c3a1dcae8036bb172f0be833a6f9a28bc27'],
            ['ref' => 'da4a2a1bb9afd410be07bc9736d87f1c8059e66d', 'name_key' => 'newtron', 'tier_key' => 'bronze', 'rarity' => 'common',   'duration' => '30m', 'price' => 700,  'price_label' => '700',  'image_hash' => '4bc4327a3fd508b5da84267e2cfd58d47f9e4dcb'],
        ];
    }

    /**
     * Counts opening the inventory for Universe Rewards ("Open the inventory").
     */
    public function inventoryOpened(PlayerService $player): JsonResponse
    {
        resolve(UniverseRewardsService::class)->track($player->getId(), 'open_inventory');

        return response()->json(['success' => true]);
    }
}
