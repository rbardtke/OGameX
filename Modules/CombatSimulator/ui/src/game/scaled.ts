// Big fights scaled down. A battle of hundreds of millions of units is
// a mean-field process: every unit receives on average the same number of shots whatever the
// size, so a copy with every unit count shrunk by the same factor loses the same share of each
// unit type. Measured on a 305M-unit fight, copies at 1:10 to 1:1000 kept the average survivor
// share of the big groups within 0.06 percentage points, at a fraction of the time and memory.
//
// What scaling cannot do: tell the outcome when a side ends with a handful of units. At 1:42 a
// fight whose full-size runs all end in a draw with 63 battleships left showed 22% defender wins.
// Such fights are flagged (`nearWipe`), and a full-size run on the server checks the result.

import type { BattleRun, EngineInput, RoundStats } from '../engine/types'
import { runOutcome } from './precision'

/** Fights from this size are scaled down. */
export const SCALE_FROM_UNITS = 20_000_000
/** Size of the scaled copy (it then runs with the automatic run count, like any 3M fight). */
export const SCALE_TARGET_UNITS = 3_000_000
/** Rounding a type to whole units (at least one) may change a side's firepower or hull by this much. */
const MAX_DISTORTION = 0.01
/** Less scaling than this is not worth it: the fight runs at full size. */
const MAX_FACTOR = 0.25
/** Scaled survivors of a side at or below this count are a handful: the outcome is uncertain. */
export const HANDFUL = 30
/** The engine's last round. */
const LAST_ROUND = 6

export interface ScalePlan {
  /** Units of the scaled copy / units of the fight (1:300 = 1/300). */
  factor: number
  /** The scaled copy, to simulate. */
  input: EngineInput
  /** Full count / scaled count per side, fleet and unit type, to scale survivors back. */
  up: { attackers: Record<number, number>[]; defenders: Record<number, number>[] }
  /** Full units / scaled units per side, for the round statistics. */
  sideUp: { atk: number; def: number }
}

type Side = 'attacker_fleets' | 'defender_fleets'

function scaled(input: EngineInput, f: number): EngineInput {
  const side = (fleets: EngineInput[Side]) =>
    fleets.map((fleet) => ({
      ...fleet,
      units: Object.fromEntries(Object.entries(fleet.units).map(([k, u]) => [k, { ...u, amount: Math.max(1, Math.round(u.amount * f)) }])),
    }))
  return { attacker_fleets: side(input.attacker_fleets), defender_fleets: side(input.defender_fleets) }
}

/** Largest relative change of a side's firepower, shields or hull by rounding the counts. */
function distortion(full: EngineInput, copy: EngineInput, f: number): number {
  let worst = 0
  for (const side of ['attacker_fleets', 'defender_fleets'] as Side[]) {
    for (const value of ['attack_power', 'shield_points', 'hull_plating'] as const) {
      let want = 0
      let got = 0
      full[side].forEach((fleet, i) => {
        for (const [k, u] of Object.entries(fleet.units)) {
          want += u[value] * u.amount * f
          got += u[value] * copy[side][i].units[+k].amount
        }
      })
      if (want > 0) worst = Math.max(worst, Math.abs(got - want) / want)
    }
  }
  return worst
}

const sideUnits = (fleets: EngineInput[Side]) => fleets.reduce((a, f) => a + Object.values(f.units).reduce((b, u) => b + u.amount, 0), 0)
const unitCount = (input: EngineInput) => sideUnits(input.attacker_fleets) + sideUnits(input.defender_fleets)

/**
 * How to scale this fight, or null when it runs at full size: smaller than `from`, or no factor
 * up to 1:4 keeps the rounding within 1% of each side's firepower, shields and hull.
 */
export function scalePlan(input: EngineInput, from = SCALE_FROM_UNITS, target = SCALE_TARGET_UNITS): ScalePlan | null {
  const units = unitCount(input)
  if (units < from) return null
  for (let f = target / units; f <= MAX_FACTOR; f *= 2) {
    const copy = scaled(input, f)
    if (distortion(input, copy, f) > MAX_DISTORTION) continue
    const up = (side: Side) => input[side].map((fleet, i) => Object.fromEntries(Object.entries(fleet.units).map(([k, u]) => [k, u.amount / copy[side][i].units[+k].amount])))
    return {
      factor: unitCount(copy) / units,
      input: copy,
      up: { attackers: up('attacker_fleets'), defenders: up('defender_fleets') },
      sideUp: { atk: sideUnits(input.attacker_fleets) / sideUnits(copy.attacker_fleets), def: sideUnits(input.defender_fleets) / sideUnits(copy.defender_fleets) },
    }
  }
  return null
}

