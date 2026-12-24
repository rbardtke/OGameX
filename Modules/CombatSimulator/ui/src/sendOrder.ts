// "Send order": simulates the wave's attack as entered and with every player's fleet split
// into groups that join strongest first (game/sendOrder.ts), and shows each player how to send.
//
// The variants race (game/variantRace.ts): a fast pass of a few battles each, variants
// clearly worse than the leader drop out, the contenders run on until the leader is told
// apart or a cap is hit. Close calls get the battles, lost causes do not.

import { reactive } from 'vue'
import { simulate as runPool } from './engine/pool'
import type { BattleRun } from './engine/types'
import { combatUnits, engineInput } from './game/engineInput'
import type { Fleet, Wave } from './game/model'
import { mcd, total } from './game/resources'
import { aggregate } from './game/results'
import { ACS_MAX_PLAYERS, fleetsNeeded, GROUP_KEYS, PLAN_MAX_FLEETS, planAsEntered, planSendOrder, playersOf, type PlannedFleet } from './game/sendOrder'
import { costOf } from './game/units'
import { lossOfRun, outcomeOfRun, race, VariantStats, type Racer, type VariantStatus } from './game/variantRace'
import { scalePlan, scaleUp } from './game/scaled'
import { selectedFleet, state, touch, wave } from './store'

export type VariantKey = 'entered' | '2' | '3'

export interface VariantResult {
  key: VariantKey
  plan: PlannedFleet[]
  runs: number
  /** Shares of won battles and draws (0..1). */
  win: number
  draw: number
  rounds: number
  /** Value of the attackers' lost ships, in total and per player. */
  losses: number
  /** ±margin (95%) of the losses. */
  lossMargin: number
  lossesByPlayer: number[]
  /** Attackers' profit as in the results (loot + debris - losses - fuel). */
  profit: number
  /** How the race ended for it: out after the fast pass (coarse numbers), a contender, or the leader. */
  status: VariantStatus
}

export const sendOrder = reactive({
  active: false,
  /** Variant being simulated, battles done of it, and the stage of the race. */
  progress: null as { key: VariantKey; done: number; total: number; stage: 'fast' | 'precise' } | null,
  /** The wave the variants were planned for. */
  wave: null as Wave | null,
  variants: [] as VariantResult[],
  /** The race ended with the leader told apart from every other variant. */
  decided: false,
  /** Player names of the planned attack. */
  names: [] as string[],
  error: '',
  controller: null as AbortController | null,
})

/** Variants that fit OGame's ACS limits for this wave. */
export function variantsFor(w: Wave): VariantKey[] {
  if (playersOf(w).names.length > ACS_MAX_PLAYERS) return ['entered']
  return ['entered', ...(['2', '3'] as const).filter((g) => fleetsNeeded(w, Number(g) as 2 | 3) <= PLAN_MAX_FLEETS)]
}

interface Candidate extends Racer<VariantKey> {
  plan: PlannedFleet[]
  tw: Wave
  runs: BattleRun[]
}

