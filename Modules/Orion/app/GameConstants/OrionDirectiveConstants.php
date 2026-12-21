<?php

namespace Modules\Orion\GameConstants;

/**
 * Orion's Directive: VIII – Orion (live, en-283 screenshots). Registered with core's DirectiveRegistry while the
 * module is on (OrionServiceProvider), with its rewards in Lithium.
 *
 * Mission types: ias_nth (`nth` planets with the scanner at `level`, checked); events the module records:
 * orion_open (the IAS page), orion_tab (its `object` tab), orion_scan, orion_discover (a scan found missions),
 * orion_send (a fleet sent to an anomaly), lithium_conversion, orion_collect, orion_pvp (a fleet sent to a PvP
 * anomaly); core records open_galaxy.
 */
class OrionDirectiveConstants
{
    public const int CHAPTER_ID = 8;

    /**
     * @var array{roman: string, title: string, tasks: list<int>, reward: array<string, int>}
     */
    public const array CHAPTER = [
'roman' => 'VIII',
            'title' => 't_directives.chapter_8',
            'tasks' => [5071, 5072, 5073, 5074, 5075, 5076, 5077],
            'reward' => ['lithium' => 1000, 'dark_matter' => 5000],
    ];

    /**
     * @var array<int, array{image: string|null, actions: list<array<string, int|string|bool>>, reward: array<string, int>}>
     */
    public const array TASKS = [
        5071 => ['image' => null, 'actions' => [['type' => 'building', 'object' => 'interstellar_anomaly_scanner', 'level' => 1, 'name' => 't_directives.name_ias']], 'reward' => ['lithium' => 1420]],
        5072 => ['image' => null, 'actions' => [
            ['type' => 'orion_open'],
            ['type' => 'orion_tab', 'object' => 'scanner'],
            ['type' => 'orion_scan'],
            ['type' => 'orion_discover'],
        ], 'reward' => ['light_fighter' => 5]],
        5073 => ['image' => null, 'actions' => [['type' => 'orion_tab', 'object' => 'missions'], ['type' => 'orion_send']], 'reward' => ['lithium' => 300]],
        5074 => ['image' => null, 'actions' => [['type' => 'orion_tab', 'object' => 'production'], ['type' => 'lithium_conversion']], 'reward' => ['lithium' => 200]],
        5075 => ['image' => null, 'actions' => [['type' => 'orion_collect']], 'reward' => ['lithium' => 500]],
        5076 => ['image' => null, 'actions' => [
            ['type' => 'ias_nth', 'level' => 10, 'nth' => 1],
            ['type' => 'ias_nth', 'level' => 10, 'nth' => 2],
        ], 'reward' => ['metal' => 20000, 'crystal' => 10000, 'deuterium' => 5000]],
        5077 => ['image' => null, 'actions' => [['type' => 'open_galaxy'], ['type' => 'orion_pvp']], 'reward' => ['metal' => 20000, 'crystal' => 10000, 'deuterium' => 5000]],
    ];
}
