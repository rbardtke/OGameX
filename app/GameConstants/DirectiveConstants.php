<?php

namespace OGame\GameConstants;

/**
 * Directives: live's guided tasks ("Directive I – A Sound Economy", …). Each directive (chapter) has tasks; each task
 * has missions (actions) to complete and rewards to collect; collecting every task's rewards and then the directive
 * (Claim All) pays the directive's own reward. Live (en-283 screenshots, 2026-12-21): Directives I to VIII.
 *
 * Action types (an action's optional `name` is the translation key of the object's name in its text, where live's
 * mission text names it differently from the object's title):
 * - open_overview: open the Directives overview.
 * - building: a building at level `level` or higher (on any of the player's planets; assumed).
 * - energy_positive: a positive energy balance on the current planet.
 * - percent: the production of a building set to `percent` on the Resources settings page (the setting is saved
 *   while the task is not collected).
 * - techtree: the tech tree of `object` opened.
 * - research: a research at level `level` or higher.
 * - ships: `amount` ships of `object` (on the player's planets; assumed: owning them counts, not only building them).
 * - alliance: being in an alliance (created or joined).
 * - rename_home_planet: the home planet (the first) renamed.
 * - buddy_request: a buddy request sent.
 * - teardown: a building of `object` torn down (one level).
 * - spy_player: an Espionage Probe reaching another player's planet or moon.
 * - fleet_to_16: a fleet with resources sent to position 16. Live asks for its "Travel" mission, which OGameX does
 *   not have: any fleet with resources sent there counts (assumed).
 * - recall: a fleet recalled.
 * - colonise: a colony founded (more than one planet; assumed: owning one counts).
 * - rename_colony: a colonised planet (not the home planet, not a moon) renamed.
 * - building_colony: a building at level `level` or higher on a colonised planet.
 * - expedition: an expedition with `object` ships in the fleet completed (its outcome reached).
 * - lf_building: the planet species' lifeform building `index` (1 housing, 2 food, 3 research centre) at `level`.
 * - lf_research_slot: the research in lifeform research slot `slot` at `level`.
 * - lf_slot_unlocked / lf_slot_chosen: lifeform research slot `slot` has its population / a research chosen.
 * - lf_assigned: a planet with a lifeform. discovery_start: a discovery mission sent. lifeform_found: a new lifeform
 *   discovered. artefacts_found: `amount` artefacts found on discovery missions (counted). artefact_tech: a lifeform
 *   research bought with artefacts.
 * - character_class: a character class chosen. recycle: resources harvested from a debris field. merchant: the
 *   resource merchant summoned.
 * - Orion: orion_open (the IAS page), orion_tab (its `object` tab), orion_scan (a scan), orion_discover (a scan
 *   found offers), orion_send (a fleet sent to an anomaly), lithium_conversion (a conversion switched on),
 *   orion_collect (rewards collected), open_galaxy (the galaxy view), orion_pvp (a fleet sent to a PvP anomaly).
 * - building_nth: `nth` planets with `object` at `level`.
 *
 * Rewards: metal, crystal, deuterium (to the current planet; assumed), dark_matter, lithium, and ships by machine
 * name (to the current planet; assumed). With the admin setting
 * "scale with economy", the resource rewards are multiplied by the economy speed (dark matter is not).
 */
