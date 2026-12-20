// Send order for an attack (ACS): which ships each player sends as which fleet, and in which
// order the fleets join.
//
// Attacker fleets fire in the order they joined the ACS, and within a fleet by ascending unit
// id: light fighters first, reapers last. Weak shots bounce off intact shields (below 1% of the
// shield) and only roll explosions on units that are already damaged, so big shots should
// come first: every player splits their fleet into groups, and the heavy groups join first.
//
// How an ACS is sent: fleet #1 starts it and its flight sets the impact. Every other fleet
// joins later at its normal speed and lands with the ACS, as long as its own flight still fits
// into the time left; so the join order is simply the order the players send in. Only the
// starter's speed matters: it must fly at least as long as every other fleet. Delays are done
// separately, with an espionage probe.

import { fleetFlight } from './flight'
import { newId, PlayerClass, type Fleet, type Wave } from './model'
import type { ServerSettings } from './settings'

/** OGame's ACS limits. */
export const ACS_MAX_FLEETS = 16
export const ACS_MAX_PLAYERS = 5
/** One slot stays free for the espionage probe that delays the ACS shortly before impact. */
export const PLAN_MAX_FLEETS = ACS_MAX_FLEETS - 1

/** Ship groups by firing power, strongest first (civil ships go with the last group). */
export const GROUPINGS: Record<2 | 3, number[][]> = {
  2: [
    [214, 218, 213, 211, 215, 207],
    [206, 219, 205, 204],
  ],
  3: [
    [214, 218, 213, 211],
    [215, 207],
    [206, 219, 205, 204],
  ],
}

/** Group keys of each grouping (for labels). */
export const GROUP_KEYS: Record<1 | 2 | 3, string[]> = { 1: ['all'], 2: ['heavy', 'light'], 3: ['heavy', 'medium', 'light'] }

/**
 * Players of the wave's attackers: fleets with the same name belong to one player (in entered
 * order); unnamed fleets are players of their own, called A1, A2, … by their position.
 */
export function playersOf(w: Wave): { of: number[]; names: string[] } {
  const keys: string[] = []
  const names: string[] = []
  const of = w.attackers.map((f, i) => {
    const name = f.owner?.trim() ?? ''
    const key = name ? name.toLowerCase() : `#${i}`
    let p = keys.indexOf(key)
    if (p < 0) {
      p = keys.push(key) - 1
      names.push(name || `A${i + 1}`)
    }
    return p
  })
  return { of, names }
}

export interface PlannedFleet {
  /** Player (index into `playersOf(w).names`). */
  player: number
  /** Group number of this player (0 = strongest). */
  group: number
  fleet: Fleet
  /** Flight duration in seconds at `fleet.speed`. */
  duration: number
  /** Latest launch without delaying the ACS, in seconds after fleet #1 starts it: its own flight
   * must still fit and it must join before the fleets after it. Later still works but delays
   * the ACS by the excess (up to 30% of the remaining flight time). */
  latest?: number
  /** It flies longer than the starter: sent right after #1 it delays the ACS by this much. */
  delays?: number
  /** The starter flies slower so every other fleet can still join. */
  slowed?: boolean
  /** Even sent right after #1 it would delay the ACS by more than 30%: it cannot join. */
  tooFar?: boolean
}

/** Time every joining fleet should at least have to send after fleet #1 starts the ACS. */
export const JOIN_MARGIN = 10
/** A fleet joining an ACS may delay it by at most this share of the remaining flight time. */
export const ACS_MAX_DELAY = 0.3

/** What an espionage probe at one speed setting can do to delay an ACS. */
export interface ProbeDelay {
  speed: number
  /** The probe's flight from the chosen origin, in seconds. */
  flight: number
  /** Largest delay one such probe can cause, and when to send it for that (time left until impact). */
  maxDelay: number
  sendAtMax: number
}

/**
 * Delaying an ACS with an espionage probe: a probe that joins when `R` seconds are left and
 * flies `d` seconds moves the impact by `d - R`, which OGame allows up to 30% of `R`. So one
 * probe delays by at most `d - d / 1.3` (sent when `d / 1.3` is left), about 23% of its flight;
 * slower settings fly longer and can delay more. Every further probe delays again.
 */
export function probeDelays(from: Fleet, target: Wave['defenders'][0]['origin'], s: ServerSettings): ProbeDelay[] {
  return speeds(from)
    .map((speed) => {
      const flight = fleetFlight({ ...from, ships: { 210: 1 }, speed }, target, s, false).duration
      const sendAtMax = Math.ceil(flight / (1 + ACS_MAX_DELAY))
      return { speed, flight, maxDelay: flight - sendAtMax, sendAtMax }
    })
    .filter((p) => p.flight > 0)
}

/** When to send a probe of `flight` seconds to delay by `delay` (time left until impact), or null. */
export function sendForDelay(flight: number, delay: number): number | null {
  const left = flight - delay
  return left > 0 && delay > 0 && delay <= ACS_MAX_DELAY * left ? left : null
}

/** Allowed speed settings of a player, fastest first. */
const speeds = (f: Fleet) => {
  const step = f.player.playerClass === PlayerClass.General ? 5 : 10
  const out: number[] = []
  for (let p = 100; p >= step; p -= step) out.push(p)
  return out
}

