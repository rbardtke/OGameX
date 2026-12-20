<?php

namespace Modules\Lifeform\GameObjects;

use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Enums\LifeformEffectType as E;
use OGame\GameObjects\Models\Fields\GameObjectAssets;
use OGame\GameObjects\Models\Fields\GameObjectPrice;
use OGame\GameObjects\Models\Fields\LifeformEffect;
use OGame\GameObjects\Models\LifeformBuildingObject;

/**
 * The 48 lifeform buildings (12 per species).
 *
 * Costs (base and factor, cost per level base * factor^(L-1) * L), time base and factor, building requirements and
 * the energy needed to build: from the public MIT-licensed ogame-go library (github.com/alaingilbert/ogame,
 * pkg/ogame/lfBuildings.go). A second public table disagrees on 11112 Planetary Shield, 14102 Antimatter Condenser
 * and 14107 Cloning Laboratory; those three costs are unverified.
 *
 * Energy use per level floor(base * L * factor^L): live (read back from resource settings pages and the Empire view)
 * for Rock'tal 12101-12111 and the Mecha buildings marked live; unverified (player wiki) for the rest. Residential
 * Sector: not known.
 */
class LifeformBuildingObjects
{
    /**
     * Time factor of the Biosphere Farm (11102). The ogame-go table has 1.25, but a live timer (level 74 at
     * robotics 15, nanite 9, economy speed 10, about 13 h) fits 1.21; 1.25 would give about 149 h. Confidence: live
     * (one player timer).
     */
    public const BIOSPHERE_FARM_TIME_FACTOR = 1.21;