class DirectiveConstants
{
    /**
     * Directives by id: roman numeral, the translation key of its title, its tasks in order and its reward.
     *
     * A directive with `requires` is only listed while that module is on (lifeforms, orion).
     *
     * @var array<int, array{roman: string, title: string, tasks: list<int>, reward: array<string, int>, requires?: string}>
     */
    public const array CHAPTERS = [
        1 => [
            'roman' => 'I',
            'title' => 't_directives.chapter_1',
            'tasks' => [5001, 5002, 5003, 5004, 5005, 5006, 5007, 5008, 5009, 5010, 5011, 5012, 5013],
            'reward' => ['metal' => 5000, 'crystal' => 2500, 'deuterium' => 500, 'dark_matter' => 1000],
        ],
        2 => [
            'roman' => 'II',
            'title' => 't_directives.chapter_2',
            'tasks' => [5014, 5015, 5016, 5017, 5018, 5019, 5020, 5021, 5022, 5023],
            'reward' => ['metal' => 1500, 'crystal' => 750, 'deuterium' => 250, 'dark_matter' => 2000],
        ],
        3 => [
            'roman' => 'III',
            'title' => 't_directives.chapter_3',
            'tasks' => [5024, 5025, 5026, 5027, 5028, 5029, 5030, 5031, 5032],
            'reward' => ['metal' => 4000, 'crystal' => 1500, 'deuterium' => 1000, 'dark_matter' => 3000],
        ],
        4 => [
            'roman' => 'IV',
            'title' => 't_directives.chapter_4',
            'tasks' => [5033, 5034, 5035, 5036, 5037, 5038, 5039, 5040, 5041, 5042],
            'reward' => ['metal' => 10000, 'crystal' => 5000, 'deuterium' => 2500, 'dark_matter' => 4000],
        ],
        5 => [
            'roman' => 'V',
            'title' => 't_directives.chapter_5',
            'tasks' => [5043, 5044, 5045, 5046, 5047, 5048, 5049, 5050, 5051, 5052, 5053],
            'reward' => ['metal' => 15000, 'crystal' => 7500, 'deuterium' => 1500, 'dark_matter' => 5000],
        ],
        6 => [
            'roman' => 'VI',
            'title' => 't_directives.chapter_6',
            'tasks' => [5054, 5055, 5056, 5057, 5058, 5059, 5060, 5061, 5062, 5063, 5064, 5065, 5066],
            'reward' => ['metal' => 15000, 'crystal' => 7500, 'deuterium' => 1500, 'dark_matter' => 6000],
            'requires' => 'lifeforms',
        ],
        7 => [
            'roman' => 'VII',
            'title' => 't_directives.chapter_7',
            'tasks' => [5067, 5068, 5069, 5070],
            'reward' => ['metal' => 5000, 'crystal' => 2500, 'deuterium' => 1500, 'dark_matter' => 3000],
        ],
        8 => [
            'roman' => 'VIII',
            'title' => 't_directives.chapter_8',
            'tasks' => [5071, 5072, 5073, 5074, 5075, 5076, 5077],
            'reward' => ['lithium' => 1000, 'dark_matter' => 5000],
            'requires' => 'orion',
        ],
    ];

