<?php

namespace Modules\Lifeform\Services;

use Modules\Lifeform\GameConstants\LifeformDirectiveConstants;
use OGame\Enums\LifeformSpecies;
use OGame\Services\DirectiveRegistry;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;

/**
 * Adds the Lifeform module's Directive (VI – Alien Life) and its mission types to core's DirectiveRegistry.
 * The missions count any of the player's planets (assumed): the planet species' own buildings and research slots.
 */
class LifeformDirectives
{
    public static function register(DirectiveRegistry $registry): void
    {
        $registry->addChapter(LifeformDirectiveConstants::CHAPTER_ID, LifeformDirectiveConstants::CHAPTER, LifeformDirectiveConstants::TASKS);

        $registry->addMissionType(
            'lf_building',
            fn (PlayerService $player, array $action): bool => self::anyPlanet($player, fn (PlanetService $planet, LifeformSpecies $species): bool =>
                resolve(LifeformService::class)->getBuildingLevel($planet, $species->buildingId((int)$action['index'])) >= (int)$action['level']),
            fn (array $action): string => __('t_directives.action_lf_building', ['building' => __((string)$action['name']), 'level' => (int)$action['level']])
        );
        $registry->addMissionType(
            'lf_research_slot',
            fn (PlayerService $player, array $action): bool => self::anyPlanet($player, fn (PlanetService $planet, LifeformSpecies $species): bool =>
                self::slotLevel($planet, $species, (int)$action['slot']) >= (int)$action['level']),
            fn (array $action): string => __('t_directives.action_lf_research', ['research' => __((string)$action['name']), 'level' => (int)$action['level']])
        );
        $registry->addMissionType(
            'lf_slot_unlocked',
            fn (PlayerService $player, array $action): bool => self::anyPlanet($player, function (PlanetService $planet) use ($action): bool {
                $population = resolve(LifeformPopulationService::class);

                return $population->isSlotPopulated($population->getTierPopulations($planet), (int)$action['slot']);
            }),
            fn (array $action): string => __('t_directives.action_lf_slot_unlocked', ['slot' => (int)$action['slot']])
        );
        $registry->addMissionType(
            'lf_slot_chosen',
            fn (PlayerService $player, array $action): bool => self::anyPlanet($player, fn (PlanetService $planet, LifeformSpecies $species): bool =>
                resolve(LifeformService::class)->getSlotPick($planet, $species, (int)$action['slot']) > 0),
            fn (array $action): string => __('t_directives.action_lf_slot_chosen', ['slot' => (int)$action['slot']])
        );
        $registry->addMissionType(
            'lf_assigned',
            fn (PlayerService $player, array $action): bool => self::anyPlanet($player, fn (): bool => true),
            fn (array $action): string => __('t_directives.action_lf_assigned')
        );
        $registry->addMissionType(
            'artefacts_found',
            null,
            fn (array $action): string => __('t_directives.action_artefacts_found', ['amount' => (int)$action['amount']])
        );
    }

    /**
     * Whether a planet of the player with a lifeform meets the condition.
     *
     * @param callable(PlanetService, LifeformSpecies): bool $condition
     */
    private static function anyPlanet(PlayerService $player, callable $condition): bool
    {
        $lifeforms = resolve(LifeformService::class);
        foreach ($player->planets->allPlanets() as $planet) {
            $species = $lifeforms->getSpecies($planet);
            if ($species !== LifeformSpecies::None && $condition($planet, $species)) {
                return true;
            }
        }

        return false;
    }

    private static function slotLevel(PlanetService $planet, LifeformSpecies $species, int $slot): int
    {
        $researchId = resolve(LifeformService::class)->getSlotPick($planet, $species, $slot);

        return $researchId > 0 ? resolve(LifeformService::class)->getResearchLevel($planet, $researchId) : 0;
    }
}
