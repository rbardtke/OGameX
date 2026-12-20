// Import formats: in-game API strings (v1 pipe, v2 JSON) and espionage reports (by their API key, see ogamex.ts).

import { newPlayer, parseCoords, type Fleet, type Player, type UnitBonus } from './model'
import type { Res } from './resources'
import { allowedIn, TECHS, type TechId } from './units'

export const SR_KEY = /^sr-([a-z]{2})-(\d+)-([a-f0-9]{40})$/i
const API_V1 = /\d{3};\d+\|/

/** 1e-5 rounding used when converting fractional bonuses to percent. */
const roundDecimal = (x: number) => Math.round(1e5 * (x + Number.EPSILON)) / 1e5
const isTech = (id: number): id is TechId => (TECHS as readonly number[]).includes(id)

export type ImportKind = 'v1' | 'v2' | 'sr'

export function detectImport(s: string): ImportKind | null {
  const t = s.trim()
  if (!t) return null
  if (API_V1.test(t)) return 'v1'
  if (SR_KEY.test(t)) return 'sr'
  if (t.startsWith('{')) return 'v2'
  return null
}

/** Imported fleet data, applied onto a reset fleet. */
export interface FleetImport {
  player: Player
  origin?: { galaxy: number; system: number; position: number }
  ships: Record<number, number>
}

function setShips(target: Record<number, number>, id: number, n: number, side: 'atk' | 'def', index: number) {
  if (n > 0 && allowedIn(id, side, index)) target[id] = Math.floor(n)
}

/** API v1: `coords;4:123:8|characterClassId;2|109;20|...|204;1000`. */
export function parseApiV1(s: string, side: 'atk' | 'def', index: number): FleetImport {
  const out: FleetImport = { player: newPlayer(), ships: {} }
  for (const entry of s.trim().split('|')) {
    const [key, value] = entry.split(';')
    if (value === undefined) continue
    if (key === 'coords') out.origin = parseCoords(value) ?? undefined
    else if (key === 'characterClassId') out.player.playerClass = Number(value) as Player['playerClass']
    else if (/^\d+$/.test(key)) {
      const id = Number(key)
      if (id > 100 && id < 200) {
        if (isTech(id)) out.player.techs[id] = Number(value) || 0
      } else setShips(out.ships, id, Number(value), side, index)
    }
  }
  return out
}

/** API v2 / espionage report `combatInformation` JSON. */
export interface CombatInformation {
  coords?: string
  characterClassId?: number
  allianceClassId?: number
  researches?: Record<string, number>
  ships?: Record<string, { amount: number; weapon?: number; shield?: number; armor?: number; cargo?: number; speed?: number; fuel?: number }>
  defenses?: Record<string, { amount: number; weapon?: number; shield?: number; armor?: number }>
  missiles?: Record<string, { amount: number }> | unknown[]
  bonuses?: { characterClassBooster?: Record<string, number>; spaceDockExtender?: number }
}

/** API fractions (0.061275) -> a unit's lifeform bonus in percent (6.1275); zeros are left out. */
export function bonusFrom(src: { weapon?: number; shield?: number; armor?: number; cargo?: number; speed?: number; fuel?: number }): UnitBonus | null {
  const b: UnitBonus = {}
  const set = (k: keyof UnitBonus, v: number | undefined) => {
    if (v) b[k] = roundDecimal(100 * v)
  }
  set('weapon', src.weapon)
  set('shield', src.shield)
  set('armour', src.armor)
  set('cargo', src.cargo)
  set('speed', src.speed)
  set('fuel', src.fuel)
  return Object.keys(b).length ? b : null
}

export function parseCombatInformation(ci: CombatInformation, side: 'atk' | 'def', index: number): FleetImport {
  const out: FleetImport = { player: newPlayer(), ships: {} }
  const p = out.player
  if (ci.coords) out.origin = parseCoords(ci.coords) ?? undefined
  p.playerClass = (ci.characterClassId ?? 0) as Player['playerClass']
  p.allianceClass = (ci.allianceClassId ?? 0) as Player['allianceClass']
  for (const [k, v] of Object.entries(ci.researches ?? {})) if (isTech(+k)) p.techs[+k as TechId] = Number(v) || 0
  for (const group of [ci.ships ?? {}, ci.defenses ?? {}]) {
    for (const [k, v] of Object.entries(group)) {
      const id = +k
      setShips(out.ships, id, v.amount, side, index)
      const b = bonusFrom(v)
      if (b) p.bonuses[id] = b
    }
  }
  if (ci.missiles && !Array.isArray(ci.missiles)) {
    const abm = (ci.missiles as Record<string, { amount: number }>)['502']
    if (abm) setShips(out.ships, 502, abm.amount, side, index)
  }
  for (const [k, v] of Object.entries(ci.bonuses?.characterClassBooster ?? {})) {
    if (k === '1' || k === '2' || k === '3') p.classBooster[k] = 100 * Number(v)
  }
  // Lifeform wreckfield bonus (Nano Repair Bots and friends), as a fraction.
  const sde = Number(ci.bonuses?.spaceDockExtender) || 0
  if (sde > 0) p.spaceDockBonus = roundDecimal(100 * sde)
  return out
}

export function parseApiV2(s: string, side: 'atk' | 'def', index: number): FleetImport {
  let data: CombatInformation
  try {
    data = JSON.parse(s)
  } catch {
    throw new Error('not valid API JSON')
  }
  return parseCombatInformation(data, side, index)
}

/** Everything an espionage report contributes to the simulation. */
export interface ReportImport {
  fleet: FleetImport
  resources: Res
  plunder: number
  community: string
  number: number
  label: string
  /** The spied player's name. */
  owner: string
  /** Report sections the spy could not see. */
  missing: string[]
  /** The report is of a moon. */
  moon?: boolean
}

/** Reset a fleet and apply imported data (ships, player, origin). */
export function applyFleetImport(f: Fleet, data: FleetImport, label: string) {
  f.player = data.player
  f.ships = { ...data.ships }
  f.shadow = { ...data.ships }
  f.recyclers = 0
  if (data.origin) {
    f.origin = { ...f.origin, ...data.origin }
    f.recyclersOrigin = { ...f.recyclersOrigin, ...data.origin }
  }
  f.importLabel = label
  f.group = undefined
}
