// Smart comparison of simulation variants (the Send order's split variants), like Simhive's
// smart sim: a fast pass on every variant, variants clearly worse than the leader drop out
// with their coarse numbers, and the contenders keep running until the leader is told apart
// from the runner-up or a cap is hit. Two levels, like the final pick: a variant that wins
// more often is better; among variants that win alike, the one that loses less.

import type { BattleRun } from '../engine/types'
import type { Fleet } from './model'
import { runOutcome, type Outcome } from './precision'
import { mcd } from './resources'
import { costOf } from './units'

/** Battles of the fast pass, per variant. */
export const COARSE_RUNS = 10
/** Battles a contender gets per step of the precise pass. */
export const STEP_RUNS = 10
/** Battles per variant at most. */
export const PRECISE_MAX_RUNS = 100
/** Wall-clock budget of the whole comparison. */
export const RACE_MAX_SECONDS = 30
/** 95% confidence. */
const Z = 1.96
/** Win shares closer than this count as the same (a percent point); losses closer than 0.5%. */
const WIN_TIE = 0.01
const LOSS_TIE = 0.005

/** Out: provably worse than the leader. Tied: provably as good (the final pick prefers fewer fleets). */
export type VariantStatus = 'coarse' | 'out' | 'tied' | 'contender' | 'leader'

/** Running statistics of one variant: wins and the value of the attackers' lost ships. */
export class VariantStats {
  n = 0
  wins = 0
  private sum = 0
  private sq = 0

  add(loss: number, outcome: Outcome) {
    this.n++
    if (outcome === 'attackers') this.wins++
    this.sum += loss
    this.sq += loss * loss
  }

  get win() {
    return this.n ? this.wins / this.n : 0
  }
  get mean() {
    return this.n ? this.sum / this.n : 0
  }
  get sd() {
    return this.n > 1 ? Math.sqrt(Math.max(0, (this.sq - this.n * this.mean * this.mean) / (this.n - 1))) : 0
  }
  /** ±margin (95%) of the mean losses. */
  get margin() {
    return this.n > 1 ? (Z * this.sd) / Math.sqrt(this.n) : Infinity
  }
}

/** Value of the attackers' ships lost in one battle (what the plan's fleets started with). */
export function lossOfRun(run: BattleRun, fleets: Fleet[]): number {
  let lost = 0
  fleets.forEach((f, i) => {
    const left = run.attackers[i] ?? {}
    for (const [k, n] of Object.entries(f.ships)) {
      const id = Number(k)
      const gone = n - (left[id] ?? 0)
      if (gone > 0) lost += mcd(costOf(id, gone))
    }
  })
  return lost
}

export const outcomeOfRun = (run: BattleRun, corrected: boolean) => runOutcome(run, corrected)

export type Verdict = 'a' | 'b' | 'same' | 'undecided'

/**
 * Which of two variants is better, if the runs so far can tell: first by win share (the
 * difference beyond its 95% margin and beyond a percent point), then by mean losses (the
 * difference beyond its margin and beyond 0.5%). "Same" when the losses provably differ by
 * less than 0.5% (the whole margin of the difference lies inside the tie band).
 */
export function compare(a: VariantStats, b: VariantStats): Verdict {
  if (a.n < 2 || b.n < 2) return 'undecided'
  const winDiff = a.win - b.win
  const winSe = Math.sqrt((a.win * (1 - a.win)) / a.n + (b.win * (1 - b.win)) / b.n)
  if (Math.abs(winDiff) > Math.max(Z * winSe, WIN_TIE)) return winDiff > 0 ? 'a' : 'b'
  if (Math.abs(winDiff) > WIN_TIE) return 'undecided'
  const lossDiff = b.mean - a.mean
  const lossSe = Math.sqrt((a.sd * a.sd) / a.n + (b.sd * b.sd) / b.n)
  const tie = LOSS_TIE * Math.max(a.mean, b.mean)
  if (Math.abs(lossDiff) > Math.max(Z * lossSe, tie)) return lossDiff > 0 ? 'a' : 'b'
  if (Math.abs(lossDiff) + Z * lossSe <= tie) return 'same'
  return 'undecided'
}

export interface Racer<K> {
  key: K
  stats: VariantStats
  status: VariantStatus
}

/** The variant currently ahead among those still in: wins most, then loses least. */
export function leaderOf<R extends Racer<unknown>>(list: R[]): R | null {
  const alive = list.filter((v) => v.status !== 'out' && v.status !== 'tied')
  return [...alive].sort((a, b) => b.stats.win - a.stats.win || a.stats.mean - b.stats.mean)[0] ?? null
}

/**
 * Settle the statuses after more runs: the leader, the variants provably worse than it
 * (out, keeping their numbers), the ones provably as good (tied) and the rest (contenders).
 * Returns the leader.
 */
export function settle<R extends Racer<unknown>>(list: R[]): R | null {
  const leader = leaderOf(list)
  for (const v of list) {
    if (v.status === 'out' || v.status === 'tied') continue
    if (v === leader) v.status = 'leader'
    else {
      const verdict = compare(leader!.stats, v.stats)
      v.status = verdict === 'a' ? 'out' : verdict === 'same' ? 'tied' : 'contender'
    }
  }
  return leader
}

const racing = (status: VariantStatus) => status === 'leader' || status === 'contender' || status === 'coarse'

/** Variants still to simulate: contenders and the leader with fewer than the cap. */
export const stillRacing = <R extends Racer<unknown>>(list: R[], max = PRECISE_MAX_RUNS) =>
  list.filter((v) => racing(v.status)).length > 1 && list.some((v) => racing(v.status) && v.stats.n < max)

/**
 * Drive a whole race: `fight(v, runs)` simulates `runs` more battles of a variant and feeds
 * them to its stats. The fast pass gives every variant COARSE_RUNS; then the leader and the
 * contenders get STEP_RUNS each per round until the leader stands alone (every other variant
 * out or tied), the cap or the time budget is reached, or `stop()` says so. Returns whether
 * the leader stood alone.
 */
export async function race<R extends Racer<unknown>>(
  list: R[],
  fight: (v: R, runs: number) => Promise<void>,
  opts: { maxRuns?: number; maxSeconds?: number; stop?: () => boolean; now?: () => number } = {},
): Promise<boolean> {
  const max = opts.maxRuns ?? PRECISE_MAX_RUNS
  const now = opts.now ?? (() => performance.now())
  const started = now()
  const over = () => (opts.stop?.() ?? false) || now() - started > (opts.maxSeconds ?? RACE_MAX_SECONDS) * 1000
  for (const v of list) {
    if (over()) break
    await fight(v, COARSE_RUNS)
    settle(list)
  }
  while (!over() && stillRacing(list, max)) {
    for (const v of list) {
      if (!racing(v.status) || v.stats.n >= max || over()) continue
      await fight(v, Math.min(STEP_RUNS, max - v.stats.n))
      settle(list)
    }
  }
  return list.filter((v) => racing(v.status)).length === 1
}
