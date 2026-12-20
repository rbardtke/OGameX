// Interplanetary missile simulator.
//
// Missiles are allocated per target row. Each IPM that reaches its row deals `power`
// damage against the target's hull (shields are ignored). Anti-ballistic missiles
// intercept incoming IPMs 1:1 before any damage is dealt; the interception is applied to
// the rows in allocation order.

import type { Player } from './model'
import { add, mul, res, type Res } from './resources'
import type { ServerSettings } from './settings'
import { statsOf } from './stats'
import { costOf, DEFENSES } from './units'

export interface IpmRow {
  id: number
  count: number
  missiles: number
}

export interface IpmResult {
  power: number
  /** Missiles needed to destroy each row completely. */
  needed: Record<number, number>
  totalNeeded: number
  intercepted: number
  remaining: Record<number, number>
  atkCost: Res
  defLoss: Res
}

export function simulateIpm(rows: IpmRow[], attacker: Player, defender: Player, abm: number, s: ServerSettings): IpmResult {
  const power = statsOf(503, attacker, s).weapon
  const needed: Record<number, number> = {}
  const remaining: Record<number, number> = {}
  let sent = 0
  let interceptLeft = abm
  let atkCost = res()
  let defLoss = res()

  for (const row of rows.filter((r) => DEFENSES.includes(r.id))) {
    const hull = statsOf(row.id, defender, s).hull
    needed[row.id] = row.count ? Math.ceil((row.count * hull) / power) : 0
    const fired = Math.max(0, Math.floor(row.missiles))
    sent += fired
    const blocked = Math.min(interceptLeft, fired)
    interceptLeft -= blocked
    const hits = fired - blocked
    const destroyed = Math.min(row.count, Math.floor((hits * power) / hull))
    remaining[row.id] = row.count - destroyed
    defLoss = add(defLoss, costOf(row.id, destroyed))
  }
  atkCost = mul(costOf(503), sent)
  const intercepted = abm - interceptLeft
  // ABMs used for interception are lost too.
  defLoss = add(defLoss, costOf(502, intercepted))

  return {
    power,
    needed,
    totalNeeded: Object.values(needed).reduce((a, n) => a + n, 0) + abm,
    intercepted,
    remaining,
    atkCost,
    defLoss,
  }
}
