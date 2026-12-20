// Battle result post-processing and aggregation.

import type { BattleRun, RoundStats } from '../engine/types'
import { combatUnits } from './engineInput'
import { fledUnits } from './escape'
import { fleetFlight, recyclerFlight } from './flight'
import { PlayerClass, type Fleet, type ResultKey, type Wave } from './model'
import { add, clampRes, floorRes, jsRound, mcd, mul, res, roundRes, sub, total, type Res } from './resources'
import type { ServerSettings, SimSettings } from './settings'
import { cargoOf } from './stats'
import { costOf, UNITS } from './units'
import { PrecisionTracker, runOutcome, type Outcome, type Precision } from './precision'

export type { Outcome }

export type Units = Record<number, number>

export interface WreckEntry {
  amount: number
  resources: Res
}

export interface ParsedResult {
  outcome: Outcome
  counts: Record<Outcome, number>
  /** Number of simulations this result stands for (1 for a single run). */
  runs: number
  rounds: number
  lost: { attackers: Units[]; defenders: Units[] }
  remaining: { attackers: Units[]; defenders: Units[] }
  losses: { atk: Res; def: Res }
  debris: { total: Res; remaining: Res; arp: Res }
  moonChance: number
  reapers: { atk: Res; def: Res }
  /** Surviving attacker cargo before Reaper harvesting. */
  atkCargo: number
  plunder: { possible: Res; captured: Res }
  /** Won runs by the attackers' deathstars left (for moon destruction). */
  dsWins: Record<number, number>
  wreckfield: { atk: Record<number, Record<number, WreckEntry>>; def: Record<number, Record<number, WreckEntry>> }
  wfBalance: { atk: Res; def: Res }
  profit: { atk: Res; def: Res }
  roundStats: RoundStats[]
}

export type WaveResults = Record<ResultKey, ParsedResult> & {
  /** Wall-clock milliseconds and worker count of the run. */
  millis: number
  workers: number
  /** How reliable the win rate and averages are, over all runs. */
  precision?: Precision
  /** Whether the run count was chosen automatically. */
  auto?: boolean
  /** Native server workers and the runs they did (0 when the server wasn't used). */
  remoteWorkers?: number
  remoteRuns?: number
  /** Input signature the results were computed for (set by the store). */
  signature?: string
  /** A big fight simulated as a scaled-down copy (the runs scaled back to full size). */
  scale?: {
    /** Units of the copy / units of the fight. */
    factor: number
    /** The scaled runs came close to a wipe-out: their win chances are uncertain. */
    nearWipe: boolean
  }
  /** A full-size run of a scaled fight, and whether it agrees with the scaled average. */
  /** The full-size check: its runs (one, or two with a battle worker) and whether they agree. */
  full?: ParsedResult & { agrees: boolean; runs?: number }
}

/** Per-wave context computed once before post-processing all runs. */
interface Context {
  w: Wave
  s: ServerSettings
  corrected: boolean
  start: { attackers: Units[]; defenders: Units[] }
  fuel: { atk: number[]; def: number[] }
  /** Cargo of all attacking fleets before the fight (the game first fits the plunder into it). */
  startCargo: number
}

function context(w: Wave, s: ServerSettings, settings: SimSettings): Context {
  const target = w.defenders[0].origin
  return {
    w,
    s,
    corrected: settings.corrected,
    start: {
      attackers: w.attackers.map((f, i) => combatUnits(f, 'atk', i)),
      defenders: w.defenders.map((f, i) => combatUnits(f, 'def', i)),
    },
    startCargo: w.attackers.reduce((sum, f, i) => sum + Object.entries(combatUnits(f, 'atk', i)).reduce((a, [k, n]) => a + cargoOf(+k, f.player, s) * n, 0), 0),
    fuel: {
      atk: w.attackers.map((f) => fleetFlight(f, target, s, false).fuel + recyclerFlight(f, target, s).fuel),
      def: w.defenders.map((f, i) => (i === 0 ? 0 : fleetFlight(f, target, s, true).fuel) + recyclerFlight(f, target, s).fuel),
    },
  }
}

