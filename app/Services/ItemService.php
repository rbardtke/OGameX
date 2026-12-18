<?php

namespace OGame\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;
use OGame\Facades\AppUtil;
use OGame\GameConstants\ItemConstants;
use OGame\Models\UserItem;

/**
 * The item catalogue and players' item inventories. Activating items is not built yet.
 */
class ItemService
{
    /**
     * Whether a reference names an item of the catalogue.
     */
    public function exists(string $ref): bool
    {
        return isset(ItemConstants::ITEMS[$ref]);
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
        $item = ItemConstants::ITEMS[$ref];

        return [
            'ref' => $ref,
            'type' => $item['type'],
            'category' => ItemConstants::TYPES[$item['type']]['category'],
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
        $item = ItemConstants::ITEMS[$ref];

        return ['/img/item-images/' . $item['image'], '/img/item-images/' . $item['image_fallback']];
    }

    /**
     * Every item reference of the catalogue.
     *
     * @return array<int, string>
     */
    public function refs(): array
    {
        return array_keys(ItemConstants::ITEMS);
    }

    /**
     * Put items into a player's inventory, permanent or until a time (time-limited items get a row per expiry).
     * Call inside a transaction when it goes with a payment.
     */
    public function add(int $userId, string $ref, int $amount = 1, int|null $expiresAt = null): void
    {
        if (!$this->exists($ref) || $amount < 1) {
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
