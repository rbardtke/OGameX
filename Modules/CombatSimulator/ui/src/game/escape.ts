// Fleet escape (OGame's "tactical retreat"): the attacked player's fleet flees before the fight
// when the attackers are at least 5 times as strong (3 times with an Admiral, the defender's
// choice). Strength is in points of ships: military ships their cost / 1000, civil ships 25%
// (`ratio_value`), probes, satellites, crawlers and defence nothing; ACS defend fleets count
// for the defender. Deathstars, probes, satellites and crawlers cannot flee, nor can ACS
// defend fleets or defence; they fight alone. Fleeing costs 1.5 times the deuterium of a
// flight at 100% to the neighbouring position, which must be on the planet.
//
// Not decided by the fleets (so the player says whether it applies): the defender has escape
// switched on, is active, has under 500,000 points (it ends with the newbie protection), and
// the fight is not honourable (except in an ACS attack).

import { fleetFlight } from './flight'
import type { Fleet, Wave } from './model'
import type { ServerSettings } from './settings'
import { UNITS } from './units'

/** Escape only protects players below this many points. */
export const ESCAPE_POINTS_LIMIT = 500_000

/** Ships that flee: every ship except deathstars, probes, satellites and crawlers. */
export const canFlee = (id: number) => id >= 200 && id < 300 && id !== 214 && id !== 210 && id !== 212 && id !== 217

/** Points of fleets for the escape ratio. */
export const escapePoints = (fleets: Fleet[]) =>
  Math.floor(fleets.reduce((a, f) => a + Object.entries(f.ships).reduce((b, [k, n]) => b + (+k < 400 && n > 0 ? (UNITS[+k]?.ratio_value ?? 0) * Math.floor(n) : 0), 0), 0))

export interface EscapeCheck {
  atk: number
  def: number
  threshold: 3 | 5
  /** Attackers at least `threshold` times the defenders' points. */
  ratioMet: boolean
  /** The planet owner's ships that would flee. */
  fleeing: Record<number, number>
  /** Deuterium the escape costs (null: D1 has no coordinates) and what is on the planet. */
  deuteriumNeeded: number | null
  deuteriumOnPlanet: number
  /** The fleets and the deuterium allow it (the player's own conditions aside). */
  possible: boolean
}

export function escapeCheck(w: Wave, s: ServerSettings): EscapeCheck {
  const threshold = w.escape?.admiral ? 3 : 5
  const atk = escapePoints(w.attackers)
  const def = escapePoints(w.defenders)
  const d1 = w.defenders[0]
  const fleeing: Record<number, number> = {}
  for (const [k, n] of Object.entries(d1.ships)) if (canFlee(+k) && n > 0) fleeing[+k] = Math.floor(n)
  const o = d1.origin
  let deuteriumNeeded: number | null = null
  if (o.galaxy && o.system && o.position && Object.keys(fleeing).length) {
    const neighbour = { ...o, position: o.position < 15 ? o.position + 1 : o.position - 1 }
    deuteriumNeeded = Math.ceil(1.5 * fleetFlight({ ...d1, ships: fleeing, speed: 100 }, neighbour, s, false).fuel)
  }
  // TacticalRetreatService: from `threshold` times the defenders' points; without defender points any attacker will do.
  const ratioMet = def > 0 ? atk >= threshold * def : atk > 0
  const deuteriumOnPlanet = w.resources.deuterium
  const possible = ratioMet && Object.keys(fleeing).length > 0 && (deuteriumNeeded === null || deuteriumOnPlanet >= deuteriumNeeded)
  return { atk, def, threshold, ratioMet, fleeing, deuteriumNeeded, deuteriumOnPlanet, possible }
}

/** The planet owner's ships that stay out of the fight, if escape is on for the wave and possible. */
export function fledUnits(w: Wave, s: ServerSettings): Record<number, number> | null {
  if (!w.escape?.on) return null
  const c = escapeCheck(w, s)
  return c.possible ? c.fleeing : null
}