const lostUnits = (start: Units, remaining: Units): Units => {
  const out: Units = {}
  for (const [k, n] of Object.entries(start)) {
    const d = n - (remaining[Number(k)] ?? 0)
    if (d > 0) out[Number(k)] = d
  }
  return out
}


/** Fraction of destroyed defense that is rebuilt (Engineer halves the loss). */
export function repairQuota(s: ServerSettings, engineer: boolean): number {
  return 1 - (1 - s.repairFactor) * (engineer ? 0.5 : 1)
}

/**
 * Plunder as the game takes it (LootService::distributeLoot, BattleEngine::distributeResources): what does not fit in
 * the attacking fleets' whole cargo is spread evenly over the three resources, then the survivors' cargo takes metal,
 * crystal and deuterium in that order (whole units).
 */
export function gameLoot(available: Res, fleetCargo: number, survivingCargo: number): Res {
  const fitted = gameFit(available, fleetCargo)
  const keys = ['metal', 'crystal', 'deuterium'] as const
  let space = Math.max(0, survivingCargo)
  const taken = { metal: 0, crystal: 0, deuterium: 0 }
  for (const k of keys) {
    taken[k] = Math.max(0, Math.min(Math.floor(fitted[k]), space))
    space -= taken[k]
  }
  return res(taken.metal, taken.crystal, taken.deuterium)
}

/**
 * LootService::distributeLoot: resources that do not fit in `capacity` are spread evenly over metal, crystal and
 * deuterium (a third each, the rest filled up from whatever is left).
 */
export function gameFit(available: Res, capacity: number): Res {
  const loot = { metal: available.metal, crystal: available.crystal, deuterium: available.deuterium }
  const keys = ['metal', 'crystal', 'deuterium'] as const
  const sum = (r: typeof loot) => r.metal + r.crystal + r.deuterium
  if (capacity >= sum(loot)) return res(loot.metal, loot.crystal, loot.deuterium)
  const per = Math.floor(capacity / 3)
  const fitted = { metal: Math.min(loot.metal, per), crystal: Math.min(loot.crystal, per), deuterium: Math.min(loot.deuterium, per) }
  let left = capacity - sum(fitted)
  while (left > 0) {
    const open = keys.filter((k) => loot[k] > fitted[k]).length
    if (!open) break
    for (const k of keys) if (loot[k] > fitted[k]) fitted[k] = Math.min(loot[k], fitted[k] + left / open)
    left = capacity - sum(fitted)
  }
  return res(fitted.metal, fitted.crystal, fitted.deuterium)
}

/** Resource-based plunder fill (metal 1/3, crystal 1/2, deuterium, then leftovers, then food). */
export function plunderFill(available: Res, cargo: number): Res {
  const r = { ...available }
  let cap = Math.max(0, cargo)
  let m = 0
  let c = 0
  let d = 0
  let f = 0
  const take = (have: number, limit: number) => Math.max(0, Math.min(have, limit))
  let x = take(r.metal, cap / 3); m += x; r.metal -= x; cap -= x
  x = take(r.crystal, cap / 2); c += x; r.crystal -= x; cap -= x
  x = take(r.deuterium, cap); d += x; r.deuterium -= x; cap -= x
  if (cap > 0) {
    x = take(r.metal, cap / 2); m += x; r.metal -= x; cap -= x
    x = take(r.crystal, cap); c += x; r.crystal -= x; cap -= x
  }
  if (cap > 0) {
    x = take(r.metal, cap); m += x; r.metal -= x; cap -= x
  }
  if (cap > 0) {
    x = take(r.food, cap); f += x
  }
  return res(m, c, d, f)
}

/** Smallest cargo that captures all of `available`: the game takes everything once it fits. */
export function cargoForFullPlunder(available: Res): number {
  const want = total(available)
  if (want <= 0) return 0
  return Math.ceil(want)
}

/** Smallest cargo that captures all of `available` with the live plunder fill algorithm. */
export function cargoForFullPlunderFill(available: Res): number {
  const want = total(available)
  if (want <= 0) return 0
  let lo = 0
  let hi = Math.ceil(want * 3)
  while (lo < hi) {
    const mid = Math.floor((lo + hi) / 2)
    if (total(plunderFill(available, mid)) >= want - 1e-6) hi = mid
    else lo = mid + 1
  }
  return lo
}