    /**
     * [id, machine name, metal, crystal, deuterium, cost factor, time base seconds, time factor,
     *  energy use base (null: not known), energy use factor, energy use confidence]
     *
     * @var array<int, array{int, string, int, int, int, float, int, float, int|null, float|null, string}>
     */
    private const DATA = [
            [11101, 'lf_residential_sector', 7, 2, 0, 1.2, 40, 1.21, null, null, 'unverified'],
            [11102, 'lf_biosphere_farm', 5, 2, 0, 1.23, 40, self::BIOSPHERE_FARM_TIME_FACTOR, 8, 1.02, 'unverified'],
            [11103, 'lf_research_centre', 20000, 25000, 10000, 1.3, 16000, 1.25, 10, 1.08, 'unverified'],
            [11104, 'lf_academy_of_sciences', 5000, 3200, 1500, 1.7, 16000, 1.6, 15, 1.25, 'unverified'],
            [11105, 'lf_neuro_calibration_centre', 50000, 40000, 50000, 1.7, 64000, 1.7, 30, 1.25, 'unverified'],
            [11106, 'lf_high_energy_smelting', 9000, 6000, 3000, 1.5, 2000, 1.3, 40, 1.1, 'unverified'],
            [11107, 'lf_food_silo', 25000, 13000, 7000, 1.09, 12000, 1.17, 0, 1.0, 'unverified'],
            [11108, 'lf_fusion_powered_production', 50000, 25000, 15000, 1.5, 28000, 1.2, 80, 1.1, 'unverified'],
            [11109, 'lf_skyscraper', 75000, 20000, 25000, 1.09, 40000, 1.2, 50, 1.02, 'unverified'],
            [11110, 'lf_biotech_lab', 150000, 30000, 15000, 1.12, 52000, 1.2, 60, 1.03, 'unverified'],
            [11111, 'lf_metropolis', 80000, 35000, 60000, 1.5, 90000, 1.3, 90, 1.05, 'unverified'],
            [11112, 'lf_planetary_shield', 250000, 125000, 125000, 1.2, 95000, 1.2, 100, 1.02, 'unverified'],
            [12101, 'lf_meditation_enclave', 9, 3, 0, 1.2, 40, 1.21, 0, 1.0, 'live'],
            [12102, 'lf_crystal_farm', 7, 2, 0, 1.2, 40, 1.21, 0, 1.0, 'live'],
            [12103, 'lf_rune_technologium', 40000, 10000, 15000, 1.3, 16000, 1.25, 15, 1.1, 'live'],
            [12104, 'lf_rune_forge', 5000, 3800, 1000, 1.7, 16000, 1.6, 20, 1.35, 'live'],
            [12105, 'lf_oriktorium', 50000, 40000, 50000, 1.65, 64000, 1.7, 60, 1.3, 'live'],
            [12106, 'lf_magma_forge', 10000, 8000, 1000, 1.4, 2000, 1.3, 40, 1.1, 'live'],
            [12107, 'lf_disruption_chamber', 20000, 15000, 10000, 1.2, 16000, 1.25, 0, 1.0, 'live'],
            [12108, 'lf_megalith', 50000, 35000, 15000, 1.5, 40000, 1.4, 80, 1.3, 'live'],
            [12109, 'lf_crystal_refinery', 85000, 44000, 25000, 1.4, 40000, 1.2, 90, 1.1, 'live'],
            [12110, 'lf_deuterium_synthesiser', 120000, 50000, 20000, 1.4, 52000, 1.2, 90, 1.1, 'live'],
            [12111, 'lf_mineral_research_centre', 250000, 150000, 100000, 1.8, 90000, 1.3, 120, 1.3, 'live'],
            [12112, 'lf_advanced_recycling_plant', 250000, 125000, 125000, 1.5, 95000, 1.3, 100, 1.1, 'unverified'],
            [13101, 'lf_assembly_line', 6, 2, 0, 1.21, 40, 1.22, 0, 1.0, 'live'],
            [13102, 'lf_fusion_cell_factory', 5, 2, 0, 1.18, 48, 1.2, 0, 1.0, 'live'],
            [13103, 'lf_robotics_research_centre', 30000, 20000, 10000, 1.3, 16000, 1.25, 13, 1.08, 'live'],
            [13104, 'lf_update_network', 5000, 3800, 1000, 1.8, 16000, 1.6, 10, 1.2, 'live'],
            [13105, 'lf_quantum_computer_centre', 50000, 40000, 50000, 1.8, 64000, 1.7, 40, 1.2, 'live'],
            [13106, 'lf_automatised_assembly_centre', 7500, 7000, 1000, 1.3, 2000, 1.3, 0, 1.0, 'live'],
            [13107, 'lf_high_performance_transformer', 35000, 15000, 10000, 1.5, 16000, 1.4, 40, 1.05, 'live'],
            [13108, 'lf_microchip_assembly_line', 50000, 20000, 30000, 1.07, 12000, 1.17, 40, 1.01, 'live'],
            [13109, 'lf_production_assembly_hall', 100000, 10000, 3000, 1.14, 40000, 1.3, 80, 1.04, 'live'],
            [13110, 'lf_high_performance_synthesiser', 100000, 40000, 20000, 1.5, 52000, 1.2, 60, 1.1, 'unverified'],
            [13111, 'lf_chip_mass_production', 55000, 50000, 30000, 1.5, 50000, 1.3, 70, 1.05, 'live'],
            [13112, 'lf_nano_repair_bots', 250000, 125000, 125000, 1.4, 95000, 1.4, 100, 1.05, 'unverified'],
            [14101, 'lf_sanctuary', 4, 3, 0, 1.21, 40, 1.22, 0, 1.0, 'unverified'],
            [14102, 'lf_antimatter_condenser', 6, 3, 0, 1.2, 40, 1.22, 9, 1.02, 'unverified'],
            [14103, 'lf_vortex_chamber', 20000, 20000, 30000, 1.3, 16000, 1.25, 10, 1.08, 'unverified'],
            [14104, 'lf_halls_of_realisation', 7500, 5000, 800, 1.8, 16000, 1.7, 15, 1.3, 'unverified'],
            [14105, 'lf_forum_of_transcendence', 60000, 30000, 50000, 1.8, 64000, 1.8, 30, 1.3, 'unverified'],
            [14106, 'lf_antimatter_convector', 8500, 5000, 3000, 1.25, 2000, 1.35, 0, 1.0, 'unverified'],
            [14107, 'lf_cloning_laboratory', 15000, 15000, 5000, 1.2, 12000, 1.20, 0, 1.0, 'unverified'],
            [14108, 'lf_chrysalis_accelerator', 75000, 25000, 30000, 1.05, 16000, 1.18, 30, 1.03, 'unverified'],
            [14109, 'lf_bio_modifier', 87500, 25000, 30000, 1.2, 40000, 1.2, 40, 1.02, 'unverified'],
            [14110, 'lf_psionic_modulator', 150000, 30000, 30000, 1.5, 52000, 1.8, 140, 1.05, 'unverified'],
            [14111, 'lf_ship_manufacturing_hall', 75000, 50000, 55000, 1.2, 90000, 1.3, 90, 1.04, 'unverified'],
            [14112, 'lf_supra_refractor', 500000, 250000, 250000, 1.4, 95000, 1.3, 100, 1.05, 'unverified'],
    ];

