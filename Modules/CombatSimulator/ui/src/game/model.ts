// Simulation state: players, fleets, waves.

import { res, type Res } from './resources'
import type { ServerSettings, SimSettings } from './settings'
import { DEFAULT_SERVER, DEFAULT_SIM_SETTINGS } from './settings'
import type { TechId } from './units'
import type { WaveResults } from './results'
import type { AnomalyWaves } from './anomaly'
import type { HonourChoice } from './honour'

export const PlayerClass = { None: 0, Collector: 1, General: 2, Discoverer: 3 } as const
export type PlayerClass = (typeof PlayerClass)[keyof typeof PlayerClass]

export const AllianceClass = { None: 0, Warriors: 1, Traders: 2, Researchers: 3 } as const
export type AllianceClass = (typeof AllianceClass)[keyof typeof AllianceClass]

/** Lifeform bonuses of one unit type, in percent. `fuel` is a reduction. */
export interface UnitBonus {
  weapon?: number
  shield?: number
  armour?: number
  speed?: number
  cargo?: number
  fuel?: number
}

export interface Player {
  playerClass: PlayerClass
  allianceClass: AllianceClass
  /** Research levels as the player has researched them (class bonus levels are added on top). */
  techs: Record<TechId, number>
  /** Lifeform per-unit bonuses in percent. */
  bonuses: Record<number, UnitBonus>
  /** Lifeform character class booster in percent, per class (1 Collector, 2 General, 3 Discoverer). */
  classBooster: Record<1 | 2 | 3, number>
  engineer: boolean
  spaceDock: number
  nanoRepairBots: number
  /**
   * Lifeform wreckfield bonus in percent (API `spaceDockExtender` × 100). Multiplies the
   * repairable share like Nano Repair Bots; when set it replaces the NRB level.
   */
  spaceDockBonus?: number
  advancedRecyclingPlant: number
}

export interface Coords {
  galaxy: number
  system: number
  position: number
  /** Empty / inactive systems on the way (only used when the server skips them). */
  emptySystems: number
  inactiveSystems: number
}

export interface Fleet {
  /** Stable id for UI keys. */
  id: string
  player: Player
  origin: Coords
  ships: Record<number, number>
  /** Fleet speed in percent (10..100, 5% steps for Generals). */
  speed: number
  recyclers: number
  recyclersOrigin: Coords
  recyclersSpeed: number
  /** Ships as last imported, for the per-row "restore" button. */
  shadow: Record<number, number>
  /** Label of the last import (never the raw sr- key). */
  importLabel: string
  /** Player name (fleets with the same name belong to one player, e.g. in an ACS). */
  owner?: string
  /** Group of a split fleet ("heavy", "light"), set by the send order. */
  group?: string
}

export interface Wave {
  attackers: Fleet[]
  defenders: Fleet[]
  /** Resources on the attacked planet (D1). */
  resources: Res
  /** Plunder percentage. */
  plunder: number
  /** Costs of an applied IPM strike. */
  ipmAtk: Res
  ipmDef: Res
  /** Fleet escape: the defender uses it (escape on, active, under 500k points, not honourable); 3:1 with an Admiral. */
  escape?: { on: boolean; admiral: boolean }
  /** The target is a moon or its planet has one: no moon chance (BattleEngine::simulateBattle). */
  moonExists?: boolean
  /** Moon diameter in km, for the moon destruction chance (display only). */
  moonDiameter?: number
  /** How the fight counts for honour, per side (display only; honour.ts). */
  honour?: Partial<HonourChoice>
  /** An Orion anomaly wave: the attackers are the NPC wave; their losses leave no debris. */
  anomaly?: AnomalyWaves
  results: WaveResults | null
  /** A result tab; `full` is the full-size check of a scaled big fight. */
  selected: ResultKey | 'full'
}

export type ResultKey = 'average' | 'bestAtk' | 'worstAtk' | 'bestDef' | 'worstDef' | 'moreDebris'
export const RESULT_KEYS: ResultKey[] = ['average', 'bestAtk', 'worstAtk', 'bestDef', 'worstDef', 'moreDebris']

export interface SimState {
  version: 1
  server: ServerSettings
  settings: SimSettings
  waves: Wave[]
  activeWave: number
}

let seq = 0
export const newId = () => `${Date.now().toString(36)}${(seq++).toString(36)}`

export const emptyCoords = (): Coords => ({ galaxy: 0, system: 0, position: 0, emptySystems: 0, inactiveSystems: 0 })

export function newPlayer(): Player {
  return {
    playerClass: PlayerClass.None,
    allianceClass: AllianceClass.None,
    techs: { 109: 0, 110: 0, 111: 0, 114: 0, 115: 0, 117: 0, 118: 0 },
    bonuses: {},
    classBooster: { 1: 0, 2: 0, 3: 0 },
    engineer: false,
    spaceDock: 0,
    nanoRepairBots: 0,
    spaceDockBonus: 0,
    advancedRecyclingPlant: 0,
  }
}

/** Deep copy (players may be reactive proxies, which structuredClone rejects). */
export function clonePlayer(p: Player): Player {
  return JSON.parse(JSON.stringify(p))
}

export function newFleet(player = newPlayer()): Fleet {
  return {
    id: newId(),
    player,
    origin: emptyCoords(),
    ships: {},
    speed: 100,
    recyclers: 0,
    recyclersOrigin: emptyCoords(),
    recyclersSpeed: 100,
    shadow: {},
    importLabel: '',
    owner: '',
  }
}

/** New fleet for a side: copies class, alliance, techs and LF bonuses from the previous one. */
export function newFleetAfter(previous: Fleet | undefined): Fleet {
  if (!previous) return newFleet()
  const p = clonePlayer(previous.player)
  p.engineer = false
  p.spaceDock = 0
  p.nanoRepairBots = 0
  p.spaceDockBonus = 0
  p.advancedRecyclingPlant = 0
  return newFleet(p)
}

export function newWave(): Wave {
  return {
    attackers: [newFleet()],
    defenders: [newFleet()],
    resources: res(),
    plunder: 50,
    ipmAtk: res(),
    ipmDef: res(),
    results: null,
    selected: 'average',
  }
}

export function newSimState(): SimState {
  return {
    version: 1,
    server: { ...DEFAULT_SERVER },
    settings: { ...DEFAULT_SIM_SETTINGS },
    waves: [newWave()],
    activeWave: 0,
  }
}

export const coordsString = (c: Coords) => (c.galaxy && c.system && c.position ? `${c.galaxy}:${c.system}:${c.position}` : '')

export function parseCoords(s: string): Pick<Coords, 'galaxy' | 'system' | 'position'> | null {
  const m = /^\s*\[?(\d+):(\d+):(\d+)\]?\s*$/.exec(s)
  return m ? { galaxy: +m[1], system: +m[2], position: +m[3] } : null
}
