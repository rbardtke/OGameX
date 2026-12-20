// ACS profit split: what every player of a side (the attackers, or the defenders) spent and brought home, each player's fair share, and
// the transfers that settle it.

import { PlayerClass, type Fleet, type Wave } from './model'
import { add, floorRes, mul, res, roundRes, sub, total, type Res } from './resources'
import { fleetFlight, recyclerFlight } from './flight'
import { recyclerHarvests, repairQuota, type ParsedResult } from './results'
import type { ServerSettings, SimSettings } from './settings'
import { cargoOf } from './stats'
import { costOf } from './units'
import { apportion, RES_KEYS, settle, type Transfer } from './settle'

/** One player of the ACS: what they spent and what they brought home. */
export interface SplitPlayer {
  name: string
  /** OGame player id, when the player comes from reports. */
  id?: number
  /** Value of the ships the player lost. */
  lost: Res
  /** Value of the player's ships repaired from their wreckfield (Generals only). */
  wreck: Res
  /** Deuterium the player's fleets and recyclers burnt. */
  fuel: number
  /** Plunder the player's fleets carried home. */
  plunder: Res
  /** Debris the player's recyclers and Reapers collected. */
  debris: Res
  /** Value of the fleet the player sent (weight of the split by fleet). */
  sent: number
  /** Own weight for the custom split. */
  weight: number
  /** Takes a share of the profit. Off: only gets their costs back (a recycling helper, say). */
  share: boolean
}

export const newSplitPlayer = (name: string): SplitPlayer => ({
  name,
  lost: res(),
  wreck: res(),
  fuel: 0,
  plunder: res(),
  debris: res(),
  sent: 0,
  weight: 1,
  share: true,
})

/** Split `x` per resource in proportion to `weights`, in whole units that add up exactly. */
export function spread(x: Res, weights: number[]): Res[] {
  const out = weights.map(() => res())
  for (const k of RES_KEYS) apportion(x[k], weights).forEach((v, i) => (out[i][k] = v))
  return out
}

function playerFor(players: SplitPlayer[], byName: Map<string, SplitPlayer>, name: string): SplitPlayer {
  let p = byName.get(name)
  if (!p) {
    p = newSplitPlayer(name)
    byName.set(name, p)
    players.push(p)
  }
  return p
}

export const shipValue = (ships: Record<number, number>) => Object.entries(ships).reduce((a, [k, m]) => a + (m > 0 && +k < 400 ? total(costOf(+k, m)) : 0), 0)

/** The side of the fight a split is for: the attackers, or the defenders (an ACS defend). */
export type SplitSide = 'atk' | 'def'

/** What one side of a result brought home, by player, and where the rest of the debris went. */
export interface WaveSplit {
  players: SplitPlayer[]
  /** Debris no planned recycler collected (for the user to give to someone). */
  field: Res
  /** Debris the other side's planned recyclers collected. */
  other: Res
}

/**
 * The players of one side of a simulated wave and what each spent and brought home, from one
 * result (average, best, …). Fleets with the same owner name are one player; unnamed fleets are
 * A1..An (D1..Dn). Plunder is shared out by each attacking fleet's free cargo after its Reapers
 * took their debris, Reaper debris by Reaper cargo, the remaining field by the planned recyclers
 * in arrival order. Defenders: the planet owner flies nothing and gets the Advanced Recycling
 * Plant's debris; lost defence counts only as far as it is not rebuilt; plunder is not counted.
 * Every amount is in whole units and the shares add up to the result's totals exactly.
 */
