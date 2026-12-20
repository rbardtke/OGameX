// Settling who owes whom: integer shares and transfers.

import { res, type Res } from './resources'

export const RES_KEYS = ['metal', 'crystal', 'deuterium', 'food'] as const
export type ResKey = (typeof RES_KEYS)[number]

/**
 * Split an integer `amount` into integers in proportion to `weights` that add up to `amount`
 * exactly (largest remainder; ties go to the earlier index). Weights may be negative as long as
 * they add up to more than zero (a player whose share is a payment). Weights adding up to zero
 * or less split equally.
 */
export function apportion(amount: number, weights: number[]): number[] {
  const n = weights.length
  if (!n) return []
  const w = weights.map((x) => (Number.isFinite(x) ? x : 0))
  const sum = w.reduce((a, b) => a + b, 0)
  const share = sum > 0 ? w.map((x) => x / sum) : w.map(() => 1 / n)
  const whole = Math.round(amount)
  const exact = share.map((s) => s * whole)
  const out = exact.map(Math.floor)
  let left = whole - out.reduce((a, b) => a + b, 0)
  const order = exact.map((x, i) => ({ i, frac: x - Math.floor(x) })).sort((a, b) => b.frac - a.frac || a.i - b.i)
  for (let k = 0; left > 0; k = (k + 1) % n, left--) out[order[k].i]++
  return out
}

/** One transport: `from` sends `res` to `to` (player indices). */
export interface Transfer {
  from: number
  to: number
  res: Res
}

/**
 * Transfers that bring every player's balance to zero. `balance[i]` is what player i holds
 * beyond their share (positive: pays, negative: receives); every resource must add up to zero.
 *
 * Every resource is settled on its own: payers in one fixed order (the most owed value first,
 * `value` weighs the resources) pay receivers in one fixed order (the most due value first).
 * A resource needs at most (payers + receivers − 1) payments, and since every resource walks
 * the same order, payments between the same two players line up and merge into one transport.
 */
export function settle(balance: Res[], value: Res = res(1, 1, 1, 1)): Transfer[] {
  const worth = (b: Res) => RES_KEYS.reduce((a, k) => a + b[k] * value[k], 0)
  const order = balance.map((b, i) => ({ i, v: worth(b) })).sort((a, b) => b.v - a.v || a.i - b.i).map((x) => x.i)
  const pairs = new Map<string, Transfer>()
  for (const k of RES_KEYS) {
    const left = balance.map((b) => Math.round(b[k]))
    const payers = order.filter((i) => left[i] > 0)
    const receivers = [...order].reverse().filter((i) => left[i] < 0)
    let p = 0
    let r = 0
    while (p < payers.length && r < receivers.length) {
      const from = payers[p]
      const to = receivers[r]
      const x = Math.min(left[from], -left[to])
      left[from] -= x
      left[to] += x
      const key = `${from}>${to}`
      const t = pairs.get(key) ?? { from, to, res: res() }
      t.res[k] += x
      pairs.set(key, t)
      if (!left[from]) p++
      if (!left[to]) r++
    }
  }
  return [...pairs.values()].sort((a, b) => a.from - b.from || a.to - b.to)
}
