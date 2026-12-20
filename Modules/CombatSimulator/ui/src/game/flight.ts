// Distance, flight time and fuel.

import type { Coords, Fleet } from './model'
import type { ServerSettings } from './settings'
import { jsRound } from './resources'
import { speedOf, fuelOf, cargoOf } from './stats'
import { fights, isShip } from './units'

/** Systems skipped on the way (empty/inactive), when the server allows skipping. */
export function skippedSystems(a: Coords, s: ServerSettings): number {
  return (s.fleetIgnoreEmptySystems ? a.emptySystems || 0 : 0) + (s.fleetIgnoreInactiveSystems ? a.inactiveSystems || 0 : 0)
}

export function distance(a: Coords, b: Coords, s: ServerSettings, skip = 0): number {
  if (!a.galaxy || !a.system || !a.position || !b.galaxy || !b.system || !b.position) return 0
  if (a.galaxy !== b.galaxy) {
    let d = Math.abs(a.galaxy - b.galaxy)
    if (s.donutGalaxy && d > s.galaxies / 2) {
      d = Math.abs(s.galaxies - Math.max(a.galaxy, b.galaxy) + Math.min(a.galaxy, b.galaxy)) || 1
    }
    return 20000 * d
  }
  if (a.system !== b.system) {
    let d = Math.abs(a.system - b.system)
    if (s.donutSystem && d > s.systems / 2) d = Math.abs(s.systems - Math.max(a.system, b.system) + Math.min(a.system, b.system))
    // Skipped systems never reduce the distance below the base system distance.
    return 2700 + 95 * Math.max(0, d - skip)
  }
  if (a.position !== b.position) return 1000 + 5 * Math.abs(a.position - b.position)
  return 5
}

/** Flight duration in seconds. */
export function flightTime(dist: number, percent: number, speed: number, uniSpeed: number): number {
  if (!dist || !speed) return 0
  return jsRound((10 + (3500 / (0.01 * percent)) * Math.sqrt((10 * dist) / speed)) / uniSpeed)
}

/** Deuterium used by `count` ships of one type. */
export function consumption(dist: number, duration: number, shipSpeed: number, uniSpeed: number, count: number, fuelPerUnit: number): number {
  if (!dist || !duration || !count || !shipSpeed) return 0
  const sv = (35000 / (duration * uniSpeed - 10)) * Math.sqrt((10 * dist) / shipSpeed)
  const base = Math.max(1, jsRound(fuelPerUnit * count))
  return jsRound(((base * dist) / 35000) * (sv / 10 + 1) ** 2)
}

// Moon destruction (mission 9) since OGame 12.9.0 (26 March 2026, all live servers): "Death
// Stars sent on a Moon Destruction mission will now travel at a speed of 310, which corresponds
// to 1x universe speed with Hyperspace Drive level 7." The speed is fixed: the universe fleet
// speed, drive techs, class and lifeform speed bonuses do not change it. Checked against the
// game: 2,985 distance at 100% takes 9:32:35 (34,355 s) on a war speed x4 universe.
// Assumed, not confirmed by the game:
//  - the speed setting (10-100%) still applies like on any other flight;
//  - other ships flying with the deathstars: the fleet flies at min(310, the slowest other
//    ship's normal speed), still at universe speed x1 (every other ship flies at least 2,000
//    even without drive techs, so in practice it is always 310);
//  - the flight home takes as long as the flight there.
export const MOON_DESTRUCTION = 9
export const MOON_DESTRUCTION_SPEED = 310
const MOON_DESTRUCTION_SINCE = [12, 9, 0]

/**
 * Whether the universe has the fixed moon destruction speed: game version 12.9.0 or later
 * ("13.0.1-r2hf"). An unknown version counts as yes: every live server runs it.
 */
export function fixedMoonDestruction(s: Pick<ServerSettings, 'version'>): boolean {
  const m = /^\s*(\d+)\.(\d+)(?:\.(\d+))?/.exec(String(s.version ?? ''))
  if (!m) return true
  const v = [Number(m[1]), Number(m[2]), Number(m[3] ?? 0)]
  for (let i = 0; i < 3; i++) if (v[i] !== MOON_DESTRUCTION_SINCE[i]) return v[i] > MOON_DESTRUCTION_SINCE[i]
  return true
}

export interface FlightSpeed {
  /** Fleet speed: the slowest ship's (or the fixed moon destruction speed). */
  speed: number
  /** Universe fleet speed factor the duration is divided by. */
  uni: number
  /** The fixed moon destruction rule applies. */
  fixed: boolean
}

/**
 * Speed and universe factor a flight's duration uses. `speeds`: each ship type's normal speed
 * (id -> speed); `uni`: the mission's universe fleet speed (war, holding or peaceful). Null:
 * no ship that flies. A moon destruction without known ships counts as deathstars only.
 */
