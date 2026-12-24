<?php

namespace Tests\Feature\Items;

use OGame\Services\ItemActivationService;
use OGame\Services\ItemService;
use RuntimeException;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * Lifeform items a player still holds while the Lifeform module is off.
 */
class ItemsWithoutLifeformsTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    private const string ARTEFACT_PACKAGE = '1b8bf68ced43071a63fa1b324bc589f5a9f47976';

    protected function moduleStatuses(): array
    {
        return ['Lifeform' => false];
    }

    /**
     * Without lifeforms there are no artefacts: the package is refused and kept.
     */
    public function testArtefactPackageIsKept(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $items = resolve(ItemService::class);
        $items->add($this->currentUserId, self::ARTEFACT_PACKAGE);
        try {
            resolve(ItemActivationService::class)->activate($player, $this->planetService, self::ARTEFACT_PACKAGE);
            $this->fail('A package that gives nothing must be refused.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('t_items.activation.error_not_built'), $e->getMessage());
        }
        $this->assertSame(1, $items->count($this->currentUserId, self::ARTEFACT_PACKAGE));
    }
}
