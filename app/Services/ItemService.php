<?php

namespace OGame\Services;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;
use OGame\Facades\AppUtil;
use OGame\GameConstants\ItemConstants;
use OGame\Models\UserItem;

/**
 * The item catalogue and players' item inventories.
 *
 * The catalogue is ItemConstants plus the items modules register (registerItems(), e.g. Orion's boosters). Read it
 * through items() and types(), never ItemConstants directly: a registered item exists only while its module is
 * enabled. Stored references of items that no longer exist (inventory rows, auction pools, rewards) are skipped by
 * their readers.
 */
class ItemService
{
    /**
     * Items registered by modules, per registration key.
     *
     * @var array<string, array{types: array<string, array{category: string, resource: string|null, value: int|null}>, items: array<string, array{type: string, rarity: string, duration: int|null, price: int|null, image: string, image_fallback: string}>, shop_categories: array<string, string>, activate: (Closure(int, string, int): void)|null}>
     */
    private static array $registered = [];

    /**
     * The merged catalogue, built on first use and reset whenever items are (re)registered.
     *
     * @var array{types: array<string, array{category: string, resource: string|null, value: int|null}>, items: array<string, array{type: string, rarity: string, duration: int|null, price: int|null, image: string, image_fallback: string}>}|null
     */
    private static array|null $catalogue = null;

    /**
     * Register extra items (e.g. from a module's service provider), in the shapes of ItemConstants::TYPES and
     * ItemConstants::ITEMS. Registering again under the same key replaces the earlier registration, so this is safe
     * to call on every application boot. Core items cannot be replaced.
     *
     * @param string $key
     * @param array<string, array{category: string, resource: string|null, value: int|null}> $types
     * @param array<string, array{type: string, rarity: string, duration: int|null, price: int|null, image: string, image_fallback: string}> $items
     * @param array<string, string> $shopCategories Default shop/inventory group (ShopCategoryService) per item category of
     *     the registered types, e.g. ['orion_ship_booster' => 'resources']; categories not listed have none.
     * @param (Closure(int $userId, string $type, int $durationSeconds): void)|null $activate Activates one of the items
     *     for the player (ItemActivationService); it may throw to refuse. Null: the items cannot be activated.
     * @return void
     */
    public static function registerItems(string $key, array $types, array $items, array $shopCategories = [], Closure|null $activate = null): void
    {
        self::$registered[$key] = ['types' => $types, 'items' => $items, 'shop_categories' => $shopCategories, 'activate' => $activate];
        self::$catalogue = null;
    }

    /**
     * Forget every registered item (tests: an application booted with a module disabled must not see the items an
     * earlier application in the same process registered).
     *
     * @return void
     */
    public static function resetRegisteredItems(): void
    {
        self::$registered = [];
        self::$catalogue = null;
    }

    /**
     * Every item of the catalogue: reference => type, rarity, duration, price and images (ItemConstants::ITEMS shape).
     *
     * @return array<string, array{type: string, rarity: string, duration: int|null, price: int|null, image: string, image_fallback: string}>
     */
    public static function items(): array
    {
        return self::catalogue()['items'];
    }

    /**
     * Every item type of the catalogue: key => category, resource and value (ItemConstants::TYPES shape).
     *
     * @return array<string, array{category: string, resource: string|null, value: int|null}>
     */
    public static function types(): array
    {
        return self::catalogue()['types'];
    }

    /**
     * The default shop/inventory group a module registered for an item category, or null (core categories, or none
     * given).
     */
    public static function registeredShopCategory(string $category): string|null
    {
        foreach (self::$registered as $registration) {
            if (isset($registration['shop_categories'][$category])) {
                return $registration['shop_categories'][$category];
            }
        }

        return null;
    }

    /**
     * How a module activates its item type (see registerItems()), or null (core types, or not activatable).
     *
     * @return (Closure(int, string, int): void)|null
     */
    public static function registeredActivation(string $type): Closure|null
    {
        foreach (self::$registered as $registration) {
            if (isset($registration['types'][$type])) {
                return $registration['activate'];
            }
        }

        return null;
    }