export async function runSendOrder() {
  if (sendOrder.active) return
  const controller = new AbortController()
  // Snapshot: edits while simulating must not change the attack being planned.
  const w: Wave = JSON.parse(JSON.stringify({ ...wave.value, results: null }))
  Object.assign(sendOrder, { active: true, progress: null, wave: wave.value, variants: [], decided: false, names: playersOf(w).names, error: '', controller })
  const server = { ...state.server }
  const settings = { ...state.settings }
  const seen = new Set<string>()
  const candidates: Candidate[] = []
  for (const key of variantsFor(w)) {
    const plan = key === 'entered' ? planAsEntered(w, server) : planSendOrder(w, server, Number(key) as 2 | 3)
    // A grouping that splits nobody differently (e.g. 3 groups with no medium ships) is the
    // same attack: simulating it again would only add noise.
    const same = JSON.stringify(plan.map((p) => [p.player, p.fleet.ships, p.fleet.speed]))
    if (seen.has(same)) continue
    seen.add(same)
    candidates.push({ key, plan, tw: { ...w, attackers: plan.map((p) => p.fleet) }, runs: [], stats: new VariantStats(), status: 'coarse' })
  }
  const fleetsOf = (c: Candidate) => c.plan.map((p) => p.fleet)
  try {
    const fight = async (c: Candidate, runs: number) => {
      // The fast pass is over once every variant has its coarse battles.
      const stage = candidates.every((x) => x.stats.n > 0) ? 'precise' : 'fast'
      // A big fight runs as a scaled-down copy, its runs scaled back to full size.
      const full = engineInput(c.tw, server)
      const scale = settings.bigFights === 'full' ? null : scalePlan(full)
      const input = scale?.input ?? full
      const before = c.runs.length
      sendOrder.progress = { key: c.key, done: before, total: before + runs, stage }
      const res = await runPool(input, {
        runs,
        workers: settings.workers,
        memoryGb: settings.memoryGb,
        signal: controller.signal,
        onProgress: (done) => (sendOrder.progress = { key: c.key, done: before + done, total: before + runs, stage }),
      })
      for (const raw of res.runs) {
        const run = scale ? scaleUp(raw, scale) : raw
        c.runs.push(run)
        c.stats.add(lossOfRun(run, fleetsOf(c)), outcomeOfRun(run, settings.corrected))
      }
      publish(candidates, server, settings)
    }
    sendOrder.decided = await race(candidates, fight, { stop: () => controller.signal.aborted })
    publish(candidates, server, settings)
  } catch (e) {
    if ((e as DOMException).name !== 'AbortError') sendOrder.error = (e as Error).message
  } finally {
    Object.assign(sendOrder, { active: false, progress: null, controller: null })
  }
}

/** The table from the runs so far, in the order the variants were planned. */
function publish(candidates: Candidate[], server: typeof state.server, settings: typeof state.settings) {
  sendOrder.variants = candidates
    .filter((c) => c.runs.length)
    .map((c) => {
      const avg = aggregate(c.runs, c.tw, server, settings, { millis: 0, workers: 0 }).average
      const n = avg.runs || 1
      const lossesByPlayer = sendOrder.names.map(() => 0)
      avg.lost.attackers.forEach((units, i) => {
        for (const [id, count] of Object.entries(units)) lossesByPlayer[c.plan[i].player] += mcd(costOf(Number(id), count))
      })
      return {
        key: c.key,
        plan: c.plan,
        runs: n,
        win: avg.counts.attackers / n,
        draw: avg.counts.draw / n,
        rounds: avg.rounds,
        losses: lossesByPlayer.reduce((a, b) => a + b, 0),
        lossMargin: c.stats.margin,
        lossesByPlayer,
        profit: total(avg.profit.atk),
        status: c.status,
      }
    })
}

export function cancelSendOrder() {
  sendOrder.controller?.abort()
}

/** Best variant: wins most often (to the percent), then loses least; within 0.5%, fewer fleets. */
export function bestVariant(list: VariantResult[]): VariantResult | null {
  const close = (a: VariantResult, b: VariantResult) => Math.abs(a.losses - b.losses) <= 0.005 * Math.max(a.losses, b.losses)
  return (
    [...list].sort(
      (a, b) => Math.round(100 * b.win) - Math.round(100 * a.win) || (close(a, b) ? a.plan.length - b.plan.length : a.losses - b.losses),
    )[0] ?? null
  )
}

/** Group keys of a variant (for labels). */
export const groupKeys = (k: VariantKey) => GROUP_KEYS[k === 'entered' ? 1 : (Number(k) as 2 | 3)]

/** Replace the wave's attackers with a variant's fleets, in join order, named by player and group. */
export function applyPlan(v: VariantResult) {
  wave.value.attackers = v.plan.map((p) => ({
    ...(JSON.parse(JSON.stringify(p.fleet)) as Fleet),
    owner: sendOrder.names[p.player],
    group: v.key === 'entered' ? undefined : groupKeys(v.key)[p.group],
  }))
  selectedFleet.atk = 0
  touch()
}

/** Units of the wave's attackers that fight (for the "nothing to plan" check). */
export const attackingUnits = (w: Wave) => w.attackers.reduce((a, f, i) => a + Object.values(combatUnits(f, 'atk', i)).reduce((s, n) => s + n, 0), 0)