/** A run of the scaled copy at full size: survivors per type times full / scaled count. */
export function scaleUp(run: BattleRun, plan: ScalePlan): BattleRun {
  const side = (fleets: Record<number, number>[], up: Record<number, number>[]) =>
    fleets.map((units, i) => Object.fromEntries(Object.entries(units).map(([k, n]) => [k, Math.round(n * (up[i]?.[+k] ?? 1))])))
  const a = plan.sideUp.atk
  const d = plan.sideUp.def
  const round = (r: RoundStats): RoundStats => ({
    attackerUnits: Math.round(r.attackerUnits * a),
    defenderUnits: Math.round(r.defenderUnits * d),
    hitsAttacker: Math.round(r.hitsAttacker * a),
    hitsDefender: Math.round(r.hitsDefender * d),
    strengthAttacker: Math.round(r.strengthAttacker * a),
    strengthDefender: Math.round(r.strengthDefender * d),
    absorbedAttacker: Math.round(r.absorbedAttacker * a),
    absorbedDefender: Math.round(r.absorbedDefender * d),
  })
  return { rounds: run.rounds, attackers: side(run.attackers, plan.up.attackers), defenders: side(run.defenders, plan.up.defenders), roundStats: run.roundStats.map(round) }
}

const total = (fleets: Record<number, number>[]) => fleets.reduce((a, u) => a + Object.values(u).reduce((b, n) => b + n, 0), 0)
/** Survivors of the types the copy shrank (a lone shield dome stays one: its count is exact). */
const shrunk = (fleets: Record<number, number>[], up: Record<number, number>[]) =>
  fleets.reduce((a, u, i) => a + Object.entries(u).reduce((b, [k, n]) => b + ((up[i]?.[+k] ?? 1) > 1 ? n : 0), 0), 0)

/**
 * Whether scaled runs (as fought, before scaling back) are too close to a wipe-out to tell the
 * outcome: the runs disagree, a side ends with a handful of units of shrunk types, or a side
 * dies in the last round (at full size it may have held out).
 */
export function nearWipe(runs: BattleRun[], corrected: boolean, plan: ScalePlan): boolean {
  if (new Set(runs.map((r) => runOutcome(r, corrected))).size > 1) return true
  return runs.some((r) => {
    const left = [shrunk(r.attackers, plan.up.attackers), shrunk(r.defenders, plan.up.defenders)]
    const sides = [total(r.attackers), total(r.defenders)]
    return left.some((n) => n > 0 && n <= HANDFUL) || (r.rounds >= LAST_ROUND && sides.some((n) => n === 0))
  })
}

/**
 * Scaled-up runs with the run-to-run spread of the full-size fight. A copy with 1/k of the units
 * swings about √k times as much relative to its size (fewer shots average out less), so scaled
 * back its best and worst runs are too extreme: on a 22.7M-unit fight at 1:8 the survivors' spread
 * was 2.5 times that of full-size runs. Each type's survivors move toward their average by
 * √(scaled / full count); the average stays, a type wiped out in a run stays at 0 and one that
 * survived keeps at least one, so no run changes its outcome. Types the copy did not shrink keep
 * their runs as they are.
 */
export function narrowSpread(runs: BattleRun[], plan: ScalePlan): BattleRun[] {
  const side = (key: 'attackers' | 'defenders', fleets: EngineInput[Side]) => {
    // Per fleet and type: the average over the runs it survived, and the narrowing.
    const anchors = fleets.map((fleet, i) =>
      Object.fromEntries(
        Object.entries(fleet.units).map(([k, u]) => {
          const up = plan.up[key][i]?.[+k] ?? 1
          const alive = runs.map((r) => r[key][i]?.[+k] ?? 0).filter((n) => n > 0)
          const mean = alive.length ? alive.reduce((a, b) => a + b, 0) / alive.length : 0
          return [k, { mean, keep: 1 / Math.sqrt(up), full: Math.round(u.amount * up), up }]
        }),
      ),
    )
    return (run: BattleRun) =>
      run[key].map((units, i) =>
        Object.fromEntries(
          Object.entries(units).map(([k, n]) => {
            const a = anchors[i]?.[k]
            if (!a || a.up <= 1 || n <= 0) return [k, n]
            return [k, Math.min(a.full, Math.max(1, Math.round(a.mean + (n - a.mean) * a.keep)))]
          }),
        ),
      )
  }
  const atk = side('attackers', plan.input.attacker_fleets)
  const def = side('defenders', plan.input.defender_fleets)
  return runs.map((r) => ({ ...r, attackers: atk(r), defenders: def(r) }))
}
