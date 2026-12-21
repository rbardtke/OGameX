<?php

namespace Modules\Orion\Services;

use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\GameConstants\OrionDirectiveConstants;
use OGame\Services\DirectiveRegistry;
use OGame\Services\PlayerService;

/**
 * Adds Orion's Directive (VIII – Orion), its mission types and its Lithium reward to core's DirectiveRegistry.
 */
class OrionDirectives
{
    public static function register(DirectiveRegistry $registry): void
    {
        $registry->addChapter(OrionDirectiveConstants::CHAPTER_ID, OrionDirectiveConstants::CHAPTER, OrionDirectiveConstants::TASKS);

        // The scanner at a level on `nth` planets.
        $registry->addMissionType(
            'ias_nth',
            function (PlayerService $player, array $action): bool {
                $count = 0;
                foreach ($player->planets->allPlanets() as $planet) {
                    $count += $planet->getObjectLevel(OrionConstants::IAS_MACHINE_NAME) >= (int)$action['level'] ? 1 : 0;
                }

                return $count >= (int)$action['nth'];
            },
            fn (array $action): string => __('t_directives.action_ias_nth_' . (int)$action['nth'], ['level' => (int)$action['level']])
        );
        // A tab of the IAS page opened (event).
        $registry->addMissionType('orion_tab', null, fn (array $action): string => __('t_directives.action_orion_tab_' . $action['object']));

        // Lithium rewards, beyond the storage like bought Lithium.
        $registry->addRewardType(
            'lithium',
            fn (PlayerService $player, int $amount) => resolve(LithiumService::class)->creditIgnoringCap($player->getUser(), $amount),
            fn (): string => __('t_directives.reward_lithium')
        );
    }
}
