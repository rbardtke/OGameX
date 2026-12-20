// Universe (server) settings and simulator settings.

export interface ServerSettings {
  /** Community + number this snapshot came from, e.g. { community: 'en', number: 270 }. */
  community: string
  number: number
  name: string
  /** Game version from serverData (e.g. "13.0.1-r2hf"); empty when unknown. */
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

// Corrected rules by default: they are the game's (a draw on mutual destruction, the General's Reaper harvest, the
// universe's wreck field thresholds).
export const DEFAULT_SIM_SETTINGS: SimSettings = { simulations: 50, workers: 0, memoryGb: 0, corrected: true, server: 'off', runMode: 'auto', bigFights: 'scaled' }

/** From this many units a battle takes long enough that a server round-trip pays off. */
export const SERVER_AUTO_UNITS = 500_000

/**
 * The "native server workers" setting, also in its own storage key: the userscript copies it
 * from there, so quick info inside OGame (partitioned storage) follows it too.
 */
export const SERVER_MODE_KEY = 'ogamex.combatsimulator.serverWorkers'

/** A server mode from somewhere untrusted (a message, storage); anything else is auto. */
export function serverMode(v: unknown): SimSettings['server'] {
  return v === 'always' || v === 'off' ? v : 'auto'
}

/** Server threads for a battle of `units` units: none when off, over the limit, or small on auto. */
export function serverThreads(mode: SimSettings['server'], info: { threads: number; maxUnits: number } | null, units: number): number {
  if (!info || mode === 'off' || units > info.maxUnits) return 0
  if (mode === 'auto' && units < SERVER_AUTO_UNITS) return 0
  return info.threads
}

/** The numeric server settings. */
export type ServerNumber = Exclude<keyof ServerSettings, 'community' | 'name' | 'version'>

/**
 * A server setting from serverData or a prefill link: a finite number within [min, max], or
 * undefined when it is missing or not a number ("0,3" is left alone, so the universe's value
 * stays).
 */
export function serverSetting(v: unknown, min = 0, max = Infinity): number | undefined {
  if (v === '' || v === undefined || v === null) return undefined
  const n = Number(v)
  return Number.isFinite(n) ? Math.min(max, Math.max(min, n)) : undefined
}

/** Map a flattened serverData.xml object onto server settings. Unknown keys are ignored. */
export function serverFromData(data: Record<string, number | string>, community: string, number: number): ServerSettings {
  const s: ServerSettings = { ...DEFAULT_SERVER, community, number, name: String(data.name ?? ''), version: String(data.version ?? '') }
  for (const key of Object.keys(DEFAULT_SERVER) as (keyof ServerSettings)[]) {
    if (key === 'community' || key === 'number' || key === 'name' || key === 'version') continue
    const v = serverSetting(data[key])
    if (v !== undefined) (s[key] as number) = v
  }
  // Old servers only have a single fleet speed.
  const legacy = serverSetting(data.speedFleet)
  if (legacy !== undefined && data.speedFleetWar === undefined) {
    s.speedFleetWar = s.speedFleetPeaceful = s.speedFleetHolding = legacy
  }
  // Lifeform universes carry a <lifeformSettings> block; classic universes don't.
  s.lifeforms = 'lifeformSettings' in data ? 1 : 0
  return s
}