/** Lifeform wreckfield bonus in percent: the imported API value, else 1.3% per NRB level. */
export function wreckfieldBonus(p: Fleet['player']): number {
  return p.spaceDockBonus ? p.spaceDockBonus : 1.3 * (p.nanoRepairBots || 0)
}

/**
 * Share of lost ships that ends up in the wreckfield (0..1). The space dock base share is
 * rounded to whole percent for ogame-tools parity; the corrected rules keep decimals
 * (the game shows e.g. 16.2%). Lifeform bonuses multiply it.
 */
export function wreckfieldShare(p: Fleet['player'], s: ServerSettings, basic: number, corrected: boolean): number {
  const raw = basic * p.spaceDock ** 0.08 * (1 - s.debrisFactor)
  const pct = (corrected ? raw : jsRound(raw)) * (1 + wreckfieldBonus(p) / 100)
  return pct / 100
}

const EXCLUDED_FROM_WRECKFIELD = (id: number) => id === 210 || id === 212 || id === 217 || id > 400

/** WreckFieldService::SPACE_DOCK_WRECKAGE_MULTIPLIERS (levels 1 to 15). */
const SPACE_DOCK_MULTIPLIERS = [0.45, 0.48, 0.49, 0.5, 0.51, 0.52, 0.53, 0.53, 0.54, 0.54, 0.55, 0.55, 0.55, 0.56, 0.56]

/** Share of lost ships in the game's wreck field (WreckFieldService::getRecoverableWreckFieldPercentage). */
export function gameWreckShare(spaceDock: number, s: ServerSettings): number {
  const level = Math.max(1, Math.min(15, spaceDock))
  return Math.round(Math.max(0, 100 - 100 * s.debrisFactor) * SPACE_DOCK_MULTIPLIERS[level - 1] * 10) / 10 / 100
}

/**
 * A fleet's wreck field. The game: the attacked planet always (from Space Dock level 1, also without one), a General
 * attacker only with a Space Dock at the origin.
 */
function wreckfieldOf(ctx: Context, f: Fleet, lost: Units, start: Units, attacker = false): Record<number, WreckEntry> | null {
  const { s, corrected } = ctx
  const p = f.player
  if (p.spaceDock <= 0 && (!corrected || attacker)) return null
  const ids = Object.keys(lost).map(Number).filter((id) => !EXCLUDED_FROM_WRECKFIELD(id))
  if (!ids.length) return null

  let basic = 45
  if (corrected) {
    if (!s.wfEnabled) return null
    const lostRes = ids.reduce((a, id) => a + total(costOf(id, lost[id])), 0)
    const fleetRes = Object.entries(start).reduce((a, [k, n]) => a + (EXCLUDED_FROM_WRECKFIELD(+k) ? 0 : total(costOf(+k, n))), 0)
    if (lostRes < s.wfMinimumRessLost || !fleetRes || (100 * lostRes) / fleetRes < s.wfMinimumLossPercentage) return null
    // WreckFieldService: the non-debris share times the Space Dock's multiplier, rounded to 0.1%; no lifeform bonus.
    const frac = gameWreckShare(Math.max(1, p.spaceDock), s)
    const out: Record<number, WreckEntry> = {}
    for (const id of ids) {
      const k = Math.floor(frac * lost[id])
      if (k > 0) out[id] = { amount: k, resources: costOf(id, k) }
    }
    return Object.keys(out).length ? out : null
  } else {
    const lostPts = ids.reduce((a, id) => a + UNITS[id].points * lost[id], 0)
    const value = Object.entries(start).reduce((a, [k, n]) => a + (+k < 400 ? UNITS[+k].ratio_value * n : 0), 0)
    if (lostPts < 150_000 || !value || (100 * lostPts) / value < 5) return null
  }

  const frac = wreckfieldShare(p, s, basic, corrected)
  const out: Record<number, WreckEntry> = {}
  for (const id of ids) {
    const k = Math.floor(frac * lost[id])
    if (k > 0) out[id] = { amount: k, resources: costOf(id, k) }
  }
  return Object.keys(out).length ? out : null
}