export function flightSpeed(mission: number, speeds: Record<number, number>, uni: number, s: Pick<ServerSettings, 'version'>): FlightSpeed | null {
  if (mission === MOON_DESTRUCTION && fixedMoonDestruction(s)) {
    const others = Object.entries(speeds).filter(([id, v]) => Number(id) !== 214 && v > 0).map(([, v]) => v)
    return { speed: Math.min(MOON_DESTRUCTION_SPEED, ...others), uni: 1, fixed: true }
  }
  const all = Object.values(speeds).filter((v) => v > 0)
  return all.length ? { speed: Math.min(...all), uni, fixed: false } : null
}

export interface FlightInfo {
  distance: number
  /** Seconds. */
  duration: number
  fuel: number
  cargo: number
  slowest: number
}

const noFlight: FlightInfo = { distance: 0, duration: 0, fuel: 0, cargo: 0, slowest: 0 }

/**
 * Flight of a fleet's ships to the target (D1). `holding` selects the ACS-defend universe
 * speed for the duration; fuel always uses the war speed (as in the game's fuel formula).
 * `mission` 9 (moon destruction) flies at the fixed speed (see above).
 */
export function fleetFlight(f: Fleet, target: Coords, s: ServerSettings, holding: boolean, mission = 1): FlightInfo {
  const ids = Object.keys(f.ships).map(Number).filter((id) => f.ships[id] > 0 && isShip(id) && fights(id))
  const cargo = ids.reduce((a, id) => a + cargoOf(id, f.player, s) * f.ships[id], 0)
  const speeds: Record<number, number> = {}
  for (const id of ids) speeds[id] = speedOf(id, f.player, s)
  const fs = Object.values(speeds).some((v) => v > 0) ? flightSpeed(mission, speeds, holding ? s.speedFleetHolding : s.speedFleetWar, s) : null
  if (!fs) return { ...noFlight, cargo }
  const dist = distance(f.origin, target, s, skippedSystems(f.origin, s))
  const duration = flightTime(dist, f.speed, fs.speed, fs.uni)
  // Fuel of a fixed-speed moon destruction is not confirmed: the game's formula with its
  // duration at universe speed x1 (nothing shows it yet; the moon modal shows the duration).
  const fuelUni = fs.fixed ? 1 : s.speedFleetWar
  // A flight with ships costs at least 1 deuterium (FleetMissionService::calculateConsumption).
  const fuel = Math.max(1, ids.reduce((a, id) => a + consumption(dist, duration, speeds[id], fuelUni, f.ships[id], fuelOf(id, f.player, s)), 0))
  return { distance: dist, duration, fuel, cargo, slowest: fs.speed }
}

/** Flight of the fleet's planned recyclers to the target (debris field). */
export function recyclerFlight(f: Fleet, target: Coords, s: ServerSettings): FlightInfo {
  if (!f.recyclers) return noFlight
  const speed = speedOf(209, f.player, s)
  // Recyclers start from the fleet's origin unless a separate origin was set.
  const origin = f.recyclersOrigin.galaxy ? f.recyclersOrigin : f.origin
  const dist = distance(origin, target, s, skippedSystems(origin, s))
  const duration = flightTime(dist, f.recyclersSpeed, speed, s.speedFleetWar)
  return {
    distance: dist,
    duration,
    fuel: consumption(dist, duration, speed, s.speedFleetWar, f.recyclers, fuelOf(209, f.player, s)),
    cargo: cargoOf(209, f.player, s) * f.recyclers,
    slowest: speed,
  }
}

/** IPM flight time in seconds (0 when out of the same galaxy or coords are incomplete). */
export function ipmFlightTime(a: Coords, b: Coords, s: ServerSettings): number {
  if (!a.galaxy || !a.system || !b.galaxy || !b.system || a.galaxy !== b.galaxy) return 0
  return jsRound((30 + 60 * ipmSystems(a, b, s)) / s.speedFleetWar)
}

/** Donut-wrapped system distance for missiles, minus skipped systems. */
export function ipmSystems(a: Coords, b: Coords, s: ServerSettings): number {
  let d = Math.abs(a.system - b.system)
  if (s.donutSystem && d > s.systems / 2) d = Math.abs(s.systems - Math.max(a.system, b.system) + Math.min(a.system, b.system))
  return Math.max(0, d - skippedSystems(a, s))
}

/** IPM range in systems: 5 × impulse drive − 1. */
export const ipmRange = (impulse: number) => Math.max(0, 5 * impulse - 1)

export function formatDuration(seconds: number): string {
  const h = Math.floor(seconds / 3600)
  const m = Math.floor((seconds % 3600) / 60)
  const sec = seconds % 60
  return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}:${String(sec).padStart(2, '0')}`
}
