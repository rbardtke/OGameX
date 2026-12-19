<?php

namespace OGame\Services;

/**
 * The categories of the shop and the inventory, and which category each item sits in.
 *
 * Defaults follow live: the shop starts with Special offers, the inventory with Time-Limited Items, both then
 * list Class Selection, Construction, Resources, Booster (30 Days) and Booster (90 Days), and "all"
 * comes last. Live's counts fix the booster split (Booster (30 Days) 24 = the 30-day production, energy and
 * expedition resource boosters; every item sits in exactly one category); where slots, computers, Orion and
 * merchant items go is inferred from the totals. Admins can add categories, rename them, choose where they
 * show and move any item to another category; the setup is a server setting.
 */
class ShopCategoryService
{
    /**
     * Default categories in order: key => [shown in the shop, shown in the inventory].
     *
     * @var array<string, array{shop: bool, inventory: bool}>
     */
    public const array DEFAULT_CATEGORIES = [
        'special_offers' => ['shop' => true, 'inventory' => false],
        'time_limited' => ['shop' => false, 'inventory' => true],
        'class_selection' => ['shop' => true, 'inventory' => true],
        'construction' => ['shop' => true, 'inventory' => true],
        'resources' => ['shop' => true, 'inventory' => true],
        'booster_30' => ['shop' => true, 'inventory' => true],
        'booster_90' => ['shop' => true, 'inventory' => true],
    ];

    private const string SETTING = 'shop_categories';

    /**
     * @var array{categories: array<int, array{key: string, label: string|null, shop: bool, inventory: bool}>, items: array<string, string>}|null
     */
    private array|null $cache = null;

    public function __construct(private SettingsService $settingsService)
    {
    }

    /**
     * The setup: the categories in order and the items moved away from their default category.
     *
     * @return array{categories: array<int, array{key: string, label: string|null, shop: bool, inventory: bool}>, items: array<string, string>}
     */
    public function config(): array
    {
        return $this->cache ??= $this->load();
    }

    /**
     * @return array{categories: array<int, array{key: string, label: string|null, shop: bool, inventory: bool}>, items: array<string, string>}
     */
    private function load(): array
    {
        $raw = $this->settingsService->get(self::SETTING, '');
        $config = $raw === '' ? null : json_decode((string)$raw, true);
        if (!is_array($config) || !is_array($config['categories'] ?? null)) {
            return ['categories' => $this->defaultCategories(), 'items' => []];
        }

        $categories = [];
        foreach ($config['categories'] as $category) {
            if (!is_array($category) || !is_string($category['key'] ?? null) || $category['key'] === '' || $category['key'] === 'all') {
                continue;
            }
            $label = $category['label'] ?? null;
            $categories[] = [
                'key' => $category['key'],
                'label' => is_string($label) && $label !== '' ? $label : null,
                'shop' => (bool)($category['shop'] ?? true),
                'inventory' => (bool)($category['inventory'] ?? true),
            ];
        }
        $items = [];
        foreach ((array)($config['items'] ?? []) as $ref => $key) {
            if (is_string($ref) && is_string($key)) {
                $items[$ref] = $key;
            }
        }

        return ['categories' => $categories, 'items' => $items];
    }

    /**
     * Saves the setup. Item assignments that equal the item's default category are dropped.
     *
     * @param array<int, array{key: string, label: string|null, shop: bool, inventory: bool}> $categories
     * @param array<string, string> $items item ref => category key ('' = only under "all")
     */
    public function save(array $categories, array $items, ItemService $itemService): void
    {
        $keys = array_column($categories, 'key');
        $overrides = [];
        foreach ($items as $ref => $key) {
            if (!$itemService->exists($ref) || ($key !== '' && !in_array($key, $keys, true))) {
                continue;
            }
            if ($key !== ($this->defaultCategoryOf($itemService->get($ref)) ?? '')) {
                $overrides[$ref] = $key;
            }
        }
        $this->settingsService->set(self::SETTING, (string)json_encode(['categories' => array_values($categories), 'items' => $overrides]));
        $this->cache = null;
    }

    /**
     * Back to live's categories and default item places.
     */
    public function reset(): void
    {
        $this->settingsService->set(self::SETTING, '');
        $this->cache = null;
    }

    /**
     * The categories shown on one tab ('shop' or 'inventory'), in order, each with its label; "all" last.
     *
     * @return array<string, string>
     */
    public function categoriesFor(string $tab): array
    {
        $list = [];
        foreach ($this->config()['categories'] as $category) {
            if ($category[$tab]) {
                $list[$category['key']] = $this->label($category);
            }
        }
        $list['all'] = (string)__('t_items.inventory_group.all');

        return $list;
    }

    /**
     * Item kinds the shop and the inventory leave out: avatars (profile pictures), which OGameX has no use for.
     *
     * @var array<int, string>
     */
    public const array HIDDEN_KINDS = ['avatar'];

    /**
     * Whether an item is left out of the shop and the inventory.
     *
     * @param array{category: string} $item
     */
    public function isHidden(array $item): bool
    {
        return in_array($item['category'], self::HIDDEN_KINDS, true);
    }

    /**
     * The category key of an item, or null when it shows only under "all".
     *
     * @param array{ref: string, category: string, duration: int|null} $item
     */
    public function categoryOf(array $item): string|null
    {
        $config = $this->config();
        $key = $config['items'][$item['ref']] ?? $this->defaultCategoryOf($item);

        return $key !== null && $key !== '' && in_array($key, array_column($config['categories'], 'key'), true) ? $key : null;
    }

    /**
     * The live default category of an item.
     *
     * @param array{category: string, duration: int|null} $item
     */
    public function defaultCategoryOf(array $item): string|null
    {
        $booster = in_array($item['category'], ['production_booster', 'energy_booster', 'expedition_resource_booster'], true);
        if ($booster && $item['duration'] === 30 * 86400) {
            return 'booster_30';
        }
        if ($booster && $item['duration'] === 90 * 86400) {
            return 'booster_90';
        }

        return match ($item['category']) {
            'character_class', 'alliance_class' => 'class_selection',
            'time_reduction', 'planet_fields', 'moon_fields', 'moons', 'robotics_factory_plus',
            'fleet_slots', 'expedition_slots', 'expedition_computer', 'expedition_turbo' => 'construction',
            'production_booster', 'energy_booster', 'resource_package', 'expedition_resource_booster',
            'scrap_merchant_offer', 'lifeform_experience', 'artefact_package' => 'resources',
            // Items of modules (e.g. Orion's boosters): the group their module registered.
            default => ItemService::registeredShopCategory($item['category']),
        };
    }

    /**
     * The label of a category: the admin's text, else the translation of a default key, else the key.
     *
     * @param array{key: string, label: string|null} $category
     */
    public function label(array $category): string
    {
        if ($category['label'] !== null) {
            return $category['label'];
        }
        $translationKey = 't_items.inventory_group.' . $category['key'];
        $text = __($translationKey);

        return is_string($text) && $text !== $translationKey ? $text : $category['key'];
    }

    /**
     * @return array<int, array{key: string, label: string|null, shop: bool, inventory: bool}>
     */
    private function defaultCategories(): array
    {
        $categories = [];
        foreach (self::DEFAULT_CATEGORIES as $key => $where) {
            $categories[] = ['key' => $key, 'label' => null] + $where;
        }

        return $categories;
    }
}