    /**
     * Tasks by id (live's ids start at 5001): the picture shown with the description (a game object's, else First
     * Officer Nova), the missions and the reward.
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

        // Directive II – The First Ship (live ids unknown: numbered on from Directive I).
        5014 => ['image' => 'small_cargo', 'actions' => [['type' => 'techtree', 'object' => 'small_cargo']], 'reward' => ['deuterium' => 300]],
        5015 => ['image' => 'research_lab', 'actions' => [['type' => 'building', 'object' => 'research_lab', 'level' => 1]], 'reward' => ['metal' => 100, 'crystal' => 200, 'deuterium' => 100]],
        5016 => ['image' => 'energy_technology', 'actions' => [['type' => 'research', 'object' => 'energy_technology', 'level' => 1]], 'reward' => ['crystal' => 500, 'deuterium' => 250]],
        5017 => ['image' => 'combustion_drive', 'actions' => [['type' => 'research', 'object' => 'combustion_drive', 'level' => 2]], 'reward' => ['crystal' => 500, 'deuterium' => 250]],
        5018 => ['image' => 'robot_factory', 'actions' => [['type' => 'building', 'object' => 'robot_factory', 'level' => 2]], 'reward' => ['metal' => 500, 'crystal' => 250, 'deuterium' => 400]],
        5019 => ['image' => 'shipyard', 'actions' => [['type' => 'building', 'object' => 'shipyard', 'level' => 2]], 'reward' => ['metal' => 500, 'crystal' => 250, 'deuterium' => 400]],
        5020 => ['image' => 'small_cargo', 'actions' => [['type' => 'ships', 'object' => 'small_cargo', 'amount' => 1]], 'reward' => ['metal' => 500, 'crystal' => 250, 'deuterium' => 100]],
        5021 => ['image' => null, 'actions' => [['type' => 'alliance']], 'reward' => ['metal' => 300, 'crystal' => 150]],
        5022 => ['image' => null, 'actions' => [['type' => 'rename_home_planet']], 'reward' => ['metal' => 300, 'crystal' => 150]],
        5023 => ['image' => null, 'actions' => [['type' => 'buddy_request']], 'reward' => ['metal' => 300, 'crystal' => 150]],

        // Directive III – Knowledge Is Power.
        5024 => ['image' => 'energy_technology', 'actions' => [['type' => 'research', 'object' => 'energy_technology', 'level' => 3]], 'reward' => ['metal' => 2500, 'crystal' => 1500]],
        5025 => ['image' => 'fusion_plant', 'actions' => [['type' => 'building', 'object' => 'fusion_plant', 'level' => 1]], 'reward' => ['metal' => 500, 'crystal' => 250, 'deuterium' => 100]],
        5026 => ['image' => 'fusion_plant', 'actions' => [['type' => 'teardown', 'object' => 'fusion_plant']], 'reward' => ['metal' => 300, 'crystal' => 200, 'deuterium' => 100]],
        5027 => ['image' => 'solar_satellite', 'actions' => [
            ['type' => 'building', 'object' => 'metal_mine', 'level' => 8],
            ['type' => 'building', 'object' => 'solar_plant', 'level' => 10],
            ['type' => 'building', 'object' => 'metal_mine', 'level' => 9],
            ['type' => 'building', 'object' => 'crystal_mine', 'level' => 7],
            ['type' => 'ships', 'object' => 'solar_satellite', 'amount' => 2],
            ['type' => 'building', 'object' => 'deuterium_synthesizer', 'level' => 6],
        ], 'reward' => ['metal' => 5000, 'crystal' => 2500]],
        5028 => ['image' => 'espionage_technology', 'actions' => [
            ['type' => 'building', 'object' => 'research_lab', 'level' => 3],
            ['type' => 'research', 'object' => 'espionage_technology', 'level' => 2],
            ['type' => 'building', 'object' => 'shipyard', 'level' => 3],
            ['type' => 'research', 'object' => 'combustion_drive', 'level' => 3],
        ], 'reward' => ['metal' => 3500, 'crystal' => 4500, 'deuterium' => 2500]],
        5029 => ['image' => 'espionage_probe', 'actions' => [['type' => 'ships', 'object' => 'espionage_probe', 'amount' => 1]], 'reward' => ['crystal' => 1000]],
        5030 => ['image' => null, 'actions' => [['type' => 'spy_player']], 'reward' => ['crystal' => 500]],
        5031 => ['image' => 'small_cargo', 'actions' => [['type' => 'fleet_to_16']], 'reward' => ['metal' => 1500, 'crystal' => 500, 'deuterium' => 250]],
        5032 => ['image' => null, 'actions' => [['type' => 'recall']], 'reward' => ['metal' => 500, 'crystal' => 500, 'deuterium' => 500]],

        // Directive IV – Deep Space.
        5033 => ['image' => 'metal_mine', 'actions' => [
            ['type' => 'building', 'object' => 'metal_mine', 'level' => 10],
            ['type' => 'building', 'object' => 'crystal_mine', 'level' => 8],
            ['type' => 'building', 'object' => 'metal_mine', 'level' => 11],
            ['type' => 'building', 'object' => 'crystal_mine', 'level' => 9],
            ['type' => 'building', 'object' => 'metal_mine', 'level' => 12],
            ['type' => 'building', 'object' => 'crystal_mine', 'level' => 10],
            ['type' => 'building', 'object' => 'deuterium_synthesizer', 'level' => 7],
            ['type' => 'building', 'object' => 'metal_mine', 'level' => 13],
            ['type' => 'building', 'object' => 'crystal_mine', 'level' => 11],
            ['type' => 'building', 'object' => 'deuterium_synthesizer', 'level' => 8],
            ['type' => 'building', 'object' => 'metal_mine', 'level' => 14],
            ['type' => 'building', 'object' => 'crystal_mine', 'level' => 12],
            ['type' => 'building', 'object' => 'deuterium_synthesizer', 'level' => 10],
        ], 'reward' => ['metal' => 50000, 'crystal' => 15000, 'deuterium' => 5000]],
        5034 => ['image' => 'espionage_probe', 'actions' => [
            ['type' => 'research', 'object' => 'espionage_technology', 'level' => 4],
            ['type' => 'research', 'object' => 'impulse_drive', 'level' => 3],
        ], 'reward' => ['metal' => 12000, 'crystal' => 30000, 'deuterium' => 4000]],
        5035 => ['image' => 'astrophysics', 'actions' => [['type' => 'research', 'object' => 'astrophysics', 'level' => 1]], 'reward' => ['metal' => 2000, 'crystal' => 4000, 'deuterium' => 2000]],
        5036 => ['image' => 'shipyard', 'actions' => [['type' => 'building', 'object' => 'shipyard', 'level' => 4]], 'reward' => ['metal' => 1000, 'crystal' => 500, 'deuterium' => 250]],
        5037 => ['image' => 'colony_ship', 'actions' => [['type' => 'ships', 'object' => 'colony_ship', 'amount' => 1]], 'reward' => ['metal' => 5000, 'crystal' => 8000, 'deuterium' => 2500]],
        5038 => ['image' => null, 'actions' => [['type' => 'colonise']], 'reward' => ['colony_ship' => 1]],
        5039 => ['image' => null, 'actions' => [['type' => 'rename_colony']], 'reward' => ['metal' => 5000, 'crystal' => 1500, 'deuterium' => 500]],
        5040 => ['image' => 'metal_mine', 'actions' => [
            ['type' => 'building_colony', 'object' => 'metal_mine', 'level' => 2],
            ['type' => 'building_colony', 'object' => 'solar_plant', 'level' => 1],
            ['type' => 'building_colony', 'object' => 'metal_mine', 'level' => 3],
            ['type' => 'building_colony', 'object' => 'solar_plant', 'level' => 2],
            ['type' => 'building_colony', 'object' => 'metal_mine', 'level' => 5],
            ['type' => 'building_colony', 'object' => 'solar_plant', 'level' => 3],
            ['type' => 'building_colony', 'object' => 'crystal_mine', 'level' => 2],
            ['type' => 'building_colony', 'object' => 'solar_plant', 'level' => 4],
            ['type' => 'building_colony', 'object' => 'crystal_mine', 'level' => 3],
            ['type' => 'building_colony', 'object' => 'solar_plant', 'level' => 5],
        ], 'reward' => ['metal' => 1000, 'crystal' => 500]],
        5041 => ['image' => 'computer_technology', 'actions' => [['type' => 'research', 'object' => 'computer_technology', 'level' => 1]], 'reward' => ['crystal' => 200, 'deuterium' => 300]],
        5042 => ['image' => null, 'actions' => [['type' => 'expedition', 'object' => 'small_cargo']], 'reward' => ['metal' => 2000, 'crystal' => 2000]],

        // Directive V – Securing the Borders.
        5043 => ['image' => 'rocket_launcher', 'actions' => [['type' => 'ships', 'object' => 'rocket_launcher', 'amount' => 1]], 'reward' => ['metal' => 1000]],
        5044 => ['image' => 'laser_technology', 'actions' => [['type' => 'research', 'object' => 'laser_technology', 'level' => 3]], 'reward' => ['metal' => 700, 'crystal' => 350]],
        5045 => ['image' => 'light_laser', 'actions' => [['type' => 'ships', 'object' => 'light_laser', 'amount' => 1]], 'reward' => ['metal' => 750, 'crystal' => 250]],
        5046 => ['image' => 'laser_technology', 'actions' => [['type' => 'research', 'object' => 'laser_technology', 'level' => 6]], 'reward' => ['metal' => 5600, 'crystal' => 2800]],
        5047 => ['image' => 'heavy_laser', 'actions' => [['type' => 'ships', 'object' => 'heavy_laser', 'amount' => 1]], 'reward' => ['metal' => 3000, 'crystal' => 1000]],
        5048 => ['image' => 'armor_technology', 'actions' => [['type' => 'research', 'object' => 'armor_technology', 'level' => 2]], 'reward' => ['metal' => 1500]],
        5049 => ['image' => 'research_lab', 'actions' => [['type' => 'building', 'object' => 'research_lab', 'level' => 4]], 'reward' => ['metal' => 800, 'crystal' => 1600, 'deuterium' => 800]],
        5050 => ['image' => 'weapon_technology', 'actions' => [['type' => 'research', 'object' => 'weapon_technology', 'level' => 1, 'name' => 't_directives.name_weapon_technology']], 'reward' => ['metal' => 400, 'crystal' => 100]],
        5051 => ['image' => 'research_lab', 'actions' => [['type' => 'building', 'object' => 'research_lab', 'level' => 6]], 'reward' => ['metal' => 4800, 'crystal' => 9600, 'deuterium' => 4800]],
        5052 => ['image' => 'shielding_technology', 'actions' => [['type' => 'research', 'object' => 'shielding_technology', 'level' => 1, 'name' => 't_directives.name_shielding_technology']], 'reward' => ['metal' => 100, 'crystal' => 300]],
        5053 => ['image' => 'heavy_fighter', 'actions' => [['type' => 'ships', 'object' => 'heavy_fighter', 'amount' => 1]], 'reward' => ['metal' => 3000, 'crystal' => 2000]],

        // Directive VI – Alien Life (lifeforms). Live names the Humans' buildings and research; the missions count the
        // species of the planet (building 1: housing, 2: food, 3: research centre; research slot 1).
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
        5064 => ['image' => null, 'actions' => [['type' => 'artefacts_found', 'amount' => 200]], 'reward' => ['metal' => 62500, 'crystal' => 12500, 'deuterium' => 6250]],
        5065 => ['image' => null, 'actions' => [
            ['type' => 'lf_building', 'index' => 2, 'level' => 24, 'name' => 't_directives.name_biosphere_farm'],
            ['type' => 'lf_building', 'index' => 1, 'level' => 23, 'name' => 't_directives.name_residential_sector'],
            ['type' => 'lf_slot_unlocked', 'slot' => 3],
        ], 'reward' => ['metal' => 10000, 'crystal' => 3500]],
        5066 => ['image' => null, 'actions' => [['type' => 'artefact_tech']], 'reward' => ['metal' => 5000, 'crystal' => 2500]],

        // Directive VII – Further Tips.
        5067 => ['image' => 'recycler', 'actions' => [['type' => 'ships', 'object' => 'recycler', 'amount' => 1]], 'reward' => ['metal' => 5000, 'crystal' => 2500, 'deuterium' => 1000]],
        5068 => ['image' => 'recycler', 'actions' => [['type' => 'recycle']], 'reward' => ['metal' => 10000, 'crystal' => 5000]],
        5069 => ['image' => null, 'actions' => [['type' => 'character_class']], 'reward' => ['metal' => 2500, 'crystal' => 1000, 'deuterium' => 500]],
        5070 => ['image' => null, 'actions' => [['type' => 'merchant']], 'reward' => ['dark_matter' => 2500]],

        // Directive VIII – Orion (Orion). Explore Orion's live reward is 5 of an item not identified yet: left out.
        5071 => ['image' => null, 'actions' => [['type' => 'building', 'object' => 'interstellar_anomaly_scanner', 'level' => 1, 'name' => 't_directives.name_ias']], 'reward' => ['lithium' => 1420]],
        5072 => ['image' => null, 'actions' => [
            ['type' => 'orion_open'],
            ['type' => 'orion_tab', 'object' => 'scanner'],
            ['type' => 'orion_scan'],
            ['type' => 'orion_discover'],
        ], 'reward' => []],
        5073 => ['image' => null, 'actions' => [['type' => 'orion_tab', 'object' => 'missions'], ['type' => 'orion_send']], 'reward' => ['lithium' => 300]],
        5074 => ['image' => null, 'actions' => [['type' => 'orion_tab', 'object' => 'production'], ['type' => 'lithium_conversion']], 'reward' => ['lithium' => 200]],
        5075 => ['image' => null, 'actions' => [['type' => 'orion_collect']], 'reward' => ['lithium' => 500]],
        5076 => ['image' => null, 'actions' => [
            ['type' => 'building_nth', 'object' => 'interstellar_anomaly_scanner', 'level' => 10, 'nth' => 1],
            ['type' => 'building_nth', 'object' => 'interstellar_anomaly_scanner', 'level' => 10, 'nth' => 2],
        ], 'reward' => ['metal' => 20000, 'crystal' => 10000, 'deuterium' => 5000]],
        5077 => ['image' => null, 'actions' => [['type' => 'open_galaxy'], ['type' => 'orion_pvp']], 'reward' => ['metal' => 20000, 'crystal' => 10000, 'deuterium' => 5000]],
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
