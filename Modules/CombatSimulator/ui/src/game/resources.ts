// Resource vectors (metal, crystal, deuterium, food). Energy never counts.

export interface Res {
  metal: number
  crystal: number
  deuterium: number
  food: number
}

export const res = (metal = 0, crystal = 0, deuterium = 0, food = 0): Res => ({ metal, crystal, deuterium, food })

export const add = (a: Res, b: Res): Res => res(a.metal + b.metal, a.crystal + b.crystal, a.deuterium + b.deuterium, a.food + b.food)
export const sub = (a: Res, b: Res): Res => res(a.metal - b.metal, a.crystal - b.crystal, a.deuterium - b.deuterium, a.food - b.food)
export const mul = (a: Res, k: number): Res => res(a.metal * k, a.crystal * k, a.deuterium * k, a.food * k)
export const floorRes = (a: Res): Res => res(Math.floor(a.metal), Math.floor(a.crystal), Math.floor(a.deuterium), Math.floor(a.food))
export const roundRes = (a: Res): Res => res(jsRound(a.metal), jsRound(a.crystal), jsRound(a.deuterium), jsRound(a.food))
export const clampRes = (a: Res): Res => res(Math.max(0, a.metal), Math.max(0, a.crystal), Math.max(0, a.deuterium), Math.max(0, a.food))

/** Metal + crystal + deuterium + food. */
export const total = (a: Res): number => a.metal + a.crystal + a.deuterium + a.food
/** Metal + crystal + deuterium (no food). */
export const mcd = (a: Res): number => a.metal + a.crystal + a.deuterium

/** JS Math.round semantics (half toward +infinity), explicit for clarity. */
export function jsRound(x: number): number {
  return Math.floor(x + 0.5)
}

/** round(100 * a / b), 0 when b is 0. */
export function percent(a: number, b: number): number {
  return b ? jsRound((100 * a) / b) : 0
}