function wreckBalance(w: Record<number, Record<number, WreckEntry>>): Res {
  let r = res()
  for (const fleet of Object.values(w)) for (const e of Object.values(fleet)) r = add(r, e.resources)
  return r
}

function outcomeOf(counts: Record<Outcome, number>): Outcome {
  const order: Outcome[] = ['attackers', 'defenders', 'draw']
  return order.reduce((best, k) => (counts[k] > counts[best] ? k : best), order[0])
}

interface RawResult {
  counts: Record<Outcome, number>
  runs: number
  rounds: number
  remaining: { attackers: Units[]; defenders: Units[] }
  roundStats: RoundStats[]
  dsWins: Record<number, number>
}

/** Post-process one (real or averaged) battle result. */
function postprocess(ctx: Context, raw: RawResult, capturedOverride?: Res): ParsedResult {
  const { w, s, corrected } = ctx
  // Orion anomaly: the NPC wave attacks a fleet holding in deep space. Its losses leave no debris;
  // no planet, so no moon, wreckfield or recycling plant.
  const anomaly = !!w.anomaly
  const lost = {
    attackers: ctx.start.attackers.map((st, i) => lostUnits(st, raw.remaining.attackers[i] ?? {})),
    defenders: ctx.start.defenders.map((st, i) => lostUnits(st, raw.remaining.defenders[i] ?? {})),
  }

  // Losses and debris.
  let lossAtk = res()
  let lossDef = res()
  let debris = res()
  lost.attackers.forEach((units, i) => {
    lossAtk = add(lossAtk, res(0, 0, ctx.fuel.atk[i]))
    for (const [k, n] of Object.entries(units)) {
      const c = costOf(+k, n)
      lossAtk = add(lossAtk, c)
      if (!anomaly) debris = add(debris, floorRes(mul(c, s.debrisFactor)))
    }
  })
  lossAtk = add(lossAtk, w.ipmAtk)
  lost.defenders.forEach((units, j) => {
    lossDef = add(lossDef, res(0, 0, ctx.fuel.def[j]))
    const q = repairQuota(s, w.defenders[j].player.engineer)
    for (const [k, n] of Object.entries(units)) {
      const id = +k
      const c = costOf(id, n)
      lossDef = add(lossDef, corrected && id > 400 ? mul(c, 1 - q) : c)
      if (id > 400) {
        if (s.debrisFactorDef > 0) debris = add(debris, floorRes(mul(c, (1 - q) * s.debrisFactorDef)))
      } else {
        debris = add(debris, floorRes(mul(c, s.debrisFactor)))
      }
    }
  })
  lossDef = add(lossDef, w.ipmDef)
  if (!s.deuteriumInDebris) debris.deuterium = 0
  let remainingDebris = { ...debris }

  // Moon chance (before any harvesting).
  const T = total(debris)
  // 1% per 100,000 units of debris, up to the universe's highest moon chance (BattleEngine::calculateMoonChance).
  const moonChance = anomaly || w.moonExists ? 0 : Math.min(Math.floor(T / 100_000), s.maxMoonChance)

  // Surviving cargo and Reaper cargo per side.
  let atkCargo = 0
  const reaperCargo = { atk: 0, def: 0 }
  // The game lets every player's Reapers harvest (CharacterClassService::getReaperDebrisCollectionPercentage).
  const reaperOwner = (_f: Fleet) => true
  raw.remaining.attackers.forEach((units, i) => {
    const f = w.attackers[i]
    for (const [k, n] of Object.entries(units)) atkCargo += cargoOf(+k, f.player, s) * n
    if (reaperOwner(f)) reaperCargo.atk += cargoOf(218, f.player, s) * (units[218] ?? 0)
  })
  raw.remaining.defenders.forEach((units, j) => {
    const f = w.defenders[j]
    if (reaperOwner(f)) reaperCargo.def += cargoOf(218, f.player, s) * (units[218] ?? 0)
  })

  // Reaper debris harvesting.
  const reapers = { atk: res(), def: res() }
  let plunderCargo = atkCargo
  if (s.combatDebrisFieldLimit > 0 && T > 0) {
    const cap = T * s.combatDebrisFieldLimit
    for (const side of ['atk', 'def'] as const) {
      let h: Res
      if (corrected) {
        // AttackMission::reaperHarvest: the limit's share of each resource, floored, fitted into the Reapers' cargo.
        if (reaperCargo[side] <= 0) continue
        const share = res(Math.floor(debris.metal * s.combatDebrisFieldLimit), Math.floor(debris.crystal * s.combatDebrisFieldLimit), Math.floor(debris.deuterium * s.combatDebrisFieldLimit))
        h = floorRes(gameFit(share, reaperCargo[side]))
      } else {
        const takeAmount = Math.min(cap, reaperCargo[side])
        h = res(Math.floor((takeAmount * debris.metal) / T), Math.floor((takeAmount * debris.crystal) / T), Math.floor((takeAmount * debris.deuterium) / T))
      }
      reapers[side] = h
      remainingDebris = sub(remainingDebris, h)
    }
    plunderCargo -= total(reapers.atk)
  }

  // Advanced Recycling Plant on the attacked planet.
  let arp = res()
  // The game applies no Advanced Recycling Plant to a fight's debris; only the other rules do.
  const arpLevel = anomaly || corrected ? 0 : w.defenders[0].player.advancedRecyclingPlant
  if (arpLevel > 0) {
    const x = mul(debris, 0.006 * arpLevel)
    arp = roundRes(x)
    remainingDebris = sub(remainingDebris, x)
  }
  remainingDebris = clampRes(remainingDebris)

  const outcome = outcomeOf(raw.counts)

  // Plunder.
  const possible = mul(w.resources, w.plunder / 100)
  let captured = res()
  if (capturedOverride) captured = capturedOverride
  else if (outcome === 'attackers') captured = gameLoot(possible, ctx.startCargo, plunderCargo)

  // Wreckfields.
  const wreckfield: ParsedResult['wreckfield'] = { atk: {}, def: {} }
  w.attackers.forEach((f, i) => {
    if (f.player.playerClass !== PlayerClass.General) return
    const wf = wreckfieldOf(ctx, f, lost.attackers[i], ctx.start.attackers[i], true)
    if (wf) wreckfield.atk[i] = wf
  })
  const d1 = anomaly ? null : wreckfieldOf(ctx, w.defenders[0], lost.defenders[0], ctx.start.defenders[0])
  if (d1) wreckfield.def[0] = d1
  const wfBalance = { atk: wreckBalance(wreckfield.atk), def: wreckBalance(wreckfield.def) }

  // Profit.
  const profitAtk = sub(add(add(add(captured, remainingDebris), reapers.atk), wfBalance.atk), lossAtk)
  let profitDef = sub(add(add(add(remainingDebris, arp), reapers.def), wfBalance.def), lossDef)
  if (corrected) profitDef = sub(profitDef, captured)

  return {
    outcome,
    counts: raw.counts,
    runs: raw.runs,
    rounds: raw.rounds,
    lost,
    remaining: raw.remaining,
    losses: { atk: lossAtk, def: lossDef },
    debris: { total: debris, remaining: remainingDebris, arp },
    moonChance,
    reapers,
    atkCargo,
    plunder: { possible, captured },
    dsWins: raw.dsWins,
    wreckfield,
    wfBalance,
    profit: { atk: profitAtk, def: profitDef },
    roundStats: raw.roundStats,
  }
}