export function playersFromWave(w: Wave, r: ParsedResult, s: ServerSettings, settings: Pick<SimSettings, 'corrected'>, side: SplitSide = 'atk'): WaveSplit {
  const target = w.defenders[0].origin
  const atk = side === 'atk'
  const fleets = atk ? w.attackers : w.defenders
  const remaining = atk ? r.remaining.attackers : r.remaining.defenders
  const lost = atk ? r.lost.attackers : r.lost.defenders
  const reaperOwner = (f: Fleet) => !settings.corrected || f.player.playerClass === PlayerClass.General
  const reaperCargo = fleets.map((f, i) => (reaperOwner(f) ? cargoOf(218, f.player, s) * (remaining[i]?.[218] ?? 0) : 0))
  const reapers = spread(r.reapers[side], reaperCargo)
  let plunder = fleets.map(() => res())
  if (atk) {
    const cargo = fleets.map((f, i) => {
      const units = remaining[i] ?? {}
      const c = Object.entries(units).reduce((a, [k, m]) => a + cargoOf(+k, f.player, s) * m, 0)
      return Math.max(0, c - total(reapers[i]))
    })
    plunder = spread(r.plunder.captured, cargo)
  }

  const harvest = recyclerHarvests(w, r.debris.remaining, s)
  const debris = fleets.map(() => res())
  let other = res()
  for (const h of harvest.fleets) {
    if (h.side === side) debris[h.index] = add(debris[h.index], h.collected)
    else other = add(other, h.collected)
  }
  if (!atk) debris[0] = add(debris[0], r.debris.arp)

  const players: SplitPlayer[] = []
  const byName = new Map<string, SplitPlayer>()
  const fuel = new Map<SplitPlayer, number>()
  fleets.forEach((f, i) => {
    const p = playerFor(players, byName, f.owner?.trim() || `${atk ? 'A' : 'D'}${i + 1}`)
    const keep = 1 - repairQuota(s, f.player.engineer)
    for (const [k, m] of Object.entries(lost[i] ?? {})) p.lost = add(p.lost, roundRes(+k > 400 ? mul(costOf(+k, m), keep) : costOf(+k, m)))
    // The planet owner flies nothing; ACS defenders fly at the holding speed.
    const flight = atk ? fleetFlight(f, target, s, false).fuel : i === 0 ? 0 : fleetFlight(f, target, s, true).fuel
    fuel.set(p, (fuel.get(p) ?? 0) + flight + recyclerFlight(f, target, s).fuel)
    for (const e of Object.values(r.wreckfield[side][i] ?? {})) p.wreck = add(p.wreck, e.resources)
    p.plunder = add(p.plunder, plunder[i])
    p.debris = add(add(p.debris, reapers[i]), debris[i])
    p.sent += shipValue(f.ships)
  })
  for (const [p, f] of fuel) p.fuel = Math.round(f)
  // Whole units, like everything else (a recycling plant leaves fractions in the field).
  return { players, field: floorRes(harvest.left), other }
}

/**
 * The side a split is most likely wanted for: the one with more players (an ACS attack, or an
 * ACS defend against a lone attacker); the attackers when both have as many.
 */
export function defaultSide(w: Wave): SplitSide {
  const names = (fleets: Fleet[], p: string) => new Set(fleets.map((f, i) => f.owner?.trim() || `${p}${i + 1}`)).size
  return names(w.defenders, 'D') > names(w.attackers, 'A') ? 'def' : 'atk'
}

/**
 * The players of several waves added up by name (a raid of several waves split once at the
 * end). The fleet a player sent is the largest one of any wave, not the sum of the waves.
 */
export function mergePlayers(lists: SplitPlayer[][]): SplitPlayer[] {
  const out: SplitPlayer[] = []
  const byName = new Map<string, SplitPlayer>()
  for (const list of lists) {
    for (const q of list) {
      const p = playerFor(out, byName, q.name)
      p.lost = add(p.lost, q.lost)
      p.wreck = add(p.wreck, q.wreck)
      p.fuel += q.fuel
      p.plunder = add(p.plunder, q.plunder)
      p.debris = add(p.debris, q.debris)
      p.sent = Math.max(p.sent, q.sent)
    }
  }
  return out
}

/** Where the split's players come from: a wave, all waves, a combat report. */
export interface SplitSource {
  key: string
  label: string
  /** `fieldTo`: the player who collects the debris left in the field, −1 for nobody. */
  load: (side: SplitSide) => { players: SplitPlayer[]; field: Res; fieldTo: number }
}

/**
 * The split of the simulated waves for one side: each wave's selected result, by player and
 * added up. Debris no planned recycler collects goes to the side's first player when nobody on
 * that side planned recyclers (the profit counts the whole field for each side), else to nobody.
 */
export function splitFromWaves(waves: Wave[], s: ServerSettings, settings: Pick<SimSettings, 'corrected'>, side: SplitSide = 'atk'): { players: SplitPlayer[]; field: Res; fieldTo: number } {
  const parts = waves.flatMap((w) => {
    const r = w.results?.[w.selected]
    return r ? [playersFromWave(w, r, s, settings, side)] : []
  })
  const planned = waves.some((w) => (side === 'atk' ? w.attackers : w.defenders).some((f) => f.recyclers > 0))
  return { players: mergePlayers(parts.map((p) => p.players)), field: parts.reduce((a, p) => add(a, p.field), res()), fieldTo: planned ? -1 : 0 }
}

// --- the split -------------------------------------------------------------------------------

export type SplitMethod = 'equal' | 'sent' | 'custom'

