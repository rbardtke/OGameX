<?php

namespace Modules\AdminPanel\Support;

use OGame\Services\ItemService;
use OGame\Services\ObjectService;
use OGame\Services\ShopCategoryService;

/**
 * Option lists for the panel's searchable pickers (partials/item-picker): one list per page instead of a dropdown with
 * every item in each row. Each option carries its label, the category it can be searched by and, for items, a picture.
 */
final class ItemPicker
{
    /**
     * Options from a reward list whose keys are "item:<ref>", "officer:<name>" or "dark_matter:" (Universe Rewards).
     *
     * @param array<string, string> $options value => label
     * @return array<int, array{v: string, l: string, c: string, i: string}>
     */
    public static function fromRewards(array $options): array
    {
        $items = new self();
        $list = [];
        foreach ($options as $value => $label) {
            [$kind, $ref] = explode(':', $value, 2) + [1 => ''];
            $list[] = match ($kind) {
                'item' => $items->item($value, $label, $ref),
                'officer' => ['v' => $value, 'l' => $label, 'c' => (string)__('adminpanel::t_adminpanel.picker_officers'), 'i' => ''],
                default => ['v' => $value, 'l' => $label, 'c' => (string)__('adminpanel::t_adminpanel.picker_other'), 'i' => ''],
            };
        }

        return $list;
    }

    /**
     * Options from an item list whose keys are item references (Artefact Shop).
     *
     * @param array<string, string> $options ref => label
     * @return array<int, array{v: string, l: string, c: string, i: string}>
     */
    public static function fromItems(array $options): array
    {
        $items = new self();
        $list = [];
        foreach ($options as $ref => $label) {
            $list[] = $items->item($ref, $label, $ref);
        }

        return $list;
    }

    /**
     * Options for a list of game objects (machine name => title), searchable as ships, defence or buildings.
     *
     * @param array<string, string> $targets
     * @return array<int, array{v: string, l: string, c: string, i: string}>
     */
    public static function fromObjects(array $targets): array
    {
        $groups = [];
        foreach (ObjectService::getShipObjects() as $object) {
            $groups[$object->machine_name] = 'picker_ships';
        }
        foreach (ObjectService::getDefenseObjects() as $object) {
            $groups[$object->machine_name] = 'picker_defence';
        }
        $list = [];
        foreach ($targets as $machineName => $title) {
            $group = $groups[$machineName] ?? 'picker_buildings';
            $list[] = ['v' => $machineName, 'l' => $title, 'c' => (string)__('adminpanel::t_adminpanel.' . $group), 'i' => ''];
        }

        return $list;
    }

    /**
     * Value => label, to show each picker's current choice.
     *
     * @param array<int, array{v: string, l: string, c: string, i: string}> $options
     * @return array<string, string>
     */
    public static function labels(array $options): array
    {
        return array_column($options, 'l', 'v');
    }

    private ItemService $itemService;

    private ShopCategoryService $categories;

    /**
     * Shop category key => label.
     *
     * @var array<string, string>
     */
    private array $categoryLabels = [];

    private function __construct()
    {
        $this->itemService = resolve(ItemService::class);
        $this->categories = resolve(ShopCategoryService::class);
        foreach ($this->categories->config()['categories'] as $entry) {
            $this->categoryLabels[$entry['key']] = $this->categories->label($entry);
        }
    }

    /**
     * An item option, searchable by its shop category.
     *
     * @return array{v: string, l: string, c: string, i: string}
     */
    private function item(string $value, string $label, string $ref): array
    {
        if (!$this->itemService->exists($ref)) {
            return ['v' => $value, 'l' => $label, 'c' => '', 'i' => ''];
        }
        $item = $this->itemService->get($ref);
        $key = $this->categories->categoryOf($item);

        return ['v' => $value, 'l' => $label, 'c' => $key === null ? '' : ($this->categoryLabels[$key] ?? ''), 'i' => $this->itemService->pictures($ref)[0] ?? ''];
    }
}
