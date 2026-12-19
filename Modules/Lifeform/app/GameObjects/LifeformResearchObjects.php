<?php

namespace Modules\Lifeform\GameObjects;

use OGame\Enums\CharacterClass;
use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Enums\LifeformEffectType as E;
use OGame\GameObjects\Models\Fields\GameObjectAssets;
use OGame\GameObjects\Models\Fields\GameObjectPrice;
use OGame\GameObjects\Models\Fields\LifeformEffect;
use OGame\GameObjects\Models\LifeformResearchObject;

/**
 * The 72 lifeform research (18 per species; research x2yy sits in slot yy).
 *
 * Costs (base and factor, cost per level base * factor^(L-1) * L) and time base and factor: from the public
 * MIT-licensed ogame-go library (github.com/alaingilbert/ogame, pkg/ogame/lfResearches.go). A second public table
 * disagrees on 11205 Orbital Den and 11218 Supercomputer; those two costs are unverified.
 */
class LifeformResearchObjects
{
    /**
     * Civil ships that fly: Small and Large Cargo, Colony Ship, Recycler, Espionage Probe.
     */
    private const CIVIL_SHIPS = [202, 203, 208, 209, 210];

    /**
     * Defence units: Rocket Launcher to Large Shield Dome.
     */
    private const DEFENCES = [401, 402, 403, 404, 405, 406, 407, 408];

    /**
     * Every ship that flies (no Solar Satellite, no Crawler).
     */
    private const FLYING_SHIPS = [202, 203, 204, 205, 206, 207, 208, 209, 210, 211, 213, 214, 215, 218, 219];

    /**
     * Cap of the fuel consumption reduction from Efficiency Module and Heat Recovery, assumed to apply to both
     * together. Confidence: unverified (player wiki; whether each or both together is open).
     */
    public const FUEL_REDUCTION_MAX = 0.3;

