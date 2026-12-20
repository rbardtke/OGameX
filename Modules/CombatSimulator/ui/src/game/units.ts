// Unit lookups on top of the generated data table.

import { res, type Res } from './resources'
import { UNITS, type UnitData } from './units.data'

export { UNITS }
export type { UnitData }

export const TECHS = [109, 110, 111, 115, 117, 118, 114] as const
export type TechId = (typeof TECHS)[number]

/** Combat ships and civil ships an attacker or ACS fleet may carry (no satellites/crawlers). */
export const FLEET_SHIPS = [204, 205, 206, 207, 215, 211, 213, 214, 218, 219, 202, 203, 208, 209, 210]
/** Units only the attacked planet (D1) can own. */
export const PLANET_ONLY = [212, 217, 401, 402, 403, 404, 405, 406, 407, 408, 502]
export const DEFENSES = [401, 402, 403, 404, 405, 406, 407, 408]
export const DOMES = [407, 408]
export const IPM_TARGETS = [...DEFENSES, 502]

export const unit = (id: number): UnitData => UNITS[id]

export const isShip = (id: number) => id >= 200 && id < 300
export const isDefense = (id: number) => id >= 400 && id < 500
export const isMissile = (id: number) => id >= 500
/** Units that take part in combat (everything except missiles). */
export const fights = (id: number) => id <= 500

export function costOf(id: number, n = 1): Res {
  const c = UNITS[id].cost
  return res(c.metal * n, c.crystal * n, c.deuterium * n)
}

/** Whether a unit may be placed in a fleet on the given side/slot. */
export function allowedIn(id: number, side: 'atk' | 'def', index: number): boolean {
  if (PLANET_ONLY.includes(id)) return side === 'def' && index === 0
  return id in UNITS && !isMissile(id)
}
