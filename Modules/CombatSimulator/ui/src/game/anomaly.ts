// Orion anomaly waves (the game lists the player's coming waves, see ogamex.ts). The NPC wave is the attacker, the
// own fleet the defender; destroyed NPC ships leave no debris.

import type { CombatInformation } from './imports'

/** A mission's NPC waves on the board (`index` is the wave this board wave fights, from 0). */
export interface AnomalyWaves {
  waves: CombatInformation[]
  index: number
  /** The mission's name as OGame shows it ("Small Pirate Encounter"). */
  name?: string
  /** Waves (indices) not fought: the fleet holds on to the next one (arriving later, say). */
  skip?: number[]
}

export interface AnomalyLink extends AnomalyWaves {
  universe: { community: string; number: number } | null
}

export const MAX_ANOMALY_WAVES = 20

function fromBase64Url(s: string): string {
  const b64 = s.replace(/-/g, '+').replace(/_/g, '/')
  const bin = atob(b64 + '='.repeat((4 - (b64.length % 4)) % 4))
  return new TextDecoder().decode(Uint8Array.from(bin, (c) => c.charCodeAt(0)))
}

export function toBase64Url(s: string): string {
  const bytes = new TextEncoder().encode(s)
  let bin = ''
  for (const b of bytes) bin += String.fromCharCode(b)
  return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '')
}

const count = (v: unknown) => Number.isInteger(v) && (v as number) >= 0 && (v as number) <= 1e12

/** One wave's simulator data, keeping only what a fleet import uses. Null: not a wave. */
function cleanWave(v: unknown): CombatInformation | null {
  if (!v || typeof v !== 'object') return null
  const o = v as Record<string, unknown>
  if (!o.ships || typeof o.ships !== 'object') return null
  const ships: NonNullable<CombatInformation['ships']> = {}
  for (const [k, s] of Object.entries(o.ships as Record<string, unknown>)) {
    const amount = (s as { amount?: unknown } | null)?.amount
    if (!/^\d{3}$/.test(k) || !count(amount)) return null
    ships[k] = { amount: amount as number }
  }
  const researches: Record<string, number> = {}
  for (const [k, l] of Object.entries((o.researches ?? {}) as Record<string, unknown>)) {
    if (/^\d{3}$/.test(k) && Number.isInteger(l) && (l as number) >= 0 && (l as number) <= 100) researches[k] = l as number
  }
  const out: CombatInformation = { researches, ships }
  if (typeof o.coords === 'string' && /^\d{1,2}:\d{1,3}:\d{1,2}$/.test(o.coords)) out.coords = o.coords
  return out
}

/** The `#anomaly=` fragment (without the prefix). Throws on anything malformed. */
export function parseAnomalyLink(fragment: string): AnomalyLink {
  let data: unknown
  try {
    data = JSON.parse(fromBase64Url(fragment))
  } catch {
    throw new Error('broken anomaly link')
  }
  const o = (data ?? {}) as { u?: unknown; i?: unknown; n?: unknown; w?: unknown }
  if (!Array.isArray(o.w) || !o.w.length || o.w.length > MAX_ANOMALY_WAVES) throw new Error('broken anomaly link')
  const waves = o.w.map(cleanWave)
  if (waves.some((w) => !w)) throw new Error('broken anomaly link')
  const index = Number.isInteger(o.i) && (o.i as number) >= 0 && (o.i as number) < waves.length ? (o.i as number) : 0
  const u = typeof o.u === 'string' ? /^([a-z]{2})-(\d{1,4})$/.exec(o.u) : null
  const name = typeof o.n === 'string' ? o.n.trim().slice(0, 60) || undefined : undefined
  return { waves: waves as CombatInformation[], index, name, universe: u ? { community: u[1], number: Number(u[2]) } : null }
}

/** The board's label for an anomaly wave: "Small Pirate Encounter · wave 1 / 2". */
export function anomalyLabel(a: AnomalyWaves, waveWord: string): string {
  return `${a.name ? `${a.name} · ` : ''}${waveWord} ${a.index + 1} / ${a.waves.length}`
}

/** The wave fought after `from` (the board's by default): the next one not skipped; null when none is left. */
export function nextIndex(a: AnomalyWaves, from = a.index): number | null {
  for (let i = from + 1; i < a.waves.length; i++) if (!a.skip?.includes(i)) return i
  return null
}

/** Skip wave `i` (an index after the board's wave), or fight it again. */
export function toggleSkip(a: AnomalyWaves, i: number) {
  if (i <= a.index || i >= a.waves.length) return
  const skip = new Set(a.skip ?? [])
  if (skip.has(i)) skip.delete(i)
  else skip.add(i)
  a.skip = [...skip].sort((x, y) => x - y)
  if (!a.skip.length) delete a.skip
}

/** Skipped waves as a share keeps them: whole indices of its waves, after the board's. */
export function cleanSkip(a: AnomalyWaves) {
  if (!Array.isArray(a.skip)) return void delete a.skip
  a.skip = [...new Set(a.skip.filter((i) => Number.isInteger(i) && i > a.index && i < a.waves.length))].sort((x, y) => x - y)
  if (!a.skip.length) delete a.skip
}

/** Ships a delivery's NPC convoy is made of: cargo ships and probes. */
export const CONVOY_SHIPS = [202, 203, 210]

/**
 * A delivery mission's convoys: when every wave still to be fought (from the board's on, not
 * skipped) is cargo ships and probes only, the biggest one's cargo capacity (`capacityOf` a ship
 * of the NPC) and its wave number; null for a combat mission.
 */
export function convoyOf(a: AnomalyWaves, capacityOf: (id: number) => number): { wave: number; capacity: number } | null {
  let best: { wave: number; capacity: number } | null = null
  for (let i = a.index; i < a.waves.length; i++) {
    if (a.skip?.includes(i)) continue
    const ships = Object.entries(a.waves[i].ships ?? {}).filter(([, s]) => (s?.amount ?? 0) > 0)
    if (!ships.length || ships.some(([id]) => !CONVOY_SHIPS.includes(Number(id)))) return null
    const capacity = ships.reduce((sum, [id, s]) => sum + capacityOf(Number(id)) * (s?.amount ?? 0), 0)
    if (!best || capacity > best.capacity) best = { wave: i + 1, capacity }
  }
  return best
}