/** Fastest speed setting (not above the current one) with a flight of at least `atLeast` seconds. */
function slowTo(f: Fleet, atLeast: number, target: Wave['defenders'][0]['origin'], s: ServerSettings): { speed: number; duration: number } | null {
  for (const p of speeds(f)) {
    if (p > f.speed) continue
    const d = fleetFlight({ ...f, speed: p }, target, s, false).duration
    if (d >= atLeast) return { speed: p, duration: d }
  }
  return null
}

/**
 * Timing of fleets in join order: the first starts the ACS and sets the impact. Each other
 * fleet gets its latest launch without delaying; joining later (or flying longer than the
 * starter) just delays the ACS a little, which is allowed up to 30% of the remaining flight
 * time. Only a fleet that would exceed that even when sent right after #1 makes the starter
 * fly slower; if even that is not possible it is marked tooFar.
 */
export function joinTimes(plan: PlannedFleet[], target: Wave['defenders'][0]['origin'], s: ServerSettings): { plan: PlannedFleet[]; impact: number } {
  if (!plan.length) return { plan, impact: 0 }
  const out = plan.map((p) => ({ ...p, fleet: { ...p.fleet }, slowed: false, tooFar: false }))
  const starter = out[0]
  // Sent right after #1, a fleet delays by duration - impact; at most 30% of the impact.
  const fits = (d: number, impact: number) => d - impact <= ACS_MAX_DELAY * impact
  const longest = Math.max(0, ...out.slice(1).map((p) => p.duration))
  const need = longest + JOIN_MARGIN
  if (out.length > 1 && starter.duration && !fits(longest, starter.duration)) {
    const slower = slowTo(starter.fleet, need, target, s)
    if (slower) {
      starter.fleet.speed = slower.speed
      starter.duration = slower.duration
      starter.slowed = true
    }
  }
  const impact = starter.duration
  // A fleet must also join before every fleet after it: its latest launch is the earliest of
  // its own and theirs.
  let latest = Infinity
  for (let i = out.length - 1; i >= 1; i--) {
    const own = impact - out[i].duration
    out[i].tooFar = !fits(out[i].duration, impact)
    out[i].delays = own < 0 && !out[i].tooFar ? -own : 0
    latest = Math.min(latest, own)
    out[i].latest = Math.max(0, latest)
  }
  return { plan: out, impact }
}

/** A player's fleet split into groups (empty groups are left out). */
function splitFleet(f: Fleet, groups: number[][]): Fleet[] {
  const out: Fleet[] = []
  const last = groups.length - 1
  groups.forEach((ids, g) => {
    const ships: Record<number, number> = {}
    for (const [k, n] of Object.entries(f.ships)) {
      const id = Number(k)
      if (!(n > 0)) continue
      // Unlisted ships (civil ships, colony ships, probes) fly with the last group.
      if (ids.includes(id) || (g === last && !groups.some((list) => list.includes(id)))) ships[id] = n
    }
    if (Object.keys(ships).length) out.push({ ...f, id: newId(), ships, recyclers: 0, shadow: { ...ships } })
  })
  // The fleet's planned recyclers stay with its last group.
  if (out.length) out[out.length - 1].recyclers = f.recyclers
  return out
}

/** Group of a split fleet: the group of its first listed ship type. */
function groupOf(f: Fleet, groups: number[][]): number {
  for (let g = 0; g < groups.length; g++) if (Object.keys(f.ships).some((id) => groups[g].includes(Number(id)))) return g
  return groups.length - 1
}

/**
 * The wave's attackers split into groups, in join order: the heavy fleet with the longest
 * flight starts the ACS (slowed if another fleet flies longer), the other heavy fleets join
 * right after it, then the next group, and so on.
 */
export function planSendOrder(w: Wave, s: ServerSettings, groups: 2 | 3): PlannedFleet[] {
  const target = w.defenders[0].origin
  const players = playersOf(w)
  const planned: PlannedFleet[] = w.attackers.flatMap((f, i) =>
    splitFleet(f, GROUPINGS[groups]).map((fleet) => {
      const group = groupOf(fleet, GROUPINGS[groups])
      return {
        player: players.of[i],
        group,
        fleet: { ...fleet, owner: players.names[players.of[i]], group: GROUP_KEYS[groups][group] },
        duration: fleetFlight(fleet, target, s, false).duration,
      }
    }),
  )
  // Strongest group first; within a group (where the order hardly matters for the fight) the
  // longest flight first, as it has the earliest deadline.
  const ordered = [...planned].sort((a, b) => a.group - b.group || b.duration - a.duration || a.player - b.player)
  // The starter: the strongest group's fleet that needs the least slowing (the longest flight).
  const first = ordered.filter((p) => p.group === ordered[0]?.group).sort((a, b) => b.duration - a.duration)[0]
  return joinTimes(first ? [first, ...ordered.filter((p) => p !== first)] : ordered, target, s).plan
}

/** One fleet per player as entered: the longest flight starts, the others join in entered order. */
export function planAsEntered(w: Wave, s: ServerSettings): PlannedFleet[] {
  const target = w.defenders[0].origin
  const players = playersOf(w)
  const planned = w.attackers.map((fleet, i) => ({ player: players.of[i], group: 0, fleet, duration: fleetFlight(fleet, target, s, false).duration }))
  const first = [...planned].sort((a, b) => b.duration - a.duration)[0]
  return joinTimes(first ? [first, ...planned.filter((p) => p !== first)] : planned, target, s).plan
}

/** Number of fleets a grouping needs (for the ACS limit). */
export const fleetsNeeded = (w: Wave, groups: 2 | 3) => w.attackers.reduce((a, f) => a + splitFleet(f, GROUPINGS[groups]).length, 0)