function averageRoundStats(runs: BattleRun[]): RoundStats[] {
  const maxRounds = Math.max(0, ...runs.map((r) => r.roundStats.length))
  const out: RoundStats[] = []
  for (let i = 0; i < maxRounds; i++) {
    const have = runs.filter((r) => r.roundStats[i]).map((r) => r.roundStats[i])
    const avg = (k: keyof RoundStats) => jsRound(have.reduce((a, r) => a + r[k], 0) / have.length)
    out.push({
      attackerUnits: avg('attackerUnits'),
      defenderUnits: avg('defenderUnits'),
      hitsAttacker: avg('hitsAttacker'),
      hitsDefender: avg('hitsDefender'),
      strengthAttacker: avg('strengthAttacker'),
      strengthDefender: avg('strengthDefender'),
      absorbedAttacker: avg('absorbedAttacker'),
      absorbedDefender: avg('absorbedDefender'),
    })
  }
  return out
}

/** Post-process every run and build average, best and worst results. */
export function aggregate(
  runs: BattleRun[],
  w: Wave,
  s: ServerSettings,
  settings: SimSettings,
  meta: { millis: number; workers: number; remoteWorkers?: number; remoteRuns?: number; auto?: boolean; scale?: WaveResults['scale'] },
): WaveResults {
  const ctx = context(w, s, settings)
  const n = runs.length
  // Outcomes from the fight itself; ships that fled (fleet escape) were not in it and are back
  // with the survivors afterwards.
  const outcomes = runs.map((run) => runOutcome(run, settings.corrected))
  const precision = (() => {
    const tracker = new PrecisionTracker(settings.corrected)
    runs.forEach((run) => tracker.add(run))
    return tracker.status()
  })()
  const fled = fledUnits(w, s)
  if (fled) {
    runs = runs.map((run) => {
      const d1 = { ...(run.defenders[0] ?? {}) }
      for (const [k, m] of Object.entries(fled)) d1[+k] = (d1[+k] ?? 0) + m
      return { ...run, defenders: [d1, ...run.defenders.slice(1)] }
    })
  }
  const counts: Record<Outcome, number> = { attackers: 0, defenders: 0, draw: 0 }
  const dsWins: Record<number, number> = {}
  const parsed = runs.map((run, i) => {
    const outcome = outcomes[i]
    counts[outcome]++
    const one = { attackers: 0, defenders: 0, draw: 0, [outcome]: 1 } as Record<Outcome, number>
    // Won: no defender left in the fight.
    const won = outcome === 'attackers'
    const ds = run.attackers.reduce((a, u) => a + (u?.[214] ?? 0), 0)
    const wins = won ? { [ds]: 1 } : {}
    if (won) dsWins[ds] = (dsWins[ds] ?? 0) + 1
    return postprocess(ctx, { counts: one, runs: 1, rounds: run.rounds, remaining: { attackers: run.attackers, defenders: run.defenders }, roundStats: run.roundStats, dsWins: wins })
  })

  // Average of the remaining units per fleet and type, rounded.
  const avgUnits = (pick: (r: BattleRun) => Units[], starts: Units[]) =>
    starts.map((st, i) => {
      const out: Units = {}
      for (const k of Object.keys(st)) out[+k] = jsRound(runs.reduce((a, r) => a + (pick(r)[i]?.[+k] ?? 0), 0) / n)
      return out
    })
  const avgRaw: RawResult = {
    counts,
    runs: n,
    rounds: runs.reduce((a, r) => a + r.rounds, 0) / n,
    remaining: { attackers: avgUnits((r) => r.attackers, ctx.start.attackers), defenders: avgUnits((r) => r.defenders, ctx.start.defenders) },
    roundStats: averageRoundStats(runs),
    dsWins,
  }
  const avgCaptured = settings.corrected ? mul(parsed.reduce((a, p) => add(a, p.plunder.captured), res()), 1 / n) : undefined
  const average = postprocess(ctx, avgRaw, avgCaptured)

  const pick = (score: (p: ParsedResult) => number, better: (a: number, b: number) => boolean) =>
    parsed.reduce((best, p) => (better(score(p), score(best)) ? p : best), parsed[0])
  const gt = (a: number, b: number) => a > b
  const lt = (a: number, b: number) => a < b

  return {
    average,
    bestAtk: pick((p) => total(p.profit.atk), gt),
    worstAtk: pick((p) => total(p.profit.atk), lt),
    bestDef: pick((p) => total(p.profit.def), gt),
    worstDef: pick((p) => total(p.profit.def), lt),
    moreDebris: pick((p) => total(p.debris.total), gt),
    millis: meta.millis,
    workers: meta.workers,
    remoteWorkers: meta.remoteWorkers ?? 0,
    remoteRuns: meta.remoteRuns ?? 0,
    auto: meta.auto ?? false,
    precision,
    ...(meta.scale ? { scale: meta.scale } : {}),
  }
}

