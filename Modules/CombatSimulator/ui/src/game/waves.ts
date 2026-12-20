// Waves: build the next wave from a simulated one.

import { clonePlayer, newFleet, newWave, type Fleet, type Wave } from './model'
import { applyFleetImport, parseCombatInformation } from './imports'
import { add, res, sub, type Res } from './resources'
import { repairQuota, type ParsedResult } from './results'
import type { ServerSettings } from './settings'
import { allowedIn } from './units'
import { nextIndex } from './anomaly'

function carryFleet(f: Fleet, remaining: Record<number, number>, side: 'atk' | 'def', index: number): Fleet {
  const next = newFleet(clonePlayer(f.player))
  next.origin = { ...f.origin }
  next.recyclersOrigin = { ...f.origin }
  for (const [k, n] of Object.entries(remaining)) if (n > 0 && allowedIn(+k, side, index)) next.ships[+k] = n
  next.shadow = { ...next.ships }
  next.importLabel = f.importLabel
  // The same player in the next wave (the ACS split adds up waves by player name).
  next.owner = f.owner
  return next
}

export function nextWave(w: Wave, s: ServerSettings): Wave {
  const r = w.results?.[w.selected]
  if (!r) throw new Error('simulate this wave first')
  const next = newWave()
  if (w.anomaly) {
    // Orion: the own fleets keep fighting with their survivors; the next NPC wave attacks.
    // The next wave not skipped: the fleet holds on through the skipped ones.
    const index = nextIndex(w.anomaly)
    const ci = index === null ? undefined : w.anomaly.waves[index]
    if (index === null || !ci) throw new Error('no more waves')
    next.anomaly = { ...w.anomaly, index }
    const npc = newFleet(clonePlayer(w.attackers[0].player))
    applyFleetImport(npc, parseCombatInformation(ci, 'atk', 0), w.attackers[0].importLabel ?? 'NPC')
    next.attackers = [npc]
    next.defenders = w.defenders.map((f, j) => carryFleet(f, r.remaining.defenders[j] ?? {}, 'def', j))
    return next
  }
  next.attackers = w.attackers.map((f, i) => carryFleet(f, r.remaining.attackers[i] ?? {}, 'atk', i))
  next.defenders = w.defenders.map((f, j) => carryFleet(f, r.remaining.defenders[j] ?? {}, 'def', j))

  const d1 = next.defenders[0]
  const prevD1 = w.defenders[0]
  // ABMs never fight; carry them over unchanged.
  if (prevD1.ships[502]) d1.ships[502] = prevD1.ships[502]
  // Rebuild destroyed defense.
  const q = repairQuota(s, prevD1.player.engineer)
  for (const [k, n] of Object.entries(r.lost.defenders[0] ?? {})) {
    const id = +k
    if (id >= 400 && id <= 500) d1.ships[id] = (d1.ships[id] ?? 0) + Math.floor(n * q)
  }
  d1.shadow = { ...d1.ships }

  next.resources = sub(w.resources, r.plunder.captured)
  next.plunder = Math.trunc(w.plunder)
  return next
}

/** Sums of each completed wave's selected result. */
export interface WavesTotal {
  waves: number
  profit: { atk: Res; def: Res }
  losses: { atk: Res; def: Res }
  debris: Res
  plunder: Res
}

export function wavesTotal(waves: Wave[]): WavesTotal {
  const t: WavesTotal = { waves: 0, profit: { atk: res(), def: res() }, losses: { atk: res(), def: res() }, debris: res(), plunder: res() }
  for (const w of waves) {
    const r: ParsedResult | undefined = w.results?.[w.selected]
    if (!r) continue
    t.waves++
    t.profit.atk = add(t.profit.atk, r.profit.atk)
    t.profit.def = add(t.profit.def, r.profit.def)
    t.losses.atk = add(t.losses.atk, r.losses.atk)
    t.losses.def = add(t.losses.def, r.losses.def)
    t.debris = add(t.debris, r.debris.total)
    t.plunder = add(t.plunder, r.plunder.captured)
  }
  return t
}
