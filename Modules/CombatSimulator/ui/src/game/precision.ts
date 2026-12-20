// Automatic run count: keep simulating until the win rate and the average survivors are
// statistically reliable (see the reasoning in).

import type { BattleRun } from '../engine/types'

/** Fights up to this size use the automatic run count; bigger ones use the fixed count. */
export const AUTO_MAX_UNITS = 1_000_000
export const AUTO_MIN_RUNS = 50
export const AUTO_MAX_RUNS = 5_000
/** Wall-clock budget for one automatic simulation. */
export const AUTO_MAX_SECONDS = 20

/** 95% confidence. */
const Z = 1.96
/** Close fights: every outcome's share within ±3 percentage points. */
const WIN_MARGIN = 0.03
/** One-sided fights: the other outcomes provably below 1% (rule of three: 3/n). */
const SAFE_RISK = 0.01
/**
 * Average total survivors per side within ±0.1%, or ±1 unit when that is larger (in small
 * fights 0.1% of a few dozen survivors is a fraction of a ship, which no run count reaches).
 */
const MEAN_MARGIN = 0.001
const MEAN_MIN_UNITS = 1

export type Outcome = 'attackers' | 'defenders' | 'draw'

export interface Precision {
  runs: number
  /** Largest ±margin (95%) over the outcome shares, as a fraction (0.028 = ±2.8 points). */
  winMargin: number
  /**
   * When every run had the same outcome: upper bound (95%) of the chance of any other
   * outcome, 3 / runs. Null when the runs disagreed.
   */
  risk: number | null
  /** Largest relative ±margin (95%) of the average total survivors over both sides. */
  meanMargin: number
  /** The same margin in units (largest over both sides). */
  meanUnits: number
  /** True when every target is met. */
  reliable: boolean
}

const sum = (u: Record<number, number>) => Object.values(u).reduce((a, n) => a + n, 0)

/** Outcome of one battle; `corrected` scores mutual destruction as a draw. */
export function runOutcome(run: BattleRun, corrected: boolean): Outcome {
  const atk = run.attackers.reduce((a, u) => a + sum(u), 0)
  const def = run.defenders.reduce((a, u) => a + sum(u), 0)
  if (atk === 0) return corrected && def === 0 ? 'draw' : 'defenders'
  if (def === 0) return 'attackers'
  return 'draw'
}

/** Incremental statistics over battle runs; O(1) per added run. */
export class PrecisionTracker {
  private n = 0
  private counts: Record<Outcome, number> = { attackers: 0, defenders: 0, draw: 0 }
  private s = { atk: 0, def: 0 }
  private sq = { atk: 0, def: 0 }
  private corrected: boolean

  constructor(corrected: boolean) {
    this.corrected = corrected
  }

  add(run: BattleRun) {
    this.n++
    this.counts[runOutcome(run, this.corrected)]++
    const atk = run.attackers.reduce((a, u) => a + sum(u), 0)
    const def = run.defenders.reduce((a, u) => a + sum(u), 0)
    this.s.atk += atk
    this.s.def += def
    this.sq.atk += atk * atk
    this.sq.def += def * def
  }

  status(): Precision {
    return precisionOf(this.n, this.counts, this.s, this.sq)
  }
}

export function precisionOf(n: number, counts: Record<Outcome, number>, s: { atk: number; def: number }, sq: { atk: number; def: number }): Precision {
  if (n === 0) return { runs: 0, winMargin: 1, risk: null, meanMargin: 1, meanUnits: Infinity, reliable: false }
  const shares = Object.values(counts).map((c) => c / n)
  const winMargin = Math.max(...shares.map((p) => Z * Math.sqrt((p * (1 - p)) / n)))
  const unanimous = shares.some((p) => p === 1)
  const risk = unanimous ? Math.min(1, 3 / n) : null

  let meanMargin = 0
  let meanUnits = 0
  let meanOk = true
  for (const side of ['atk', 'def'] as const) {
    const mean = s[side] / n
    if (mean <= 0 || n < 2) continue
    const variance = Math.max(0, (sq[side] - n * mean * mean) / (n - 1))
    const halfWidth = Z * Math.sqrt(variance / n)
    meanMargin = Math.max(meanMargin, halfWidth / mean)
    meanUnits = Math.max(meanUnits, halfWidth)
    if (halfWidth > Math.max(MEAN_MARGIN * mean, MEAN_MIN_UNITS)) meanOk = false
  }

  const winOk = unanimous ? risk! <= SAFE_RISK : winMargin <= WIN_MARGIN
  return { runs: n, winMargin, risk, meanMargin, meanUnits, reliable: n >= AUTO_MIN_RUNS && winOk && meanOk }
}
