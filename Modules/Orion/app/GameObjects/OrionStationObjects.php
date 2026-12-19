<?php

namespace Modules\Orion\GameObjects;

use Modules\Orion\GameConstants\OrionConstants;
use OGame\GameObjects\Models\Fields\GameObjectAssets;
use OGame\GameObjects\Models\Fields\GameObjectPrice;
use OGame\GameObjects\Models\Fields\GameObjectRequirement;
use OGame\GameObjects\Models\StationObject;
use OGame\Models\Enums\PlanetType;

/**
 * Orion's station objects: the Interstellar Anomaly Scanner (id 45) and the Control Centre buildings (ids 4001–4007).
 * Registered into the core station list (ObjectService::registerObjects() joining the core lists) while Orion is
 * enabled; their levels are core planet columns.
 */
class OrionStationObjects
{
    /**
     * The Interstellar Anomaly Scanner.
     *
     * @return array<StationObject>
     */
    public static function scanner(): array
    {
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

        return [$interstellarAnomalyScanner];
    }

    /**
     * The Control Centre buildings.
     *
     * @return array<StationObject>
     */
    public static function controlCentre(): array
    {
        $objects = [];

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

        $objects[] = $intergalacticRecoveryCentre;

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

        $objects[] = $lithiumElectrolysisLab;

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

        $objects[] = $metalRecyclingUnit;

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

        $objects[] = $crystalFinishingStation;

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

        $objects[] = $anomalyAnalysisCentre;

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

        $objects[] = $highPressureDeuteriumTanks;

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

        $objects[] = $catalyticConvertor;

        return $objects;
    }
}
