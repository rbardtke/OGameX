<?php

namespace OGame\GameObjects\Models\Enums;

/**
 * Kinds of effect a lifeform building or research has. Stored as data with each lifeform object
 * (see LifeformEffect); the hooks that apply them read these values.
 *
 * Scope: lifeform buildings act on their own planet only; lifeform research acts empire-wide, each planet's
 * level scaled by (1 + XP factor of the planet's species + tech boost of that planet).
 */
enum LifeformEffectType: string
{
    /** Mine production bonus (fraction of the mine production). */
    case MetalProduction = 'metal_production';
    case CrystalProduction = 'crystal_production';
    case DeuteriumProduction = 'deuterium_production';

    /** Energy production bonus (solar plant, fusion reactor, solar satellites). */
    case EnergyProduction = 'energy_production';

    /** Reduction of the planet's whole energy consumption. */
    case EnergyConsumptionReduction = 'energy_consumption_reduction';

    /** Cost reduction for the target objects (ids in LifeformEffect::$targets). */
    case CostReduction = 'cost_reduction';

    /** Build time reduction for the target buildings (ids in LifeformEffect::$targets). */
    case BuildTimeReduction = 'build_time_reduction';

    /** Research time reduction: all research, or only the target research ids. */
    case ResearchTimeReduction = 'research_time_reduction';

    /** Cost reduction of lifeform research on the planet. */
    case LifeformResearchCostReduction = 'lifeform_research_cost_reduction';

    /** Time reduction of lifeform research on the planet. */
    case LifeformResearchTimeReduction = 'lifeform_research_time_reduction';

    /** Ship build time reduction on the planet (no defence). */
    case ShipBuildTimeReduction = 'ship_build_time_reduction';

    /** Raises the effect of every lifeform research of the planet (or only of the target research ids). */
    case TechBoost = 'tech_boost';

    /** Ship stat bonuses for the target ship ids (fraction of the base value). */
    case ShipWeapon = 'ship_weapon';
    case ShipShield = 'ship_shield';
    case ShipArmour = 'ship_armour';
    case ShipSpeed = 'ship_speed';
    case ShipCargo = 'ship_cargo';

    /** Fuel consumption reduction for the target ship ids. */
    case ShipFuelReduction = 'ship_fuel_reduction';

    /** Expedition finds. */
    case ExpeditionResources = 'expedition_resources';
    case ExpeditionShips = 'expedition_ships';
    case ExpeditionDarkMatter = 'expedition_dark_matter';

    /** Flight speed of expedition fleets. */
    case ExpeditionFlightSpeed = 'expedition_flight_speed';

    /** Flight speed of lifeform exploration (discovery) flights. */
    case ExplorationFlightSpeed = 'exploration_flight_speed';

    /** Class enhancement: every bonus of the target character class (CharacterClass value in targets). */
    case ClassEnhancement = 'class_enhancement';

    /** Share of the debris field that goes to the defender. */
    case DebrisToDefender = 'debris_to_defender';

    /** Wreck field repair bonus. */
    case WreckFieldRepair = 'wreck_field_repair';

    /** Share of the population protected when the planet is attacked (Planetary Shield). */
    case PopulationProtection = 'population_protection';
}
