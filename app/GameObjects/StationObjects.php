<?php

namespace OGame\GameObjects;

use OGame\GameConstants\OrionConstants;
use OGame\GameObjects\Models\Fields\GameObjectAssets;
use OGame\GameObjects\Models\Fields\GameObjectPrice;
use OGame\GameObjects\Models\Fields\GameObjectRequirement;
use OGame\GameObjects\Models\StationObject;
use OGame\Models\Enums\PlanetType;

class StationObjects
{
    /**
     * Per-level factor of the Space Dock's energy cost. Confidence: unverified (the live value is open;
     * resources use factor 5 per the wiki).
     */
    public const SPACE_DOCK_ENERGY_FACTOR = 2;

    /**
     * Returns all station (facilities) objects.
     *
     * @return array<StationObject>
     */
    public static function get(): array
    {
        $buildingObjectsNew = [];

        // --- Robotics Factory ---
        $roboticsFactory = new StationObject();
        $roboticsFactory->id = 14;
        $roboticsFactory->title = __('t_resources.robot_factory.title');
        $roboticsFactory->machine_name = 'robot_factory';
        $roboticsFactory->class_name = 'roboticsFactory';
        $roboticsFactory->description = __('t_resources.robot_factory.description');
        $roboticsFactory->description_long = __('t_resources.robot_factory.description_long');
        $roboticsFactory->price = new GameObjectPrice(400, 120, 200, 0, 2);
        $roboticsFactory->assets = new GameObjectAssets();
        $roboticsFactory->assets->imgMicro = 'robot_factory_micro.jpg';
        $roboticsFactory->assets->imgSmall = 'robot_factory_small.jpg';

        $buildingObjectsNew[] = $roboticsFactory;

        // --- Shipyard ---
        $shipyard = new StationObject();
        $shipyard->id = 21;
        $shipyard->title = __('t_resources.shipyard.title');
        $shipyard->machine_name = 'shipyard';
        $shipyard->class_name = 'shipyard';
        $shipyard->description = __('t_resources.shipyard.description');
        $shipyard->description_long = __('t_resources.shipyard.description_long');
        $shipyard->requirements = [
            new GameObjectRequirement('robot_factory', 2),
        ];
        $shipyard->price = new GameObjectPrice(400, 200, 100, 0, 2);
        $shipyard->assets = new GameObjectAssets();
        $shipyard->assets->imgMicro = 'shipyard_micro.jpg';
        $shipyard->assets->imgSmall = 'shipyard_small.jpg';

        $buildingObjectsNew[] = $shipyard;

        // --- Research Lab ---
        $researchLab = new StationObject();
        $researchLab->id = 31;
        $researchLab->title = __('t_resources.research_lab.title');
        $researchLab->machine_name = 'research_lab';
        $researchLab->class_name = 'researchLaboratory';
        $researchLab->description = __('t_resources.research_lab.description');
        $researchLab->description_long = __('t_resources.research_lab.description_long');
        $researchLab->price = new GameObjectPrice(200, 400, 200, 0, 2);
        $researchLab->valid_planet_types = [PlanetType::Planet];
        $researchLab->assets = new GameObjectAssets();
        $researchLab->assets->imgMicro = 'research_lab_micro.jpg';
        $researchLab->assets->imgSmall = 'research_lab_small.jpg';

        $buildingObjectsNew[] = $researchLab;

        // --- Alliance Depot ---
        $allianceDepot = new StationObject();
        $allianceDepot->id = 34;
        $allianceDepot->title = __('t_resources.alliance_depot.title');
        $allianceDepot->machine_name = 'alliance_depot';
        $allianceDepot->class_name = 'allianceDepot';
        $allianceDepot->description = __('t_resources.alliance_depot.description');
        $allianceDepot->description_long = __('t_resources.alliance_depot.description_long');
        $allianceDepot->price = new GameObjectPrice(20000, 40000, 0, 0, 2);
        $allianceDepot->valid_planet_types = [PlanetType::Planet];
        $allianceDepot->assets = new GameObjectAssets();
        $allianceDepot->assets->imgMicro = 'alliance_depot_micro.jpg';
        $allianceDepot->assets->imgSmall = 'alliance_depot_small.jpg';

        $buildingObjectsNew[] = $allianceDepot;

        // --- Missile Silo ---
        $missileSilo = new StationObject();
        $missileSilo->id = 44;
        $missileSilo->title = __('t_resources.missile_silo.title');
        $missileSilo->machine_name = 'missile_silo';
        $missileSilo->class_name = 'missileSilo';
        $missileSilo->description = __('t_resources.missile_silo.description');
        $missileSilo->description_long = __('t_resources.missile_silo.description_long');
        $missileSilo->requirements = [
            new GameObjectRequirement('shipyard', 1)
        ];
        $missileSilo->price = new GameObjectPrice(20000, 20000, 1000, 0, 2);
        $missileSilo->assets = new GameObjectAssets();
        $missileSilo->assets->imgMicro = 'missile_silo_micro.jpg';
        $missileSilo->assets->imgSmall = 'missile_silo_small.jpg';

        $buildingObjectsNew[] = $missileSilo;

        // --- Nanite Factory ---
        $naniteFactory = new StationObject();
        $naniteFactory->id = 15;
        $naniteFactory->title = __('t_resources.nano_factory.title');
        $naniteFactory->machine_name = 'nano_factory';
        $naniteFactory->class_name = 'naniteFactory';
        $naniteFactory->description = __('t_resources.nano_factory.description');
        $naniteFactory->description_long = __('t_resources.nano_factory.description_long');
        $naniteFactory->requirements = [
            new GameObjectRequirement('computer_technology', 10),
            new GameObjectRequirement('robot_factory', 10),
        ];
        $naniteFactory->price = new GameObjectPrice(1000000, 500000, 100000, 0, 2);
        $naniteFactory->valid_planet_types = [PlanetType::Planet];
        $naniteFactory->assets = new GameObjectAssets();
        $naniteFactory->assets->imgMicro = 'nanite_factory_micro.jpg';
        $naniteFactory->assets->imgSmall = 'nanite_factory_small.jpg';

        $buildingObjectsNew[] = $naniteFactory;

        // --- Terraformer ---
        $terraformer = new StationObject();
        $terraformer->id = 33;
        $terraformer->title = __('t_resources.terraformer.title');
        $terraformer->machine_name = 'terraformer';
        $terraformer->class_name = 'terraformer';
        $terraformer->description = __('t_resources.terraformer.description');
        $terraformer->description_long = __('t_resources.terraformer.description_long');
        $terraformer->requirements = [
            new GameObjectRequirement('nano_factory', 1),
            new GameObjectRequirement('energy_technology', 12),
        ];
        $terraformer->price = new GameObjectPrice(0, 50000, 100000, 1000, 2);
        $terraformer->valid_planet_types = [PlanetType::Planet];
        $terraformer->assets = new GameObjectAssets();
        $terraformer->assets->imgMicro = 'terraformer_micro.jpg';
        $terraformer->assets->imgSmall = 'terraformer_small.jpg';

        $buildingObjectsNew[] = $terraformer;

        // --- Space Dock ---
        $spaceDock = new StationObject();
        $spaceDock->id = 36;
        $spaceDock->title = __('t_resources.space_dock.title');
        $spaceDock->machine_name = 'space_dock';
        $spaceDock->class_name = 'repairDock';
        $spaceDock->description = __('t_resources.space_dock.description');
        $spaceDock->description_long = __('t_resources.space_dock.description_long');
        $spaceDock->requirements = [
            new GameObjectRequirement('shipyard', 2),
        ];
        // Resource cost factor 5 (confidence: wiki). The energy cost factor is not verified against
        // live OGame and stays at 2 until it is.
        $spaceDock->price = new GameObjectPrice(200, 0, 50, 50, 5, false, self::SPACE_DOCK_ENERGY_FACTOR);
        $spaceDock->consumesPlanetField = false; // Space Dock floats in orbit and doesn't consume a field
        $spaceDock->valid_planet_types = [PlanetType::Planet];
        $spaceDock->assets = new GameObjectAssets();
        $spaceDock->assets->imgMicro = 'space_dock_micro.jpg';
        $spaceDock->assets->imgSmall = 'space_dock_small.jpg';

        $buildingObjectsNew[] = $spaceDock;

        // --- Interstellar Anomaly Scanner (Orion) ---
        // Only available when Orion is enabled in the universe (see ObjectService::objectOrionConditionsMet).
        $interstellarAnomalyScanner = new StationObject();
        $interstellarAnomalyScanner->id = 45;
        $interstellarAnomalyScanner->title = __('t_resources.interstellar_anomaly_scanner.title');
        $interstellarAnomalyScanner->machine_name = OrionConstants::IAS_MACHINE_NAME;
        $interstellarAnomalyScanner->class_name = 'interstellarAnomalyScanner';
        $interstellarAnomalyScanner->description = __('t_resources.interstellar_anomaly_scanner.description');
        $interstellarAnomalyScanner->description_long = __('t_resources.interstellar_anomaly_scanner.description_long');
        // Requirements: players (board posts), not read from the game.
        $interstellarAnomalyScanner->requirements = [
            new GameObjectRequirement('astrophysics', 5),
            new GameObjectRequirement('shipyard', 5),
            new GameObjectRequirement('combustion_drive', 1),
        ];
        // Cost floor((90, 45, 15) × 1.5^(level − 1)): live, exact at levels 11 and 28.
        $interstellarAnomalyScanner->price = new GameObjectPrice(90, 45, 15, 0, 1.5);
        $interstellarAnomalyScanner->valid_planet_types = [PlanetType::Planet];
        $interstellarAnomalyScanner->assets = new GameObjectAssets();
        $interstellarAnomalyScanner->assets->imgMicro = 'interstellar_anomaly_scanner_micro.jpg';
        $interstellarAnomalyScanner->assets->imgSmall = 'interstellar_anomaly_scanner_small.jpg';

        $buildingObjectsNew[] = $interstellarAnomalyScanner;

        // --- Control Centre (Orion, ids 4001–4007) ---
        // No fields, 1 s build time (PlanetService::getBuildingConstructionTime) and unlocked by completing
        // an anomaly mission of level 50, 100, … 350 (ObjectService::objectOrionConditionsMet). Live.
        // Costs floor(base × 1.5^(level − 1)): third-party tool, matching the live highscore.
        // Planets only: whether moons can build them is not known (assumed).
        $intergalacticRecoveryCentre = new StationObject();
        $intergalacticRecoveryCentre->id = 4001;
        $intergalacticRecoveryCentre->title = __('t_resources.intergalactic_recovery_centre.title');
        $intergalacticRecoveryCentre->machine_name = 'intergalactic_recovery_centre';
        $intergalacticRecoveryCentre->class_name = 'intergalacticRecoveryCentre';
        $intergalacticRecoveryCentre->description = __('t_resources.intergalactic_recovery_centre.description');
        $intergalacticRecoveryCentre->description_long = __('t_resources.intergalactic_recovery_centre.description_long');
        $intergalacticRecoveryCentre->price = new GameObjectPrice(75000, 52500, 22500, 0, 1.5);
        $intergalacticRecoveryCentre->consumesPlanetField = false;
        $intergalacticRecoveryCentre->valid_planet_types = [PlanetType::Planet];
        $intergalacticRecoveryCentre->assets = new GameObjectAssets();
        $intergalacticRecoveryCentre->assets->imgMicro = 'intergalactic_recovery_centre_micro.jpg';
        $intergalacticRecoveryCentre->assets->imgSmall = 'intergalactic_recovery_centre_small.jpg';

        $buildingObjectsNew[] = $intergalacticRecoveryCentre;

        $lithiumElectrolysisLab = new StationObject();
        $lithiumElectrolysisLab->id = 4002;
        $lithiumElectrolysisLab->title = __('t_resources.lithium_electrolysis_lab.title');
        $lithiumElectrolysisLab->machine_name = 'lithium_electrolysis_lab';
        $lithiumElectrolysisLab->class_name = 'lithiumElectrolysisLab';
        $lithiumElectrolysisLab->description = __('t_resources.lithium_electrolysis_lab.description');
        $lithiumElectrolysisLab->description_long = __('t_resources.lithium_electrolysis_lab.description_long');
        $lithiumElectrolysisLab->price = new GameObjectPrice(52500, 37500, 37500, 0, 1.5);
        $lithiumElectrolysisLab->consumesPlanetField = false;
        $lithiumElectrolysisLab->valid_planet_types = [PlanetType::Planet];
        $lithiumElectrolysisLab->assets = new GameObjectAssets();
        $lithiumElectrolysisLab->assets->imgMicro = 'lithium_electrolysis_lab_micro.jpg';
        $lithiumElectrolysisLab->assets->imgSmall = 'lithium_electrolysis_lab_small.jpg';

        $buildingObjectsNew[] = $lithiumElectrolysisLab;

        $metalRecyclingUnit = new StationObject();
        $metalRecyclingUnit->id = 4003;
        $metalRecyclingUnit->title = __('t_resources.metal_recycling_unit.title');
        $metalRecyclingUnit->machine_name = 'metal_recycling_unit';
        $metalRecyclingUnit->class_name = 'metalRecyclingUnit';
        $metalRecyclingUnit->description = __('t_resources.metal_recycling_unit.description');
        $metalRecyclingUnit->description_long = __('t_resources.metal_recycling_unit.description_long');
        $metalRecyclingUnit->price = new GameObjectPrice(112500, 37500, 18000, 0, 1.5);
        $metalRecyclingUnit->consumesPlanetField = false;
        $metalRecyclingUnit->valid_planet_types = [PlanetType::Planet];
        $metalRecyclingUnit->assets = new GameObjectAssets();
        $metalRecyclingUnit->assets->imgMicro = 'metal_recycling_unit_micro.jpg';
        $metalRecyclingUnit->assets->imgSmall = 'metal_recycling_unit_small.jpg';

        $buildingObjectsNew[] = $metalRecyclingUnit;

        $crystalFinishingStation = new StationObject();
        $crystalFinishingStation->id = 4004;
        $crystalFinishingStation->title = __('t_resources.crystal_finishing_station.title');
        $crystalFinishingStation->machine_name = 'crystal_finishing_station';
        $crystalFinishingStation->class_name = 'crystalFinishingStation';
        $crystalFinishingStation->description = __('t_resources.crystal_finishing_station.description');
        $crystalFinishingStation->description_long = __('t_resources.crystal_finishing_station.description_long');
        $crystalFinishingStation->price = new GameObjectPrice(37500, 67500, 27000, 0, 1.5);
        $crystalFinishingStation->consumesPlanetField = false;
        $crystalFinishingStation->valid_planet_types = [PlanetType::Planet];
        $crystalFinishingStation->assets = new GameObjectAssets();
        $crystalFinishingStation->assets->imgMicro = 'crystal_finishing_station_micro.jpg';
        $crystalFinishingStation->assets->imgSmall = 'crystal_finishing_station_small.jpg';

        $buildingObjectsNew[] = $crystalFinishingStation;

        $anomalyAnalysisCentre = new StationObject();
        $anomalyAnalysisCentre->id = 4005;
        $anomalyAnalysisCentre->title = __('t_resources.anomaly_analysis_centre.title');
        $anomalyAnalysisCentre->machine_name = 'anomaly_analysis_centre';
        $anomalyAnalysisCentre->class_name = 'anomalyAnalysisCentre';
        $anomalyAnalysisCentre->description = __('t_resources.anomaly_analysis_centre.description');
        $anomalyAnalysisCentre->description_long = __('t_resources.anomaly_analysis_centre.description_long');
        $anomalyAnalysisCentre->price = new GameObjectPrice(67500, 37500, 22500, 0, 1.5);
        $anomalyAnalysisCentre->consumesPlanetField = false;
        $anomalyAnalysisCentre->valid_planet_types = [PlanetType::Planet];
        $anomalyAnalysisCentre->assets = new GameObjectAssets();
        $anomalyAnalysisCentre->assets->imgMicro = 'anomaly_analysis_centre_micro.jpg';
        $anomalyAnalysisCentre->assets->imgSmall = 'anomaly_analysis_centre_small.jpg';

        $buildingObjectsNew[] = $anomalyAnalysisCentre;

        $highPressureDeuteriumTanks = new StationObject();
        $highPressureDeuteriumTanks->id = 4006;
        $highPressureDeuteriumTanks->title = __('t_resources.high_pressure_deuterium_tanks.title');
        $highPressureDeuteriumTanks->machine_name = 'high_pressure_deuterium_tanks';
        $highPressureDeuteriumTanks->class_name = 'highPressureDeuteriumTanks';
        $highPressureDeuteriumTanks->description = __('t_resources.high_pressure_deuterium_tanks.description');
        $highPressureDeuteriumTanks->description_long = __('t_resources.high_pressure_deuterium_tanks.description_long');
        $highPressureDeuteriumTanks->price = new GameObjectPrice(30000, 37500, 45000, 0, 1.5);
        $highPressureDeuteriumTanks->consumesPlanetField = false;
        $highPressureDeuteriumTanks->valid_planet_types = [PlanetType::Planet];
        $highPressureDeuteriumTanks->assets = new GameObjectAssets();
        $highPressureDeuteriumTanks->assets->imgMicro = 'high_pressure_deuterium_tanks_micro.jpg';
        $highPressureDeuteriumTanks->assets->imgSmall = 'high_pressure_deuterium_tanks_small.jpg';

        $buildingObjectsNew[] = $highPressureDeuteriumTanks;

        $catalyticConvertor = new StationObject();
        $catalyticConvertor->id = 4007;
        $catalyticConvertor->title = __('t_resources.catalytic_convertor.title');
        $catalyticConvertor->machine_name = 'catalytic_convertor';
        $catalyticConvertor->class_name = 'catalyticConvertor';
        $catalyticConvertor->description = __('t_resources.catalytic_convertor.description');
        $catalyticConvertor->description_long = __('t_resources.catalytic_convertor.description_long');
        $catalyticConvertor->price = new GameObjectPrice(127500, 112500, 52500, 0, 1.5);
        $catalyticConvertor->consumesPlanetField = false;
        $catalyticConvertor->valid_planet_types = [PlanetType::Planet];
        $catalyticConvertor->assets = new GameObjectAssets();
        $catalyticConvertor->assets->imgMicro = 'catalytic_convertor_micro.jpg';
        $catalyticConvertor->assets->imgSmall = 'catalytic_convertor_small.jpg';

        $buildingObjectsNew[] = $catalyticConvertor;

        // --- Lunar Base ---
        $lunarBase = new StationObject();
        $lunarBase->id = 41;
        $lunarBase->title = __('t_resources.lunar_base.title');
        $lunarBase->machine_name = 'lunar_base';
        $lunarBase->class_name = 'moonbase';
        $lunarBase->description = __('t_resources.lunar_base.description');
        $lunarBase->description_long = __('t_resources.lunar_base.description_long');
        $lunarBase->price = new GameObjectPrice(20000, 40000, 20000, 0, 2);
        $lunarBase->valid_planet_types = [PlanetType::Moon];
        $lunarBase->assets = new GameObjectAssets();
        $lunarBase->assets->imgMicro = 'lunar_base_micro.jpg';
        $lunarBase->assets->imgSmall = 'lunar_base_small.jpg';

        $buildingObjectsNew[] = $lunarBase;

        // --- Sensor Phalanx ---
        $sensorPhalanx = new StationObject();
        $sensorPhalanx->id = 42;
        $sensorPhalanx->title = __('t_resources.sensor_phalanx.title');
        $sensorPhalanx->machine_name = 'sensor_phalanx';
        $sensorPhalanx->class_name = 'sensorPhalanx';
        $sensorPhalanx->description = __('t_resources.sensor_phalanx.description');
        $sensorPhalanx->description_long = __('t_resources.sensor_phalanx.description_long');
        $sensorPhalanx->requirements = [
            new GameObjectRequirement('lunar_base', 1),
        ];
        $sensorPhalanx->price = new GameObjectPrice(20000, 40000, 20000, 0, 2);
        $sensorPhalanx->valid_planet_types = [PlanetType::Moon];
        $sensorPhalanx->assets = new GameObjectAssets();
        $sensorPhalanx->assets->imgMicro = 'sensor_phalanx_micro.jpg';
        $sensorPhalanx->assets->imgSmall = 'sensor_phalanx_small.jpg';

        $buildingObjectsNew[] = $sensorPhalanx;

        // --- Jump Gate ---
        $jumpGate = new StationObject();
        $jumpGate->id = 43;
        $jumpGate->title = __('t_resources.jump_gate.title');
        $jumpGate->machine_name = 'jump_gate';
        $jumpGate->class_name = 'jumpGate';
        $jumpGate->description = __('t_resources.jump_gate.description');
        $jumpGate->description_long = __('t_resources.jump_gate.description_long');
        $jumpGate->requirements = [
            new GameObjectRequirement('lunar_base', 1),
            new GameObjectRequirement('hyperspace_technology', level: 7),
        ];
        $jumpGate->price = new GameObjectPrice(2000000, 4000000, 2000000, 0, 2);
        $jumpGate->valid_planet_types = [PlanetType::Moon];
        $jumpGate->assets = new GameObjectAssets();
        $jumpGate->assets->imgMicro = 'jump_gate_micro.jpg';
        $jumpGate->assets->imgSmall = 'jump_gate_small.jpg';

        $buildingObjectsNew[] = $jumpGate;

        return $buildingObjectsNew;
    }
}
