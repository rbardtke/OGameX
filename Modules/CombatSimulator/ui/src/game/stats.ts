// Unit stats from base values, techs, classes and lifeform bonuses.

import { AllianceClass, PlayerClass, type Player } from './model'
import type { ServerSettings } from './settings'
import { jsRound } from './resources'
import { UNITS, type UnitData } from './units'
import type { Drive } from './units.data'

export interface UnitStats {
  weapon: number
  shield: number
  /** Structural integrity. */
  armour: number
  /** Structural integrity / 10: the hit points the combat engine uses. */
  hull: number
  speed: number
  cargo: number
  fuel: number
}

const DRIVE_TECH: Record<Drive, 115 | 117 | 118> = { combustion: 115, impulse: 117, hyperspace: 118 }
const DRIVE_PERCENT: Record<Drive, number> = { combustion: 10, impulse: 20, hyperspace: 30 }

/**
 * Extra combat tech levels granted by classes: General +2 (scaled by the General class
 * booster), Warriors alliance +1. The game applies these on top of the researched levels.
 */
export function classCombatLevels(p: Player): number {
  let levels = 0
  if (p.playerClass === PlayerClass.General) levels += Math.floor(2 * (1 + (p.classBooster[2] || 0) / 100))
  if (p.allianceClass === AllianceClass.Warriors) levels += 1
  return levels
}

/** Combat tech level including class bonus levels. */
export function combatLevel(p: Player, tech: 109 | 110 | 111): number {
  return (p.techs[tech] || 0) + classCombatLevels(p)
}

/**
 * A combat value as the game computes it (ObjectPropertyService): base + floor(base x levels x 10% + base x lifeform
 * bonus), floored once with a small tolerance so an exact whole number is not floored to one below.
 */
function combatStat(p: Player, base: number, tech: 109 | 110 | 111, bonus: number | undefined): number {
  if (bonus) return base + Math.floor((base * combatLevel(p, tech) * 10) / 100 + (base * bonus) / 100 + 1e-6)
  return base + Math.floor((base * combatLevel(p, tech) * 10) / 100)
}

/** Base speed, fuel and drive after drive upgrades (Small Cargo, Recycler, Bomber). */
export function driveOf(u: UnitData, p: Player): { drive: Drive | null; speed: number; fuel: number } {
  let { drive, speed, fuel } = u
  for (const up of u.drive_upgrades) {
    if ((p.techs[up.tech as 117 | 118] || 0) >= up.min_level) ({ drive, speed, fuel } = up)
  }
  return { drive, speed, fuel }
}

const TRADING = [202, 203]
const GENERAL_SPEED_EXCLUDED = [214, 202, 203, 208, 210]

export function speedOf(id: number, p: Player, s: ServerSettings): number {
  const u = UNITS[id]
  if (!u.speed) return 0
  const { drive, speed: base } = driveOf(u, p)
  if (!drive) return 0
  const b = p.bonuses[id] ?? {}
  let extra = 0.01 * base * (p.techs[DRIVE_TECH[drive]] || 0) * DRIVE_PERCENT[drive]
  if (p.playerClass === PlayerClass.Collector && TRADING.includes(id)) extra += base * s.minerBonusFasterTradingShips * (1 + p.classBooster[1] / 100)
  if (p.allianceClass === AllianceClass.Traders && TRADING.includes(id)) extra += 0.1 * base
  if (p.playerClass === PlayerClass.General && !GENERAL_SPEED_EXCLUDED.includes(id)) extra += base * s.warriorBonusFasterCombatShips * (1 + p.classBooster[2] / 100)
  extra += base * (b.speed || 0) * 0.01
  return jsRound(base + extra)
}

export function cargoOf(id: number, p: Player, s: ServerSettings): number {
  const u = UNITS[id]
  if (id === 210 && !s.probeCargo) return 0
  if (!u.cargo) return 0
  const b = p.bonuses[id] ?? {}
  let extra = u.cargo * (p.techs[114] || 0) * s.cargoHyperspaceTechMultiplier * 0.01
  if (p.playerClass === PlayerClass.Collector && TRADING.includes(id)) extra += u.cargo * s.minerBonusIncreasedCargoCapacityForTradingShips * (1 + p.classBooster[1] / 100)
  if (p.playerClass === PlayerClass.General && (id === 209 || id === 219)) extra += u.cargo * s.warriorBonusRecyclerCargoCapacity * (1 + p.classBooster[2] / 100)
  extra += 0.01 * u.cargo * (b.cargo || 0)
  return Math.floor(u.cargo + extra)
}

export function fuelOf(id: number, p: Player, s: ServerSettings): number {
  const u = UNITS[id]
  if (!u.fuel) return 0
  if (id === 214 || id === 210) return 1
  const b = p.bonuses[id] ?? {}
  // The universe factor first, floored; then the cuts in percent (1 − 0.9 in binary lands just
  // under 0.1 and would floor a 45 to 44). The General's cut (raised by the class booster) and
  // the lifeform fuel bonus add up and stop at 90% together, as the game counts them.
  const base = Math.floor(driveOf(u, p).fuel * s.globalDeuteriumSaveFactor + 1e-9)
  let cut = b.fuel || 0
  if (p.playerClass === PlayerClass.General) cut += s.warriorBonusFuelConsumption * 100 * (1 + 0.01 * p.classBooster[2])
  const f = Math.floor((base * (100 - Math.min(cut, MAX_FUEL_CUT))) / 100)
  return f > 0 ? f : 1
}

/** The largest cut (percent) the class and lifeform fuel bonuses make together. */
export const MAX_FUEL_CUT = 90

export function statsOf(id: number, p: Player, s: ServerSettings): UnitStats {
  const u = UNITS[id]
  const b = p.bonuses[id] ?? {}
  const armour = combatStat(p, u.structural_integrity, 111, b.armour)
  return {
    weapon: combatStat(p, u.weapon, 109, b.weapon),
    shield: combatStat(p, u.shield, 110, b.shield),
    armour,
    // The game's engines fight with a tenth of the structural integrity, floored (RustBattleEngine).
    hull: Math.floor(armour / 10),
    speed: speedOf(id, p, s),
    cargo: cargoOf(id, p, s),
    fuel: fuelOf(id, p, s),
  }
}
