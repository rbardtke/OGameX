<?php

namespace OGame\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\Facades\AppUtil;
use OGame\GameConstants\ItemConstants;
use OGame\Http\Controllers\OGameController;
use OGame\Services\ItemService;
use OGame\Services\ShopCategoryService;

/**
 * Admin setup of the shop and inventory categories: add, rename, order and place categories, and choose the
 * category of every item.
 */
class ShopCategoriesController extends OGameController
{
    public function index(ShopCategoryService $categories, ItemService $itemService): View
    {
        $config = $categories->config();
        $rows = [];
        $labels = [];
        foreach ($config['categories'] as $category) {
            $rows[] = $category + ['default_label' => $categories->label(['key' => $category['key'], 'label' => null])];
            $labels[$category['key']] = $categories->label($category);
        }

        $items = [];
        foreach (array_keys(ItemConstants::ITEMS) as $ref) {
            $item = $itemService->get($ref);
            if ($categories->isHidden($item)) {
                continue;
            }
            $items[] = [
                'ref' => $ref,
                'title' => $item['title'],
                'rarity' => $item['rarity'],
                'image' => '/img/item-images/' . $item['image'],
                'duration' => match (true) {
                    $item['duration'] === null => (string)__('t_items.duration_permanent'),
                    $item['duration'] === 0 => (string)__('t_items.duration_now'),
                    default => AppUtil::formatTimeDuration($item['duration']),
                },
                'price' => $item['price'],
                'category' => $categories->categoryOf($item) ?? '',
                'default' => $categories->defaultCategoryOf($item) ?? '',
            ];
        }
        usort($items, fn (array $a, array $b): int => [$a['category'], $a['title'], $a['duration']] <=> [$b['category'], $b['title'], $b['duration']]);

        return view('ingame.admin.shopcategories')->with([
            'categories' => $rows,
            'labels' => $labels,
            'items' => $items,
        ]);
    }

    public function update(Request $request, ShopCategoryService $categories, ItemService $itemService): RedirectResponse
    {
        if ($request->input('reset') === '1') {
            $categories->reset();

            return redirect()->route('admin.shopcategories.index')->with('success', __('t_items.shop_categories.admin_reset_done'));
        }

        $rows = [];
        foreach ((array)$request->input('categories', []) as $row) {
            if (!is_array($row) || ($row['delete'] ?? '') === '1') {
                continue;
            }
            $key = (string)($row['key'] ?? '');
            if (!preg_match('/^[a-z0-9_]{1,40}$/', $key) || $key === 'all' || in_array($key, array_column($rows, 'key'), true)) {
                continue;
            }
            $label = trim((string)($row['label'] ?? ''));
            $rows[] = [
                'key' => $key,
                'label' => $label === '' ? null : mb_substr($label, 0, 60),
                'shop' => ($row['shop'] ?? '') === '1',
                'inventory' => ($row['inventory'] ?? '') === '1',
                'order' => (int)($row['order'] ?? 0),
            ];
        }

        $new = (array)$request->input('new', []);
        $newLabel = trim((string)($new['label'] ?? ''));
        if ($newLabel !== '') {
            $key = (string)($new['key'] ?? '');
            if ($key === '') {
                $key = trim((string)preg_replace('/[^a-z0-9]+/', '_', strtolower($newLabel)), '_');
            }
            if (preg_match('/^[a-z0-9_]{1,40}$/', $key) && $key !== 'all' && !in_array($key, array_column($rows, 'key'), true)) {
                $rows[] = ['key' => $key, 'label' => mb_substr($newLabel, 0, 60), 'shop' => ($new['shop'] ?? '') === '1', 'inventory' => ($new['inventory'] ?? '') === '1', 'order' => PHP_INT_MAX];
            } else {
                return redirect()->route('admin.shopcategories.index')->with('error', __('t_items.shop_categories.admin_bad_key'));
            }
        }

        usort($rows, fn (array $a, array $b): int => $a['order'] <=> $b['order']);
        $rows = array_map(fn (array $row): array => ['key' => $row['key'], 'label' => $row['label'], 'shop' => $row['shop'], 'inventory' => $row['inventory']], $rows);

        $items = [];
        foreach ((array)$request->input('items', []) as $ref => $key) {
            if (is_string($ref) && is_string($key)) {
                $items[$ref] = $key;
            }
        }
        $categories->save($rows, $items, $itemService);

        return redirect()->route('admin.shopcategories.index')->with('success', __('t_items.shop_categories.admin_saved'));
    }
}
