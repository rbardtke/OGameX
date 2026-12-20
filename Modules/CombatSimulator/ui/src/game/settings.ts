// Universe (server) settings and simulator settings.

export interface ServerSettings {
  /** Language and universe number (the game's: see SimulatorDataService::serverSettings). */
  community: string
  number: number
  name: string
  /** Game version; empty when unknown. */
  version?: string
  lifeforms: number
  galaxies: number
  systems: number
  donutGalaxy: number
  donutSystem: number
  rapidFire: number
  speedFleetWar: number
  speedFleetPeaceful: number
  speedFleetHolding: number
  repairFactor: number
  globalDeuteriumSaveFactor: number
  probeCargo: number
  cargoHyperspaceTechMultiplier: number
  warriorBonusFasterCombatShips: number
  warriorBonusFasterRecyclers: number
  warriorBonusFuelConsumption: number
  warriorBonusRecyclerFuelConsumption: number
  warriorBonusRecyclerCargoCapacity: number
  combatDebrisFieldLimit: number
  minerBonusIncreasedCargoCapacityForTradingShips: number
  minerBonusFasterTradingShips: number
  debrisFactor: number
  debrisFactorDef: number
  deuteriumInDebris: number
  /** Highest moon chance in percent (1% per 100,000 debris up to it). */
  maxMoonChance: number
  fleetIgnoreEmptySystems: number
  fleetIgnoreInactiveSystems: number
  /** Wreckfield settings (used by the corrected rules). */
  wfEnabled: number
  wfMinimumRessLost: number
  wfMinimumLossPercentage: number
  wfBasicPercentageRepairable: number
}

export const DEFAULT_SERVER: ServerSettings = {
  community: '',
  number: 0,
  name: '',
  version: '',
  lifeforms: 1,
  galaxies: 9,
  systems: 499,
  donutGalaxy: 1,
  donutSystem: 1,
  rapidFire: 1,
  speedFleetWar: 1,
  speedFleetPeaceful: 1,
  speedFleetHolding: 1,
  repairFactor: 0.7,
  globalDeuteriumSaveFactor: 1,
  probeCargo: 0,
  cargoHyperspaceTechMultiplier: 5,
  warriorBonusFasterCombatShips: 1,
  warriorBonusFasterRecyclers: 1,
  warriorBonusFuelConsumption: 0.25,
  warriorBonusRecyclerFuelConsumption: 0,
  warriorBonusRecyclerCargoCapacity: 0.2,
  combatDebrisFieldLimit: 0.25,
  minerBonusIncreasedCargoCapacityForTradingShips: 0.25,
  minerBonusFasterTradingShips: 1,
  debrisFactor: 0.3,
  debrisFactorDef: 0,
  deuteriumInDebris: 0,
  maxMoonChance: 20,
  fleetIgnoreEmptySystems: 0,
  fleetIgnoreInactiveSystems: 0,
  wfEnabled: 1,
  wfMinimumRessLost: 150000,
  wfMinimumLossPercentage: 5,
  wfBasicPercentageRepairable: 45,
}

/** Settings that belong to the simulator, not the universe. */
export interface SimSettings {
  simulations: number
  /** Web workers; 0 = all logical cores. */
  workers: number
  /** Memory budget for all workers in GB; 0 = automatic. */
  memoryGb: number
  /**
   * Corrected rules instead of ogame-tools parity: mutual destruction is a draw, defense
   * losses after repair, average plunder over all runs, wreckfield thresholds from the
   * server, plunder subtracted from defender profit, Reaper harvest General-only.
   */
  corrected: boolean
  /** Native server workers next to the browser: auto (big fights only), always or off. */
  server: 'auto' | 'always' | 'off'
  /**
   * auto: fights up to AUTO_MAX_UNITS run until the win rate and averages are reliable;
   * fixed: always `simulations` runs.
   */
  runMode: 'auto' | 'fixed'
  /**
   * Fights from SCALE_FROM_UNITS: scaled down (a copy of about 3M units, checked with one
   * full-size run on the server) or always at full size.
   */
  bigFights: 'scaled' | 'full'
}

// Corrected rules by default: they are the game's (a draw on mutual destruction, every player's Reaper harvest, the
// universe's wreck field thresholds and Space Dock table).
export const DEFAULT_SIM_SETTINGS: SimSettings = { simulations: 50, workers: 0, memoryGb: 0, corrected: true, server: 'off', runMode: 'auto', bigFights: 'scaled' }
