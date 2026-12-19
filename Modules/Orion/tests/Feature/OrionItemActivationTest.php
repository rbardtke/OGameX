<?php

namespace Modules\Orion\Tests\Feature;

use Illuminate\Support\Facades\Date;
use Modules\Orion\GameConstants\OrionBoosterConstants;
use Modules\Orion\GameConstants\OrionItemConstants;
use Modules\Orion\Services\OrionBoosterService;
use OGame\Services\ItemActivationService;
use OGame\Services\ItemService;
use OGame\Services\ShopCategoryService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * Orion's items join the item catalogue while the module is enabled, and activating one starts its booster.
 */
class OrionItemActivationTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    private const string ORION_RESOURCE_40_1W = '41400eec82b57cc49093beb73c06d52f3d50fd5e';

    /**
     * The Orion module's tests run with the module enabled (it is off by default).
     *
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['Orion' => true];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Date::create(2030, 1, 15, 12, 0, 0, 'UTC'));
    }

    protected function tearDown(): void
    {
        $this->travelTo(null);
        parent::tearDown();
    }

    /**
     * Every Orion item is in the catalogue, is an Orion booster item and is filed under its shop group.
     */
    public function testOrionItemsAreInTheCatalogue(): void
    {
        $this->assertCount(48, OrionItemConstants::ITEMS);
        foreach (OrionItemConstants::ITEMS as $ref => $item) {
            $this->assertArrayHasKey($ref, ItemService::items());
            $this->assertArrayHasKey($item['type'], OrionBoosterConstants::items());
            $category = ItemService::types()[$item['type']]['category'];
            $group = resolve(ShopCategoryService::class)->defaultCategoryOf(['category' => $category, 'duration' => $item['duration']]);
            $this->assertSame($category === 'anomaly_computer' ? 'construction' : 'resources', $group);
        }
    }

    /**
     * Activating an Orion item uses it up and starts the booster.
     */
    public function testOrionItemsStartTheBooster(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $items = resolve(ItemService::class);
        $items->add($this->currentUserId, self::ORION_RESOURCE_40_1W);

        resolve(ItemActivationService::class)->activate($player, $this->planetService, self::ORION_RESOURCE_40_1W);

        $this->assertEqualsWithDelta(1.4, resolve(OrionBoosterService::class)->getResourceRewardFactor($this->currentUserId), 1e-9);
        $this->assertSame(0, $items->count($this->currentUserId, self::ORION_RESOURCE_40_1W));
    }
}