    /**
     * Energy needed to build (not consumed) of the four food buildings: [base, factor] (ogame-go, unverified).
     *
     * @var array<int, array{int, float}>
     */
    private const BUILD_ENERGY = [
        11102 => [8, 1.021],
        12102 => [10, 1.03],
        13102 => [8, 1.02],
        14102 => [9, 1.02],
    ];

    /**
     * Building requirements (lifeform building id => level) from ogame-go. Unverified, not enforced.
     *
     * @var array<int, array<int, int>>
     */
    private const REQUIREMENTS = [
            11103 => [11101 => 21, 11102 => 22],
            11104 => [11101 => 41],
            11105 => [11101 => 41, 11104 => 1, 11108 => 1, 11109 => 5],
            11106 => [11101 => 21, 11102 => 22, 11103 => 5],
            11107 => [11101 => 21, 11102 => 22, 11103 => 5, 11106 => 3],
            11108 => [11101 => 41, 11104 => 1],
            11109 => [11101 => 41, 11104 => 1, 11108 => 1],
            11110 => [11101 => 41, 11104 => 1, 11108 => 2],
            11111 => [11101 => 41, 11104 => 1, 11108 => 1, 11109 => 6, 11105 => 1],
            12103 => [12101 => 21, 12102 => 22],
            12104 => [12101 => 41],
            12105 => [12101 => 41, 12104 => 1, 12108 => 1, 12109 => 5],
            12106 => [12101 => 21, 12102 => 22, 12103 => 5],
            12107 => [12101 => 21, 12102 => 22, 12103 => 5, 12106 => 3],
            12108 => [12101 => 41, 12104 => 1],
            12109 => [12101 => 41, 12104 => 1, 12108 => 1],
            12110 => [12101 => 41, 12104 => 1, 12108 => 2],
            12111 => [12101 => 41, 12104 => 1, 12108 => 1, 12109 => 6, 12105 => 1],
            12112 => [12101 => 41, 12102 => 22, 12104 => 1, 12108 => 5, 12109 => 6, 12105 => 5, 12103 => 5, 12106 => 3, 12107 => 4, 12111 => 5],
            13103 => [13101 => 17, 13102 => 20],
            13104 => [13101 => 41],
            13105 => [13101 => 41, 13104 => 1, 13108 => 1, 13109 => 5],
            13106 => [13101 => 17, 13102 => 20, 13103 => 5],
            13107 => [13101 => 17, 13102 => 20, 13103 => 5, 13106 => 3],
            13108 => [13101 => 41, 13104 => 1],
            13109 => [13101 => 41, 13104 => 1, 13108 => 1],
            13110 => [13101 => 41, 13104 => 1, 13108 => 2],
            13111 => [13101 => 41, 13104 => 1, 13108 => 1, 13109 => 6, 13105 => 1],
            13112 => [13101 => 41, 13102 => 20, 13108 => 5, 13103 => 5, 13107 => 4, 13109 => 6, 13105 => 5, 13111 => 11],
            14103 => [14101 => 20, 14102 => 21],
            14104 => [14101 => 42],
            14105 => [14101 => 42, 14104 => 1, 14108 => 1, 14109 => 5],
            14106 => [14101 => 20, 14102 => 21, 14103 => 5],
            14107 => [14101 => 20, 14102 => 21, 14103 => 5, 14106 => 3],
            14108 => [14101 => 42, 14104 => 1],
            14109 => [14101 => 42, 14104 => 1, 14108 => 1],
            14110 => [14101 => 42, 14104 => 1, 14108 => 2],
            14111 => [14101 => 42, 14104 => 1, 14108 => 1, 14109 => 6, 14105 => 1],
            14112 => [14101 => 42, 14102 => 21, 14103 => 5, 14106 => 3, 14107 => 4, 14104 => 1, 14108 => 5, 14109 => 6, 14105 => 5, 14111 => 5],
    ];

    /**
     * Returns all lifeform building objects.
     *
     * @return array<LifeformBuildingObject>
     */
    public static function get(): array
    {
        $effects = self::effects();
        $objects = [];
        foreach (self::DATA as [$id, $machineName, $metal, $crystal, $deuterium, $factor, $timeBase, $timeFactor, $energyBase, $energyFactor, $energyConfidence]) {
            $object = new LifeformBuildingObject();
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
            $object->energyUseBase = $energyBase;
            $object->energyUseFactor = $energyFactor ?? 1;
            $object->energyUseConfidence = $energyConfidence;
            if (isset(self::BUILD_ENERGY[$id])) {
                [$object->buildEnergyBase, $object->buildEnergyFactor] = self::BUILD_ENERGY[$id];
            }
            $object->lifeformRequirements = self::REQUIREMENTS[$id] ?? [];
            $object->effects = $effects[$id] ?? [];
            $object->assets = new GameObjectAssets();
            $object->assets->imgMicro = '';
            $object->assets->imgSmall = '';
            $objects[] = $object;
        }

        return $objects;
    }

