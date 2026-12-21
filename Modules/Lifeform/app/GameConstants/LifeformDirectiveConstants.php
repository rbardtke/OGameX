<?php

namespace Modules\Lifeform\GameConstants;

/**
 * The Lifeform module's Directive: VI – Alien Life (live, en-283 screenshots). Registered with core's
 * DirectiveRegistry while the module is on (LifeformServiceProvider). Live names the Humans' buildings and
 * research; the missions count the planet species' own (building 1: housing, 2: food, 3: research centre; research
 * slot 1).
 *
 * Mission types (checked by LifeformDirectives in the module's provider): lf_building (`index`, `level`),
 * lf_research_slot (`slot`, `level`), lf_slot_unlocked / lf_slot_chosen (`slot`), lf_assigned; events the module
 * records: discovery_start, lifeform_found, artefacts_found (counted up to `amount`), artefact_tech.
 */
class LifeformDirectiveConstants
{
    public const int CHAPTER_ID = 6;

    /**
     * @var array{roman: string, title: string, tasks: list<int>, reward: array<string, int>}
     */
    public const array CHAPTER = [
            'roman' => 'VI',
            'title' => 't_directives.chapter_6',
            'tasks' => [5054, 5055, 5056, 5057, 5058, 5059, 5060, 5061, 5062, 5063, 5064, 5065, 5066],
            'reward' => ['metal' => 15000, 'crystal' => 7500, 'deuterium' => 1500, 'dark_matter' => 6000],
    ];

    /**
     * @var array<int, array{image: string|null, actions: list<array<string, int|string|bool>>, reward: array<string, int>}>
     */
    public const array TASKS = [
        5054 => ['image' => null, 'actions' => [
            ['type' => 'lf_building', 'index' => 2, 'level' => 22, 'name' => 't_directives.name_biosphere_farm'],
            ['type' => 'lf_building', 'index' => 1, 'level' => 21, 'name' => 't_directives.name_residential_sector'],
        ], 'reward' => ['metal' => 35000, 'crystal' => 10000]],
        5055 => ['image' => null, 'actions' => [['type' => 'lf_building', 'index' => 3, 'level' => 1, 'name' => 't_directives.name_research_centre']], 'reward' => ['metal' => 10000, 'crystal' => 12500, 'deuterium' => 5000]],
        5056 => ['image' => null, 'actions' => [['type' => 'lf_research_slot', 'slot' => 1, 'level' => 1, 'name' => 't_directives.name_intergalactic_envoys']], 'reward' => ['metal' => 2500, 'crystal' => 1250, 'deuterium' => 250]],
        5057 => ['image' => 'computer_technology', 'actions' => [['type' => 'research', 'object' => 'computer_technology', 'level' => 2]], 'reward' => ['crystal' => 400, 'deuterium' => 600]],
        5058 => ['image' => null, 'actions' => [['type' => 'discovery_start']], 'reward' => ['metal' => 2500, 'crystal' => 500, 'deuterium' => 250]],
        5059 => ['image' => null, 'actions' => [['type' => 'lifeform_found']], 'reward' => ['metal' => 25000, 'crystal' => 5000, 'deuterium' => 2500]],
        5060 => ['image' => null, 'actions' => [['type' => 'lf_assigned']], 'reward' => ['metal' => 5000, 'crystal' => 2000, 'deuterium' => 500]],
        5061 => ['image' => null, 'actions' => [
            ['type' => 'lf_building', 'index' => 2, 'level' => 23, 'name' => 't_directives.name_biosphere_farm'],
            ['type' => 'lf_building', 'index' => 1, 'level' => 22, 'name' => 't_directives.name_residential_sector'],
        ], 'reward' => ['metal' => 9000, 'crystal' => 3000]],
        5062 => ['image' => null, 'actions' => [['type' => 'lf_slot_unlocked', 'slot' => 2]], 'reward' => ['metal' => 2000, 'crystal' => 1000]],
        5063 => ['image' => null, 'actions' => [['type' => 'lf_slot_chosen', 'slot' => 2]], 'reward' => ['metal' => 500, 'crystal' => 500, 'deuterium' => 500]],
        5064 => ['image' => null, 'actions' => [['type' => 'artefacts_found', 'amount' => 200, 'counted' => true]], 'reward' => ['metal' => 62500, 'crystal' => 12500, 'deuterium' => 6250]],
        5065 => ['image' => null, 'actions' => [
            ['type' => 'lf_building', 'index' => 2, 'level' => 24, 'name' => 't_directives.name_biosphere_farm'],
            ['type' => 'lf_building', 'index' => 1, 'level' => 23, 'name' => 't_directives.name_residential_sector'],
            ['type' => 'lf_slot_unlocked', 'slot' => 3],
        ], 'reward' => ['metal' => 10000, 'crystal' => 3500]],
        5066 => ['image' => null, 'actions' => [['type' => 'artefact_tech']], 'reward' => ['metal' => 5000, 'crystal' => 2500]],
    ];
}