    /**
     * [id, machine name, metal, crystal, deuterium, cost factor, time base seconds, time factor]
     *
     * @var array<int, array{int, string, int, int, int, float, int, float}>
     */
    private const DATA = [
            [11201, 'lf_intergalactic_envoys', 5000, 2500, 500, 1.3, 1000, 1.2],
            [11202, 'lf_high_performance_extractors', 7000, 10000, 5000, 1.5, 2000, 1.3],
            [11203, 'lf_fusion_drives', 15000, 10000, 5000, 1.3, 2500, 1.3],
            [11204, 'lf_stealth_field_generator', 20000, 15000, 7500, 1.3, 3500, 1.3],
            [11205, 'lf_orbital_den', 25000, 20000, 10000, 1.4, 4500, 1.3],
            [11206, 'lf_research_ai', 35000, 25000, 15000, 1.5, 5000, 1.3],
            [11207, 'lf_high_performance_terraformer', 70000, 40000, 20000, 1.3, 8000, 1.3],
            [11208, 'lf_enhanced_production_technologies', 80000, 50000, 20000, 1.5, 6000, 1.3],
            [11209, 'lf_light_fighter_mk_ii', 320000, 240000, 100000, 1.5, 6500, 1.4],
            [11210, 'lf_cruiser_mk_ii', 320000, 240000, 100000, 1.5, 7000, 1.4],
            [11211, 'lf_improved_lab_technology', 120000, 30000, 25000, 1.5, 7500, 1.3],
            [11212, 'lf_plasma_terraformer', 100000, 40000, 30000, 1.3, 10000, 1.3],
            [11213, 'lf_low_temperature_drives', 200000, 100000, 100000, 1.3, 8500, 1.3],
            [11214, 'lf_bomber_mk_ii', 160000, 120000, 50000, 1.5, 9000, 1.4],
            [11215, 'lf_destroyer_mk_ii', 160000, 120000, 50000, 1.5, 9500, 1.4],
            [11216, 'lf_battlecruiser_mk_ii', 320000, 240000, 100000, 1.5, 10000, 1.4],
            [11217, 'lf_robot_assistants', 300000, 180000, 120000, 1.5, 11000, 1.3],
            [11218, 'lf_supercomputer', 500000, 300000, 200000, 1.3, 13000, 1.3],
            [12201, 'lf_volcanic_batteries', 10000, 6000, 1000, 1.5, 1000, 1.3],
            [12202, 'lf_acoustic_scanning', 7500, 12500, 5000, 1.5, 2000, 1.3],
            [12203, 'lf_high_energy_pump_systems', 15000, 10000, 5000, 1.5, 2500, 1.3],
            [12204, 'lf_cargo_hold_expansion_civilian_ships', 20000, 15000, 7500, 1.3, 3500, 1.4],
            [12205, 'lf_magma_powered_production', 25000, 20000, 10000, 1.5, 4500, 1.3],
            [12206, 'lf_geothermal_power_plants', 50000, 50000, 20000, 1.5, 5000, 1.3],
            [12207, 'lf_depth_sounding', 70000, 40000, 20000, 1.5, 5000, 1.3],
            [12208, 'lf_ion_crystal_enhancement_heavy_fighter', 160000, 120000, 50000, 1.5, 6000, 1.4],
            [12209, 'lf_improved_stellarator', 75000, 55000, 25000, 1.5, 6500, 1.3],
            [12210, 'lf_hardened_diamond_drill_heads', 85000, 40000, 35000, 1.5, 7000, 1.3],
            [12211, 'lf_seismic_mining_technology', 120000, 30000, 25000, 1.5, 7500, 1.3],
            [12212, 'lf_magma_powered_pump_systems', 100000, 40000, 30000, 1.5, 8000, 1.3],
            [12213, 'lf_ion_crystal_modules', 200000, 100000, 100000, 1.2, 8500, 1.3],
            [12214, 'lf_optimised_silo_construction_method', 220000, 110000, 110000, 1.3, 9000, 1.3],
            [12215, 'lf_diamond_energy_transmitter', 240000, 120000, 120000, 1.3, 9500, 1.3],
            [12216, 'lf_obsidian_shield_reinforcement', 250000, 250000, 250000, 1.4, 10000, 1.4],
            [12217, 'lf_rune_shields', 500000, 300000, 200000, 1.5, 13000, 1.3],
            [12218, 'lf_rocktal_collector_enhancement', 300000, 180000, 120000, 1.7, 11000, 1.4],
            [13201, 'lf_catalyser_technology', 10000, 6000, 1000, 1.5, 1000, 1.3],
            [13202, 'lf_plasma_drive', 7500, 12500, 5000, 1.3, 2000, 1.3],
            [13203, 'lf_efficiency_module', 15000, 10000, 5000, 1.5, 2500, 1.4],
            [13204, 'lf_depot_ai', 20000, 15000, 7500, 1.3, 3500, 1.3],
            [13205, 'lf_general_overhaul_light_fighter', 160000, 120000, 50000, 1.5, 4500, 1.4],
            [13206, 'lf_automated_transport_lines', 50000, 50000, 20000, 1.5, 5000, 1.3],
            [13207, 'lf_improved_drone_ai', 70000, 40000, 20000, 1.3, 5500, 1.3],
            [13208, 'lf_experimental_recycling_technology', 160000, 120000, 50000, 1.5, 6000, 1.4],
            [13209, 'lf_general_overhaul_cruiser', 160000, 120000, 50000, 1.5, 6500, 1.4],
            [13210, 'lf_slingshot_autopilot', 85000, 40000, 35000, 1.2, 7000, 1.3],
            [13211, 'lf_high_temperature_superconductors', 120000, 30000, 25000, 1.3, 7500, 1.3],
            [13212, 'lf_general_overhaul_battleship', 160000, 120000, 50000, 1.5, 8000, 1.4],
            [13213, 'lf_artificial_swarm_intelligence', 200000, 100000, 100000, 1.5, 8500, 1.3],
            [13214, 'lf_general_overhaul_battlecruiser', 160000, 120000, 50000, 1.5, 9000, 1.4],
            [13215, 'lf_general_overhaul_bomber', 320000, 240000, 100000, 1.5, 9500, 1.4],
            [13216, 'lf_general_overhaul_destroyer', 320000, 240000, 100000, 1.5, 10000, 1.4],
            [13217, 'lf_experimental_weapons_technology', 500000, 300000, 200000, 1.5, 13000, 1.3],
            [13218, 'lf_mechan_general_enhancement', 300000, 180000, 120000, 1.7, 11000, 1.4],
            [14201, 'lf_heat_recovery', 10000, 6000, 1000, 1.5, 1000, 1.4],
            [14202, 'lf_sulphide_process', 7500, 12500, 5000, 1.5, 2000, 1.3],
            [14203, 'lf_psionic_network', 15000, 10000, 5000, 1.5, 2500, 1.4],
            [14204, 'lf_telekinetic_tractor_beam', 20000, 15000, 7500, 1.5, 3500, 1.4],
            [14205, 'lf_enhanced_sensor_technology', 25000, 20000, 10000, 1.5, 4500, 1.4],
            [14206, 'lf_neuromodal_compressor', 50000, 50000, 20000, 1.3, 5000, 1.4],
            [14207, 'lf_neuro_interface', 70000, 40000, 20000, 1.5, 5500, 1.3],
            [14208, 'lf_interplanetary_analysis_network', 80000, 50000, 20000, 1.2, 6000, 1.2],
            [14209, 'lf_overclocking_heavy_fighter', 320000, 240000, 100000, 1.5, 6500, 1.4],
            [14210, 'lf_telekinetic_drive', 85000, 40000, 35000, 1.2, 7000, 1.2],
            [14211, 'lf_sixth_sense', 120000, 30000, 25000, 1.5, 7500, 1.4],
            [14212, 'lf_psychoharmoniser', 100000, 40000, 30000, 1.5, 8000, 1.3],
            [14213, 'lf_efficient_swarm_intelligence', 200000, 100000, 100000, 1.5, 8500, 1.3],
            [14214, 'lf_overclocking_large_cargo', 160000, 120000, 50000, 1.5, 9000, 1.4],
            [14215, 'lf_gravitation_sensors', 240000, 120000, 120000, 1.5, 9500, 1.4],
            [14216, 'lf_overclocking_battleship', 320000, 240000, 100000, 1.5, 10000, 1.4],
            [14217, 'lf_psionic_shield_matrix', 500000, 300000, 200000, 1.5, 13000, 1.3],
            [14218, 'lf_kaelesh_discoverer_enhancement', 300000, 180000, 120000, 1.7, 11000, 1.4],
    ];

