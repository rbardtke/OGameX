// Honour points of a fight (game-rules.md §"Honour points"). Each side gets
// floor(value^0.9 / 1000), the value being what it destroyed of the other side: every unit at its
// full cost (metal + crystal + deuterium), civil ships left out, defence only what is not rebuilt.
// Reproduced by 401 real combat reports (22 attacker and 273 defender honour values, all exact).
//
// Whether a side gains, gets nothing or (the attacker only) loses depends on the fight:
// honourable, dishonourable or neutral (military points, ranks, Bandits, inactive players, allies
// and buddies), which the fleets do not tell, so the player picks it. Losing honour in a
// dishonourable fight is the same amount taken away; no report has shown it yet.

import type { Units } from './results'
import { UNITS } from './units'

/** Small and Large Cargo, Colony Ship, Recycler, Espionage Probe, Solar Satellite, Crawler. */
export const HONOUR_EXCLUDED = new Set([202, 203, 208, 209, 210, 212, 217])

export type AttackerHonour = 'gain' | 'none' | 'lose'
export type DefenderHonour = 'gain' | 'none'
export interface HonourChoice {
  atk: AttackerHonour
  def: DefenderHonour
}
export const HONOUR_DEFAULT: HonourChoice = { atk: 'gain', def: 'gain' }

/** The wave's choice, anything unknown (an old or edited save) back to the default. */
export function honourChoice(c: Partial<HonourChoice> | undefined): HonourChoice {
  return {
    atk: c?.atk === 'none' || c?.atk === 'lose' ? c.atk : 'gain',
    def: c?.def === 'none' ? 'none' : 'gain',
  }
}

/** Honour points for destroying units worth `value` resources. */
export const honourPoints = (value: number): number => (value > 0 ? Math.floor(value ** 0.9 / 1000) : 0)

/**
 * What one side destroyed of the other, for honour: the other side's lost units per fleet, civil
 * ships left out, defence times the share not rebuilt (`keep[i]`, 1 - the repair quota of that
 * fleet's owner; 1 when nothing is rebuilt).
 */
export function honourValue(lost: Units[], keep: number[] = []): number {
  let v = 0
  lost.forEach((units, i) => {
    for (const [k, n] of Object.entries(units)) {
      const id = +k
      const u = UNITS[id]
      if (!u || n <= 0 || HONOUR_EXCLUDED.has(id)) continue
      const c = u.cost.metal + u.cost.crystal + u.cost.deuterium
      v += c * n * (id > 400 ? (keep[i] ?? 1) : 1)
    }
  })
  return v
}

export interface FightHonour {
  /** Resources each side destroyed that count for honour. */
  value: { atk: number; def: number }
  /** Honour points each side gets (negative: the attacker loses them). */
  points: { atk: number; def: number }
}

/**
 * Honour of both sides. The attackers share one number, as the combat report shows it: how it is
 * split between the players of an ACS is not known.
 */
export function fightHonour(lost: { attackers: Units[]; defenders: Units[] }, defenderKeep: number[], choice: HonourChoice): FightHonour {
  const atkValue = honourValue(lost.defenders, defenderKeep)
  const defValue = honourValue(lost.attackers)
  const a = honourPoints(atkValue)
  return {
    value: { atk: atkValue, def: defValue },
    points: {
      atk: choice.atk === 'gain' ? a : choice.atk === 'lose' ? -a : 0,
      def: choice.def === 'gain' ? honourPoints(defValue) : 0,
    },
  }
}