export interface SplitOptions {
  /** How the profit (or loss) after the refunds is shared. */
  method: SplitMethod
  /** Refund every player's ship losses (less what their wreckfield repairs) first. */
  refundLosses: boolean
  /** Refund every player's fuel first. */
  refundFuel: boolean
  /**
   * `resource`: every resource is split on its own (what the other split tools do).
   * `mix`: shares are valued at the trade rate and paid in the mix of resources the raid brought
   * home, so nobody pays a resource the raid did not gain.
   */
  payout: 'resource' | 'mix'
  /** Trade rate metal : crystal : deuterium, e.g. 3 : 2 : 1. */
  rate: { metal: number; crystal: number; deuterium: number }
}

export const DEFAULT_SPLIT_OPTIONS: SplitOptions = {
  method: 'equal',
  refundLosses: true,
  refundFuel: true,
  payout: 'resource',
  rate: { metal: 3, crystal: 2, deuterium: 1 },
}

/** Value of one unit of each resource in metal at the trade rate (food counts as metal). */
export function unitValue(rate: SplitOptions['rate']): Res {
  const v = (x: number) => (x > 0 ? rate.metal / x : 0)
  return res(1, v(rate.crystal), v(rate.deuterium), 1)
}

export const worth = (x: Res, value: Res) => RES_KEYS.reduce((a, k) => a + x[k] * value[k], 0)

export interface SplitRow {
  /** Brought home: plunder + debris. */
  held: Res
  /** Spent: ship losses less wreckfield repairs, and fuel. */
  spent: Res
  /** Costs refunded before the profit is shared. */
  refund: Res
  /** Share of the profit after the refunds, in percent. */
  share: number
  /** What the player should end up with: refund + share of the profit. */
  due: Res
  /** What the player ends up with after the split, less what they spent. */
  result: Res
  /** Held − due: positive sends, negative receives. */
  balance: Res
}

export interface SplitResult {
  rows: SplitRow[]
  /** Brought home by everyone. */
  held: Res
  /** Spent by everyone. */
  spent: Res
  /** Profit (or loss) shared after the refunds. */
  pool: Res
  /** Resources the pool is short of while the whole pool is worth something (per-resource payout). */
  short: (keyof Res)[]
  /** The mix payout fell back to per resource: nobody brought anything home. */
  mixFallback: boolean
  transfers: Transfer[]
}

/** Share weights by method; players without a share weigh 0. */
function weightsOf(players: SplitPlayer[], method: SplitMethod): number[] {
  const w = players.map((p) => (!p.share ? 0 : method === 'equal' ? 1 : Math.max(0, method === 'sent' ? p.sent : p.weight)))
  if (w.some((x) => x > 0)) return w
  // No weight at all (no fleet values entered, say): equal among those taking a share.
  const sharing = players.map((p) => (p.share ? 1 : 0))
  return sharing.some((x) => x > 0) ? sharing : players.map(() => 1)
}

export function splitProfit(players: SplitPlayer[], o: SplitOptions): SplitResult {
  const value = unitValue(o.rate)
  const held = players.map((p) => add(p.plunder, p.debris))
  const net = players.map((p) => sub(p.lost, p.wreck))
  const spent = players.map((p, i) => add(net[i], res(0, 0, p.fuel)))
  const refund = players.map((p, i) => add(o.refundLosses ? net[i] : res(), res(0, 0, o.refundFuel ? p.fuel : 0)))
  const sum = (xs: Res[]) => xs.reduce(add, res())
  const H = sum(held)
  const pool = sub(H, sum(refund))
  const weights = weightsOf(players, o.method)
  const wsum = weights.reduce((a, b) => a + b, 0)

  let due: Res[]
  const mixFallback = o.payout === 'mix' && worth(H, value) <= 0
  if (o.payout === 'mix' && !mixFallback) {
    // Each player's due in value, paid out of what was brought home in its own mix.
    const cut = apportion(Math.round(worth(pool, value)), weights)
    const target = refund.map((r, i) => worth(r, value) + cut[i])
    due = spread(H, target)
  } else {
    const cut = spread(pool, weights)
    due = refund.map((r, i) => add(r, cut[i]))
  }
  const rows = players.map((_, i) => ({
    held: held[i],
    spent: spent[i],
    refund: refund[i],
    share: wsum > 0 ? (100 * weights[i]) / wsum : 0,
    due: due[i],
    result: sub(due[i], spent[i]),
    balance: sub(held[i], due[i]),
  }))
  const short = o.payout === 'resource' && worth(pool, value) > 0 ? RES_KEYS.filter((k) => pool[k] < 0) : []
  return { rows, held: H, spent: sum(spent), pool, short, mixFallback, transfers: settle(rows.map((r) => r.balance), value) }
}