    /**
     * @return array{types: array<string, array{category: string, resource: string|null, value: int|null}>, items: array<string, array{type: string, rarity: string, duration: int|null, price: int|null, image: string, image_fallback: string}>}
     */
    private static function catalogue(): array
    {
        if (self::$catalogue === null) {
            $types = ItemConstants::TYPES;
            $items = ItemConstants::ITEMS;
            foreach (self::$registered as $registration) {
                // Core entries take precedence.
                $types += $registration['types'];
                $items += $registration['items'];
            }
            self::$catalogue = ['types' => $types, 'items' => $items];
        }

        return self::$catalogue;
    }

    /**
     * Whether a reference names an item of the catalogue.
     */
    public function exists(string $ref): bool
    {
        return isset(self::items()[$ref]);
    }

    /**
     * An item with its type and texts.
     *
     * @return array{ref: string, type: string, category: string, rarity: string, duration: int|null, price: int|null, image: string, image_fallback: string, title: string, description: string}
     */
    public function get(string $ref): array
    {
        if (!$this->exists($ref)) {
            throw new InvalidArgumentException('Unknown item: ' . $ref);
        }
        $item = self::items()[$ref];

        return [
            'ref' => $ref,
            'type' => $item['type'],
            'category' => self::types()[$item['type']]['category'],
            'rarity' => $item['rarity'],
            'duration' => $item['duration'],
            'price' => $item['price'],
            'image' => $item['image'],
            'image_fallback' => $item['image_fallback'],
            'title' => __('t_items.' . $item['type'] . '.title'),
            'description' => __('t_items.' . $item['type'] . '.description'),
        ];
    }

    /**
     * The item's tooltip as the shop shows it: title, description, duration, price and how many the player holds.
     */
    public function tooltip(string $ref, int $amount): string
    {
        $item = $this->get($ref);
        if ($item['duration'] === null) {
            $duration = __($item['category'] === 'moon_fields' ? 't_items.duration_moon' : 't_items.duration_permanent');
        } elseif ($item['duration'] === 0) {
            $duration = __('t_items.duration_now');
        } else {
            $duration = AppUtil::formatTimeDuration($item['duration']);
        }
        $price = $item['price'] === null ? '---' : __('t_items.price_dark_matter', ['price' => AppUtil::formatNumber($item['price'])]);

        return $item['title'] . '|' . nl2br(e($item['description']), false)
            . '<br /><br />' . __('t_items.duration', ['duration' => $duration])
            . '<br /><br />' . __('t_items.price', ['price' => $price])
            . '<br />' . __('t_items.in_inventory', ['amount' => AppUtil::formatNumber($amount)]);
    }

    /**
     * Full-size pictures of the speed-up items, whose catalogue pictures are only 32px.
     *
     * @var array<string, string>
     */
    private const array LARGE_PICTURES = [
        '929d5e15709cc51a4500de4499e19763c879f7f7' => '40a1644e104985a3e72da28b76069197128f9fb5.png',
        '0968999df2fe956aa4a07aea74921f860af7d97f' => '55d4b1750985e4843023d7d0acd2b9bafb15f0b7.png',
        '8a4f9e8309e1078f7f5ced47d558d30ae15b4a1b' => 'd949732b01a7f7f6d92e814f2de99479a324e1e3.png',
        '4a58d4978bbe24e3efb3b0248e21b3b4b1bfbd8a' => '1ee55efe00bb03743ca031a9eaa1374bb936d863.png',
        '27cbcd52f16693023cb966e5026d8a1efbbfc0f9' => 'd0b8fb3d307b815b3182f3872e8eab654fe677df.png',
        'd26f4dab76fdc5296e3ebec11a1e1d2558c713ea' => 'a92734028d1bf2e75c5c25ae134b4d298a5ca36e.png',
        '40f6c78e11be01ad3389b7dccd6ab8efa9347f3c' => '98629d11293c9f2703592ed0314d99f320f45845.png',
        'd3d541ecc23e4daa0c698e44c32f04afd2037d84' => '56724c3a1dcae8036bb172f0be833a6f9a28bc27.png',
        'da4a2a1bb9afd410be07bc9736d87f1c8059e66d' => '4bc4327a3fd508b5da84267e2cfd58d47f9e4dcb.png',
    ];

