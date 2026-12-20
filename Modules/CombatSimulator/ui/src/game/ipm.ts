// Interplanetary missile simulator.
//
// Missiles are allocated per target row. Each IPM that reaches its row deals `power`
// damage against the target's hull (shields are ignored). Anti-ballistic missiles
// intercept incoming IPMs 1:1 before any damage is dealt; the interception is applied to
// the rows in allocation order.

import type { Player } from './model'
import { add, mul, res, type Res } from './resources'
import type { ServerSettings } from './settings'
import { combatLevel } from './stats'
import { costOf, DEFENSES, UNITS } from './units'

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

/**
 * The game's missile attack (MissileMission): each missile hits with its base attack x (1 + 10% x weapons technology,
 * extra combat levels included, no lifeform bonus); a defence unit takes its structural integrity x (1 + 10% x armour
 * technology) / 10. The game pools the missiles' power over the defence in its target order; here each row gets the
 * missiles set for it.
 */
export function simulateIpm(rows: IpmRow[], attacker: Player, defender: Player, abm: number, s: ServerSettings): IpmResult {
  void s
  const power = UNITS[503].weapon * (1 + 0.1 * combatLevel(attacker, 109))
  const needed: Record<number, number> = {}
  const remaining: Record<number, number> = {}
  let sent = 0
  let interceptLeft = abm
  let atkCost = res()
  let defLoss = res()

  for (const row of rows.filter((r) => DEFENSES.includes(r.id))) {
    const hull = (UNITS[row.id].structural_integrity * (1 + 0.1 * combatLevel(defender, 111))) / 10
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
