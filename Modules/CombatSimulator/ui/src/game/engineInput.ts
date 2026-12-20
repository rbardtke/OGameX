// Build the battle engine input from a wave.

import type { EngineFleet, EngineInput } from '../engine/types'
import { fledUnits } from './escape'
import type { Fleet, Wave } from './model'
import type { ServerSettings } from './settings'
import { statsOf } from './stats'
import { allowedIn, fights, UNITS } from './units'

/** Units of a fleet that take part in combat, with count > 0. */
export function combatUnits(f: Fleet, side: 'atk' | 'def', index: number): Record<number, number> {
  const out: Record<number, number> = {}
  for (const [k, n] of Object.entries(f.ships)) {
    const id = Number(k)
    if (n > 0 && fights(id) && allowedIn(id, side, index)) out[id] = Math.floor(n)
  }
  return out
}

function engineFleet(f: Fleet, side: 'atk' | 'def', index: number, s: ServerSettings, fled?: Record<number, number> | null): EngineFleet {
  const units: EngineFleet['units'] = {}
  for (const [k, n] of Object.entries(combatUnits(f, side, index))) {
    const id = Number(k)
    const amount = n - (fled?.[id] ?? 0)
    if (amount <= 0) continue
    const st = statsOf(id, f.player, s)
    const rapidfire: Record<number, number> = {}
    if (s.rapidFire) for (const [t, n] of Object.entries(UNITS[id].rapidfire_against)) rapidfire[Number(t)] = n
    units[id] = { unit_id: id, amount, attack_power: st.weapon, shield_points: st.shield, hull_plating: st.hull, rapidfire }
  }
  return { fleet_mission_id: index, owner_id: index, units }
}

export function engineInput(w: Wave, s: ServerSettings): EngineInput {
  return {
    attacker_fleets: w.attackers.map((f, i) => engineFleet(f, 'atk', i, s)),
    // Ships that fled (fleet escape) are not in the fight.
    defender_fleets: w.defenders.map((f, i) => engineFleet(f, 'def', i, s, i === 0 ? fledUnits(w, s) : null)),
  }
}