const unitsOf = (fleets: Units[]) => fleets.reduce((a, u) => a + Object.values(u).reduce((b, n) => b + n, 0), 0)

/**
 * The full-size runs of a scaled fight (one, or two when the server has a battle worker) as a
 * result of their own, and whether the scaled average agrees with their average: the same
 * outcome, rounds within one, and each side's survivors within 2% of that side's start.
 */
export function fullCheck(runs: BattleRun[], average: ParsedResult, w: Wave, s: ServerSettings, settings: SimSettings): ParsedResult & { agrees: boolean; runs: number } {
  const one = aggregate(runs, w, s, settings, { millis: 0, workers: 0 }).average
  const close = (side: 'attackers' | 'defenders') => {
    const start = unitsOf(average.remaining[side]) + unitsOf(average.lost[side])
    return Math.abs(unitsOf(one.remaining[side]) - unitsOf(average.remaining[side])) <= 0.02 * start
  }
  const agrees = one.outcome === average.outcome && Math.abs(one.rounds - average.rounds) <= 1 && close('attackers') && close('defenders')
  return { ...one, agrees, runs: runs.length }
}

/** Recyclers needed to collect `debris` with the sender's recycler cargo. */
export function recyclersNeeded(debris: Res, f: Fleet, s: ServerSettings): number {
  const rc = cargoOf(209, f.player, s)
  return rc ? Math.ceil(mcd(debris) / rc) : 0
}