    /**
     * Returns all lifeform research objects.
     *
     * @return array<LifeformResearchObject>
     */
    public static function get(): array
    {
        $effects = self::effects();
        $objects = [];
        foreach (self::DATA as [$id, $machineName, $metal, $crystal, $deuterium, $factor, $timeBase, $timeFactor]) {
            $object = new LifeformResearchObject();
            $object->id = $id;
            $object->machine_name = $machineName;
            $object->title = __('t_lifeforms.objects.' . $machineName);
            // Description texts from t_lifeforms.descriptions (empty until filled in with the original OGame text).
            $object->description = self::descriptionText($machineName, 'description');
            $object->description_long = self::descriptionText($machineName, 'description_long');
            $object->species = LifeformSpecies::fromObjectId($id);
            $object->price = new GameObjectPrice($metal, $crystal, $deuterium, 0, $factor, false, null, true);
            $object->timeBase = $timeBase;
            $object->timeFactor = $timeFactor;
            $object->effects = $effects[$id] ?? [];
            $object->assets = new GameObjectAssets();
            $object->assets->imgMicro = '';
            $object->assets->imgSmall = '';
            $objects[] = $object;
        }

        return $objects;
    }

    /**
     * Effects per research id, per level before XP and tech boost (fractions). Research acts empire-wide: each
     * planet's level counts, scaled by (1 + XP factor + tech boost of that planet). Research not listed, or listed
     * with a null value, has no known value (Orbital Den, Ion Crystal Modules, Slingshot Autopilot, Psionic Network,
     * Interplanetary Analysis Network, Obsidian Shield Reinforcement and others).
     *
     * @return array<int, array<LifeformEffect>>
     */
    private static function effects(): array
    {
        return [
            // Humans
            11201 => [new LifeformEffect(E::ExplorationFlightSpeed, 0.01, 'live')], // Intergalactic Envoys
            11202 => self::production(0.0006, 'live'), // High-Performance Extractors
            11203 => [new LifeformEffect(E::ShipSpeed, 0.005, 'unverified', self::CIVIL_SHIPS)], // Fusion Drives
            11204 => [new LifeformEffect(E::ResearchTimeReduction, 0.002, 'serverData', [106], 0.99)], // Stealth Field Generator: espionage
            11206 => [new LifeformEffect(E::ResearchTimeReduction, 0.001, 'serverData', [], 0.99)], // Research AI
            11207 => [new LifeformEffect(E::BuildTimeReduction, 0.002, 'serverData', [33], 0.99)], // High-Performance Terraformer
            11208 => self::production(0.0006, 'live'), // Enhanced Production Technologies
            11209 => self::shipStats([204], 0.003, 'live'), // Light Fighter Mk II
            11210 => self::shipStats([206], 0.003, 'live'), // Cruiser Mk II
            11211 => [new LifeformEffect(E::ResearchTimeReduction, 0.001, 'serverData', [], 0.99)], // Improved Lab Technology
            11212 => [new LifeformEffect(E::BuildTimeReduction, 0.002, 'serverData', [33], 0.99)], // Plasma Terraformer
            11213 => [new LifeformEffect(E::ResearchTimeReduction, 0.002, 'serverData', [106], 0.99)], // Low-Temperature Drives: espionage
            11214 => self::shipStats([211], 0.003, 'unverified'), // Bomber Mk II
            11215 => self::shipStats([213], 0.003, 'live'), // Destroyer Mk II
            11216 => self::shipStats([215], 0.003, 'live'), // Battlecruiser Mk II
            11217 => [new LifeformEffect(E::ResearchTimeReduction, 0.002, 'serverData', [], 0.99)], // Robot Assistants
            11218 => [new LifeformEffect(E::ResearchTimeReduction, 0.003, 'serverData', [124], 0.99)], // Supercomputer: astrophysics

            // Rock'tal
            12201 => [new LifeformEffect(E::EnergyProduction, 0.0025, 'live')], // Volcanic Batteries
            12202 => [new LifeformEffect(E::CrystalProduction, null, 'unverified')], // Acoustic Scanning
            12203 => [new LifeformEffect(E::DeuteriumProduction, 0.0008, 'live')], // High Energy Pump Systems
            12204 => [new LifeformEffect(E::ShipCargo, 0.004, 'live', self::CIVIL_SHIPS)], // Cargo Hold Expansion (Civilian Ships)
            12205 => self::production(null, 'unverified'), // Magma-Powered Production
            12206 => [new LifeformEffect(E::EnergyProduction, null, 'unverified')], // Geothermal Power Plants (a player wiki says 0.25%)
            12207 => [new LifeformEffect(E::MetalProduction, 0.0008, 'live')], // Depth Sounding
            12208 => self::shipStats([205], 0.003, 'unverified'), // Ion Crystal Enhancement (Heavy Fighter)
            12209 => [ // Improved Stellarator: plasma technology
                new LifeformEffect(E::CostReduction, 0.0015, 'live', [122], 0.5),
                new LifeformEffect(E::ResearchTimeReduction, 0.003, 'serverData', [122], 0.99),
            ],
            12210 => [new LifeformEffect(E::MetalProduction, 0.0008, 'live')], // Hardened Diamond Drill Heads
            12211 => [new LifeformEffect(E::CrystalProduction, null, 'unverified')], // Seismic Mining Technology
            12212 => [new LifeformEffect(E::DeuteriumProduction, null, 'unverified')], // Magma-Powered Pump Systems
            12214 => [new LifeformEffect(E::BuildTimeReduction, 0.002, 'serverData', [44], 0.99)], // Optimised Silo Construction Method
            12215 => [new LifeformEffect(E::ResearchTimeReduction, 0.002, 'serverData', [113], 0.99)], // Diamond Energy Transmitter: energy
            // Obsidian Shield Reinforcement: defence structural integrity, shield and weapons +0.5% per level (live
            // bonus page: 21.29% from a summed weight of 42.588).
            12216 => [
                new LifeformEffect(E::ShipWeapon, 0.005, 'live', self::DEFENCES),
                new LifeformEffect(E::ShipShield, 0.005, 'live', self::DEFENCES),
                new LifeformEffect(E::ShipArmour, 0.005, 'live', self::DEFENCES),
            ],
            12217 => [new LifeformEffect(E::ResearchTimeReduction, 0.002, 'serverData', [111], 0.99)], // Rune Shields: armour
            12218 => [new LifeformEffect(E::ClassEnhancement, 0.002, '3rd-party', [CharacterClass::COLLECTOR->value])], // Rock'tal Collector Enhancement

            // Mechas
            13201 => [new LifeformEffect(E::DeuteriumProduction, 0.0008, 'live')], // Catalyser Technology
            13202 => [new LifeformEffect(E::ShipSpeed, 0.002, 'live', array_values(array_diff(self::FLYING_SHIPS, [214])))], // Plasma Drive (not the Deathstar)
            // Efficiency Module: 0.03% per level, capped together with Heat Recovery.
            13203 => [new LifeformEffect(E::ShipFuelReduction, 0.0003, 'live', self::FLYING_SHIPS, self::FUEL_REDUCTION_MAX)],
            13204 => [new LifeformEffect(E::BuildTimeReduction, 0.002, 'serverData', [34], 0.99)], // Depot AI
            13205 => self::shipStats([204], 0.003, 'unverified'), // General Overhaul (Light Fighter)
            13206 => self::production(0.0006, 'live'), // Automated Transport Lines
            13207 => [new LifeformEffect(E::ResearchTimeReduction, 0.002, 'serverData', [106], 0.99)], // Improved Drone AI: espionage
            13208 => self::shipStats([209], 0.01, 'live'), // Experimental Recycling Technology
            13209 => self::shipStats([206], 0.003, 'live'), // General Overhaul (Cruiser)
            13211 => [new LifeformEffect(E::ResearchTimeReduction, 0.002, 'serverData', [113], 0.99)], // High-Temperature Superconductors: energy
            13212 => self::shipStats([207], 0.003, 'live'), // General Overhaul (Battleship)
            13213 => self::production(0.0006, 'live'), // Artificial Swarm Intelligence
            13214 => self::shipStats([215], 0.003, 'live'), // General Overhaul (Battlecruiser)
            13215 => self::shipStats([211], 0.003, 'unverified'), // General Overhaul (Bomber)
            13216 => self::shipStats([213], 0.003, 'live'), // General Overhaul (Destroyer)
            13217 => [new LifeformEffect(E::ResearchTimeReduction, 0.002, 'serverData', [109], 0.99)], // Experimental Weapons Technology: weapons
            13218 => [new LifeformEffect(E::ClassEnhancement, 0.002, 'live', [CharacterClass::GENERAL->value])], // Mechan General Enhancement (live bonus page)

            // Kaelesh
            // Heat Recovery: 0.03% per level, capped together with Efficiency Module.
            14201 => [new LifeformEffect(E::ShipFuelReduction, 0.0003, 'live', self::FLYING_SHIPS, self::FUEL_REDUCTION_MAX)],
            14202 => [new LifeformEffect(E::DeuteriumProduction, null, 'unverified')], // Sulphide Process
            14204 => [new LifeformEffect(E::ExpeditionShips, 0.002, 'live')], // Telekinetic Tractor Beam
            14205 => [new LifeformEffect(E::ExpeditionResources, 0.002, 'live')], // Enhanced Sensor Technology
            14206 => [new LifeformEffect(E::ShipCargo, 0.004, 'live', self::CIVIL_SHIPS)], // Neuromodal Compressor
            14207 => [new LifeformEffect(E::ResearchTimeReduction, 0.001, 'serverData', [], 0.99)], // Neuro-Interface
            14209 => self::shipStats([205], 0.003, 'unverified'), // Overclocking (Heavy Fighter)
            14210 => [new LifeformEffect(E::ExpeditionFlightSpeed, 0.001, 'live')], // Telekinetic Drive
            14211 => [new LifeformEffect(E::ExpeditionResources, 0.002, 'live')], // Sixth Sense
            14212 => self::production(0.0006, 'live'), // Psychoharmoniser
            14213 => [new LifeformEffect(E::ResearchTimeReduction, 0.001, 'serverData', [], 0.99)], // Efficient Swarm Intelligence
            14214 => self::shipStats([203], 0.01, 'live'), // Overclocking (Large Cargo)
            14215 => [new LifeformEffect(E::ExpeditionDarkMatter, 0.001, 'live')], // Gravitation Sensors
            14216 => self::shipStats([207], 0.003, 'live'), // Overclocking (Battleship)
            14217 => [new LifeformEffect(E::ResearchTimeReduction, 0.002, 'serverData', [110], 0.99)], // Psionic Shield Matrix: shielding
            14218 => [new LifeformEffect(E::ClassEnhancement, 0.002, 'live', [CharacterClass::DISCOVERER->value])], // Kaelesh Discoverer Enhancement
        ];
    }