    /**
     * The picture layers of an item, front first, as paths under /img/item-images.
     *
     * @return array<int, string>
     */
    public function pictures(string $ref): array
    {
        if (isset(self::LARGE_PICTURES[$ref])) {
            return ['/img/item-images/' . self::LARGE_PICTURES[$ref]];
        }
        $item = self::items()[$ref] ?? null;
        if ($item === null) {
            return [];
        }

        return ['/img/item-images/' . $item['image'], '/img/item-images/' . $item['image_fallback']];
    }

    /**
     * Every item reference of the catalogue.
     *
     * @return array<int, string>
     */
    public function refs(): array
    {
        return array_keys(self::items());
    }

    /**
     * Put items into a player's inventory, permanent or until a time (time-limited items get a row per expiry).
     * Call inside a transaction when it goes with a payment.
     *
     * A stored reference of an item that does not exist now (a disabled module's item, e.g. an auction won or a
     * reward granted while the Orion module is off) is still put into the inventory: readers skip it, and it is there
     * again once the module is enabled. Anything that does not look like an item reference is refused.
     */
    public function add(int $userId, string $ref, int $amount = 1, int|null $expiresAt = null): void
    {
        if ((!$this->exists($ref) && preg_match('/^[0-9a-f]{40}$/', $ref) !== 1) || $amount < 1) {
            throw new InvalidArgumentException('Unknown item or amount: ' . $ref);
        }
        $query = UserItem::query()->where('user_id', $userId)->where('item_ref', $ref);
        $row = ($expiresAt === null ? $query->whereNull('expires_at') : $query->where('expires_at', $expiresAt))->lockForUpdate()->first();
        if ($row === null) {
            UserItem::query()->create(['user_id' => $userId, 'item_ref' => $ref, 'amount' => $amount, 'expires_at' => $expiresAt]);
        } else {
            $row->amount += $amount;
            $row->save();
        }
    }

    /**
     * How many of an item a player holds (expired time-limited items not counted).
     */
    public function count(int $userId, string $ref): int
    {
        return (int)$this->held($userId)->where('item_ref', $ref)->sum('amount');
    }

    /**
     * A player's inventory: reference => amount, items they hold at least one of.
     *
     * @return array<string, int>
     */
    public function inventory(int $userId): array
    {
        $inventory = [];
        foreach ($this->held($userId)->get(['item_ref', 'amount']) as $row) {
            $inventory[$row->item_ref] = ($inventory[$row->item_ref] ?? 0) + (int)$row->amount;
        }

        return $inventory;
    }

    /**
     * The time-limited part of a player's inventory: reference => [amount, earliest expiry].
     *
     * @return array<string, array{amount: int, expires_at: int}>
     */
    public function timeLimited(int $userId): array
    {
        $rows = [];
        foreach ($this->held($userId)->whereNotNull('expires_at')->oldest('expires_at')->get(['item_ref', 'amount', 'expires_at']) as $row) {
            $current = $rows[$row->item_ref] ?? ['amount' => 0, 'expires_at' => (int)$row->expires_at];
            $rows[$row->item_ref] = ['amount' => $current['amount'] + (int)$row->amount, 'expires_at' => $current['expires_at']];
        }

        return $rows;
    }

    /**
     * Takes one of an item, the soonest to expire first. Call inside a transaction.
     *
     * @return bool False when the player holds none.
     */
    public function takeOne(int $userId, string $ref): bool
    {
        $row = $this->held($userId)->where('item_ref', $ref)
            ->orderByRaw('expires_at IS NULL')->oldest('expires_at')->lockForUpdate()->first();
        if ($row === null) {
            return false;
        }
        $row->amount--;
        $row->save();

        return true;
    }

    /**
     * Rows a player holds now: at least one, permanent or not yet expired.
     *
     * @return Builder<UserItem>
     */
    private function held(int $userId): Builder
    {
        $now = (int)Date::now()->timestamp;

        return UserItem::query()->where('user_id', $userId)->where('amount', '>', 0)
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now));
    }
}
