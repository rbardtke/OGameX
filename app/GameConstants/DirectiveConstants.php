<?php

namespace OGame\GameConstants;

/**
 * Directives: live's guided tasks ("Directive I – A Sound Economy", …). Each directive (chapter) has tasks; each task
 * has missions (actions) to complete and rewards to collect; collecting every task's rewards and then the directive
 * (Claim All) pays the directive's own reward. Live (en-283 screenshots, 2026-12-21): Directive I.
 *
 * Action types:
 * - open_overview: open the Directives overview.
 * - building: a building at level `level` or higher (on any of the player's planets; assumed).
 * - energy_positive: a positive energy balance on the current planet.
 * - percent: the production of a building set to `percent` on the Resources settings page (the setting is saved
 *   while the task is not collected).
 *
 * Rewards: metal, crystal, deuterium (to the current planet; assumed) and dark_matter. With the admin setting
 * "scale with economy", the resource rewards are multiplied by the economy speed (dark matter is not).
 */
class DirectiveConstants
{
    /**
     * Directives by id: roman numeral, the translation key of its title, its tasks in order and its reward.
     *
     * @var array<int, array{roman: string, title: string, tasks: list<int>, reward: array<string, int>}>
     */
    public const array CHAPTERS = [
        1 => [
            'roman' => 'I',
            'title' => 't_directives.chapter_1',
            'tasks' => [5001, 5002, 5003, 5004, 5005, 5006, 5007, 5008, 5009, 5010, 5011, 5012, 5013],
            'reward' => ['metal' => 5000, 'crystal' => 2500, 'deuterium' => 500, 'dark_matter' => 1000],
        ],
    ];

    /**
     * Tasks by id (live's ids start at 5001): the picture shown with the description (a building, else First Officer
     * Nova), the missions and the reward.
     *
     * @var array<int, array{image: string|null, actions: list<array<string, int|string>>, reward: array<string, int>}>
     */
    public const array TASKS = [
        5001 => ['image' => null, 'actions' => [['type' => 'open_overview']], 'reward' => ['dark_matter' => 500]],
        5002 => ['image' => 'metal_mine', 'actions' => [['type' => 'building', 'object' => 'metal_mine', 'level' => 1]], 'reward' => ['metal' => 50]],
        5003 => ['image' => 'solar_plant', 'actions' => [
            ['type' => 'building', 'object' => 'solar_plant', 'level' => 1],
            ['type' => 'energy_positive'],
        ], 'reward' => ['metal' => 50]],
        5004 => ['image' => 'metal_mine', 'actions' => [['type' => 'building', 'object' => 'metal_mine', 'level' => 2]], 'reward' => ['metal' => 50]],
        5005 => ['image' => null, 'actions' => [['type' => 'percent', 'object' => 'metal_mine', 'percent' => 90]], 'reward' => ['metal' => 50]],
        5006 => ['image' => 'solar_plant', 'actions' => [['type' => 'building', 'object' => 'solar_plant', 'level' => 2]], 'reward' => ['metal' => 50, 'crystal' => 30]],
        5007 => ['image' => null, 'actions' => [['type' => 'percent', 'object' => 'metal_mine', 'percent' => 100]], 'reward' => ['metal' => 50]],
        5008 => ['image' => 'metal_mine', 'actions' => [
            ['type' => 'building', 'object' => 'metal_mine', 'level' => 3],
            ['type' => 'building', 'object' => 'solar_plant', 'level' => 3],
            ['type' => 'building', 'object' => 'metal_mine', 'level' => 4],
        ], 'reward' => ['metal' => 150, 'crystal' => 50]],
        5009 => ['image' => 'crystal_mine', 'actions' => [['type' => 'building', 'object' => 'crystal_mine', 'level' => 1]], 'reward' => ['metal' => 50, 'crystal' => 30]],
        5010 => ['image' => 'crystal_mine', 'actions' => [
            ['type' => 'building', 'object' => 'solar_plant', 'level' => 4],
            ['type' => 'building', 'object' => 'metal_mine', 'level' => 5],
            ['type' => 'building', 'object' => 'crystal_mine', 'level' => 2],
            ['type' => 'building', 'object' => 'solar_plant', 'level' => 5],
            ['type' => 'building', 'object' => 'crystal_mine', 'level' => 3],
        ], 'reward' => ['metal' => 400, 'crystal' => 200]],
        5011 => ['image' => 'deuterium_synthesizer', 'actions' => [['type' => 'building', 'object' => 'deuterium_synthesizer', 'level' => 1]], 'reward' => ['metal' => 200, 'crystal' => 100]],
        5012 => ['image' => 'deuterium_synthesizer', 'actions' => [
            ['type' => 'building', 'object' => 'solar_plant', 'level' => 6],
            ['type' => 'building', 'object' => 'metal_mine', 'level' => 7],
            ['type' => 'building', 'object' => 'solar_plant', 'level' => 7],
            ['type' => 'building', 'object' => 'crystal_mine', 'level' => 5],
            ['type' => 'building', 'object' => 'deuterium_synthesizer', 'level' => 2],
            ['type' => 'building', 'object' => 'solar_plant', 'level' => 8],
            ['type' => 'building', 'object' => 'deuterium_synthesizer', 'level' => 4],
            ['type' => 'building', 'object' => 'solar_plant', 'level' => 9],
            ['type' => 'building', 'object' => 'deuterium_synthesizer', 'level' => 5],
        ], 'reward' => ['metal' => 3000, 'crystal' => 1000]],
        5013 => ['image' => 'metal_store', 'actions' => [
            ['type' => 'building', 'object' => 'metal_store', 'level' => 1],
            ['type' => 'building', 'object' => 'crystal_store', 'level' => 1],
            ['type' => 'building', 'object' => 'deuterium_store', 'level' => 1],
        ], 'reward' => ['metal' => 3000, 'crystal' => 1500]],
    ];

    /**
     * The directive a task belongs to.
     */
    public static function chapterOf(int $taskId): int|null
    {
        foreach (self::CHAPTERS as $chapterId => $chapter) {
            if (in_array($taskId, $chapter['tasks'], true)) {
                return $chapterId;
            }
        }

        return null;
    }
}
