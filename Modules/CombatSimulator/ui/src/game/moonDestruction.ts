// Moon destruction (its own mission): after a won fight (attackers left, every defender destroyed) the surviving
// deathstars try to destroy the moon. Two independent rolls, in percent:
//   moon destroyed      (100 - sqrt(diameter)) * sqrt(deathstars left), at most 100
//   deathstars lost     sqrt(diameter) / 2 (all that are left)
// No attempt after a draw or a lost fight.

import type { ParsedResult } from './results'
import { costOf } from './units'
import { mul, type Res } from './resources'

/** The largest moon (20% moon chance): the worst case when its size is not known. */
export const MAX_MOON_DIAMETER = 8944

const clamp = (v: number) => Math.max(0, Math.min(100, v))
export const moonDestroyChance = (diameter: number, deathstars: number) => (deathstars > 0 ? clamp((100 - Math.sqrt(diameter)) * Math.sqrt(deathstars)) : 0)
export const deathstarLossChance = (diameter: number) => clamp(Math.sqrt(diameter) / 2)

/** Deathstars needed for at least `chance` percent to destroy a moon (null: impossible). */
export function deathstarsFor(diameter: number, chance: number): number | null {
  const per = 100 - Math.sqrt(diameter)
  if (per <= 0) return null
  let d = Math.max(1, Math.ceil((chance / per) ** 2))
  while (d > 1 && moonDestroyChance(diameter, d - 1) >= chance) d--
  while (moonDestroyChance(diameter, d) < chance - 1e-9) d++
  return d
}

export interface MoonDestruction {
  /** Share of runs (0-100) with an attempt: won with deathstars left. */
  attempt: number
  /** Over all runs, in percent. */
  destroyed: number
  lost: number
  /** Average deathstars left in an attempt. */
  deathstars: number
  /** Expected value of the deathstars lost (over all runs). */
  expectedLoss: Res
}

export function moonDestruction(r: ParsedResult, diameter: number): MoonDestruction {
  let attempts = 0
  let destroyed = 0
  let ds = 0
  for (const [k, n] of Object.entries(r.dsWins)) {
    const left = Number(k)
    if (left <= 0) continue
    attempts += n
    ds += left * n
    destroyed += n * moonDestroyChance(diameter, left)
  }
  const runs = Math.max(1, r.runs)
  const loss = deathstarLossChance(diameter)
  return {
    attempt: (100 * attempts) / runs,
    destroyed: destroyed / runs,
    lost: (attempts * loss) / runs,
    deathstars: attempts ? ds / attempts : 0,
    expectedLoss: mul(costOf(214, ds / runs), loss / 100),
  }
}