    /**
     * Effects per building id. Values per level as fractions; confidence labels as in docs/live-parity.md.
     * Buildings act on their own planet only. Buildings not listed have no known economic effect.
     *
     * @return array<int, array<LifeformEffect>>
     */
    private static function effects(): array
    {
        $rocktalBuildings = range(12101, 12112);
        $kaeleshResearch = range(14201, 14218);

        return [
            // Humans
            11103 => self::researchBuildingEffects(),
            11106 => [new LifeformEffect(E::MetalProduction, 0.015, 'live')], // High Energy Smelting
            11108 => [ // Fusion-Powered Production
                new LifeformEffect(E::CrystalProduction, 0.015, 'live'),
                new LifeformEffect(E::DeuteriumProduction, 0.01, 'live'),
            ],
            11111 => [new LifeformEffect(E::TechBoost, 0.005, '3rd-party')], // Metropolis
            11112 => [new LifeformEffect(E::PopulationProtection, 0.015, 'community', [], 0.8)], // Planetary Shield: 1.5% per level, at most 80%

            // Rock'tal
            12103 => self::researchBuildingEffects(),
            12106 => [new LifeformEffect(E::MetalProduction, 0.02, 'live')], // Magma Forge
            12107 => [ // Disruption Chamber
                new LifeformEffect(E::EnergyProduction, 0.015, 'live'),
                new LifeformEffect(E::EnergyConsumptionReduction, 0.005, 'live'),
            ],
            12108 => [ // Megalith: Rock'tal buildings of its planet
                new LifeformEffect(E::CostReduction, 0.01, '3rd-party', $rocktalBuildings),
                new LifeformEffect(E::BuildTimeReduction, 0.01, 'serverData', $rocktalBuildings, 0.5),
            ],
            12109 => [new LifeformEffect(E::CrystalProduction, 0.02, 'live')], // Crystal Refinery
            12110 => [new LifeformEffect(E::DeuteriumProduction, 0.02, 'live')], // Deuterium Synthesiser
            12111 => [new LifeformEffect(E::CostReduction, 0.005, '3rd-party', [1, 2, 3])], // Mineral Research Centre: the three mines
            12112 => [new LifeformEffect(E::DebrisToDefender, 0.006, 'sim')], // Advanced Recycling Plant (no cap known)

            // Mechas
            13103 => self::researchBuildingEffects(),
            13106 => [new LifeformEffect(E::ShipBuildTimeReduction, 0.02, 'serverData', [], 0.99)], // Automatised Assembly Centre
            13107 => [ // High-Performance Transformer
                new LifeformEffect(E::EnergyProduction, 0.01, 'live'),
                new LifeformEffect(E::TechBoost, 0.003, '3rd-party'),
            ],
            // High-Performance Synthesiser: deuterium bonus not known (a player wiki says 2% per level).
            13110 => [new LifeformEffect(E::DeuteriumProduction, null, 'unverified')],
            // Chip Mass Production: 0.4% per level (3rd-party); another source says 0.3%.
            13111 => [new LifeformEffect(E::TechBoost, 0.004, '3rd-party')],
            13112 => [new LifeformEffect(E::WreckFieldRepair, 0.013, 'community')], // Nano Repair Bots

            // Kaelesh
            14103 => self::researchBuildingEffects(),
            14107 => [new LifeformEffect(E::TechBoost, 0.0025, '3rd-party', $kaeleshResearch)], // Cloning Laboratory: Kaelesh research only
            14111 => [new LifeformEffect(E::ShipBuildTimeReduction, 0.015, 'serverData', [], 0.7)], // Ship Manufacturing Hall
        ];
    }

    /**
     * Effects of a species' research building (Research Centre, Rune Technologium, Robotics Research Centre,
     * Vortex Chamber) on lifeform research of its planet: time -2% per level (serverData, cap 99%) and cost
     * -0.25% per level from level 2 on (3rd-party).
     *
     * @return array<LifeformEffect>
     */
    private static function researchBuildingEffects(): array
    {
        return [
            new LifeformEffect(E::LifeformResearchTimeReduction, 0.02, 'serverData', [], 0.99),
            new LifeformEffect(E::LifeformResearchCostReduction, 0.0025, '3rd-party', [], 0.99, 2),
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