/**
 * Debris a recycler fleet collects from a field with the given capacity. The capacity is
 * split evenly across the resource types still in the field; capacity a type cannot use
 * (because less of it is left) is redistributed to the others.
 */
export function collectDebris(field: Res, capacity: number): Res {
  const left = { metal: field.metal, crystal: field.crystal, deuterium: field.deuterium }
  const got = { metal: 0, crystal: 0, deuterium: 0 }
  let cap = Math.max(0, capacity)
  for (let pass = 0; pass < 3 && cap > 0; pass++) {
    const kinds = (Object.keys(left) as (keyof typeof left)[]).filter((k) => left[k] > 0)
    if (!kinds.length) break
    const share = cap / kinds.length
    for (const k of kinds) {
      const x = Math.min(left[k], share)
      got[k] += x
      left[k] -= x
      cap -= x
    }
  }
  return res(Math.floor(got.metal), Math.floor(got.crystal), Math.floor(got.deuterium))
}

export interface RecyclerHarvest {
  label: string
  side: 'atk' | 'def'
  index: number
  recyclers: number
  /** Seconds until arrival. */
  duration: number
  capacity: number
  collected: Res
}

/**
 * Planned recyclers of all fleets collecting from the remaining debris field, in arrival
 * order (earlier fleets collect first; ties keep attackers before defenders).
 */
export function recyclerHarvests(w: Wave, field: Res, s: ServerSettings): { fleets: RecyclerHarvest[]; left: Res } {
  const target = w.defenders[0].origin
  const fleets: RecyclerHarvest[] = []
  const add = (side: 'atk' | 'def', list: Fleet[]) =>
    list.forEach((f, index) => {
      if (!f.recyclers) return
      const flight = recyclerFlight(f, target, s)
      fleets.push({ label: `${side === 'atk' ? 'A' : 'D'}${index + 1}`, side, index, recyclers: f.recyclers, duration: flight.duration, capacity: flight.cargo, collected: res() })
    })
  add('atk', w.attackers)
  add('def', w.defenders)
  fleets.sort((a, b) => a.duration - b.duration)
  let left: Res = { ...field, food: 0 }
  for (const h of fleets) {
    h.collected = collectDebris(left, h.capacity)
    left = clampRes(sub(left, h.collected))
  }
  return { fleets, left }
}
