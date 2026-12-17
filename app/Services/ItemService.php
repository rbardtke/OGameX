<?php

namespace OGame\Services;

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
     * Every item reference of the catalogue.
     *
     * @return array<int, string>
     */
    public function refs(): array
    {
        return array_keys(ItemConstants::ITEMS);
    }

    /**
     * Put items into a player's inventory. Call inside a transaction when it goes with a payment.
     */
    public function add(int $userId, string $ref, int $amount = 1): void
    {
        if (!$this->exists($ref) || $amount < 1) {
            throw new InvalidArgumentException('Unknown item or amount: ' . $ref);
        }
        $row = UserItem::query()->where('user_id', $userId)->where('item_ref', $ref)->lockForUpdate()->first();
        if ($row === null) {
            UserItem::query()->create(['user_id' => $userId, 'item_ref' => $ref, 'amount' => $amount]);
        } else {
            $row->amount += $amount;
            $row->save();
        }
    }

    /**
     * How many of an item a player holds.
     */
    public function count(int $userId, string $ref): int
    {
        return (int)(UserItem::query()->where('user_id', $userId)->where('item_ref', $ref)->value('amount') ?? 0);
    }

    /**
     * A player's inventory: reference => amount, items they hold at least one of.
     *
     * @return array<string, int>
     */
    public function inventory(int $userId): array
    {
        return UserItem::query()->where('user_id', $userId)->where('amount', '>', 0)
            ->pluck('amount', 'item_ref')->map(fn ($amount): int => (int)$amount)->all();
    }
}