    /**
     * The same production bonus on metal, crystal and deuterium.
     *
     * @param float|null $perLevel
     * @param string $confidence
     * @return array<LifeformEffect>
     */
    private static function production(float|null $perLevel, string $confidence): array
    {
        return [
            new LifeformEffect(E::MetalProduction, $perLevel, $confidence),
            new LifeformEffect(E::CrystalProduction, $perLevel, $confidence),
            new LifeformEffect(E::DeuteriumProduction, $perLevel, $confidence),
        ];
    }

    /**
     * Weapon, shield, armour, speed and cargo bonus for the given ships.
     *
     * @param array<int> $ships
     * @param float $perLevel
     * @param string $confidence
     * @return array<LifeformEffect>
     */
    private static function shipStats(array $ships, float $perLevel, string $confidence): array
    {
        return [
            new LifeformEffect(E::ShipWeapon, $perLevel, $confidence, $ships),
            new LifeformEffect(E::ShipShield, $perLevel, $confidence, $ships),
            new LifeformEffect(E::ShipArmour, $perLevel, $confidence, $ships),
            new LifeformEffect(E::ShipSpeed, $perLevel, $confidence, $ships),
            new LifeformEffect(E::ShipCargo, $perLevel, $confidence, $ships),
        ];
    }

    /**
     * A description text of a lifeform object from t_lifeforms.descriptions ('' when not filled in).
     *
     * @param string $machineName
     * @param string $field 'description' or 'description_long'
     * @return string
     */
    private static function descriptionText(string $machineName, string $field): string
    {
        $key = 't_lifeforms.descriptions.' . $machineName . '.' . $field;
        $text = __($key);

        return is_string($text) && $text !== $key ? $text : '';
    }
}
