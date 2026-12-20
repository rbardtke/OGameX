/// <reference lib="webworker" />
// Battle worker: owns one WASM engine instance and fights one battle per 'run' message.

import type { BattleRun, RoundStats, WorkerRequest, WorkerResponse } from './types'

/** The game's battle engine for the browser (Modules/CombatSimulator/wasm). */
interface EngineExports {
  memory: WebAssembly.Memory
  /** A buffer for an input JSON of `len` bytes. */
  input_buffer(len: number): number
  /** Fights the battle in the input buffer; returns the output JSON's length. */
  fight(len: number): number
  /** The output JSON of the last fight. */
  output_buffer(): number
}

interface RawCount {
  unit_id: number
  amount: number
}

interface RawRound {
  attacker_ships: Record<string, RawCount>
  defender_ships: Record<string, RawCount>
  hits_attacker: number
  hits_defender: number
  full_strength_attacker: number
  full_strength_defender: number
  absorbed_damage_attacker: number
  absorbed_damage_defender: number
  attacker_fleet_results: Record<string, { units_result: Record<string, RawCount> }>
  defender_fleet_results: Record<string, { units_result: Record<string, RawCount> }>
}

let engine: EngineExports | null = null
let input: { bytes: Uint8Array; attackers: number; defenders: number } | null = null
const encoder = new TextEncoder()
const decoder = new TextDecoder()

const reply = (msg: WorkerResponse) => postMessage(msg)

const sum = (counts: Record<string, RawCount>) => Object.values(counts).reduce((a, c) => a + c.amount, 0)

function remaining(results: RawRound['attacker_fleet_results'] | undefined, fleets: number, start: unknown): Record<number, number>[] {
  const out: Record<number, number>[] = []
  for (let i = 0; i < fleets; i++) {
    const units: Record<number, number> = {}
    const result = results?.[i]
    if (result) {
      for (const c of Object.values(result.units_result)) units[c.unit_id] = c.amount
    } else if (!results) {
      // No round fought: everything survives.
      const fleet = (start as { units: Record<string, { unit_id: number; amount: number }> }[])[i]
      for (const u of Object.values(fleet.units)) units[u.unit_id] = u.amount
    }
    out.push(units)
  }
  return out
}

let startFleets: { attacker_fleets: unknown; defender_fleets: unknown } | null = null

function fight(): BattleRun {
  if (!engine || !input) throw new Error('engine not loaded')
  const ptr = engine.input_buffer(input.bytes.length)
  new Uint8Array(engine.memory.buffer, ptr, input.bytes.length).set(input.bytes)
  const len = engine.fight(input.bytes.length)
  const json = decoder.decode(new Uint8Array(engine.memory.buffer, engine.output_buffer(), len))
  const rounds: RawRound[] = JSON.parse(json).rounds
  const last = rounds.at(-1)

  const roundStats: RoundStats[] = rounds.map((r) => ({
    attackerUnits: sum(r.attacker_ships),
    defenderUnits: sum(r.defender_ships),
    hitsAttacker: r.hits_attacker,
    hitsDefender: r.hits_defender,
    strengthAttacker: r.full_strength_attacker,
    strengthDefender: r.full_strength_defender,
    absorbedAttacker: r.absorbed_damage_attacker,
    absorbedDefender: r.absorbed_damage_defender,
  }))

  return {
    rounds: rounds.length,
    attackers: remaining(last?.attacker_fleet_results, input.attackers, startFleets?.attacker_fleets),
    defenders: remaining(last?.defender_fleet_results, input.defenders, startFleets?.defender_fleets),
    roundStats,
  }
}

onmessage = async ({ data }: MessageEvent<WorkerRequest>) => {
  try {
    switch (data.type) {
      case 'init': {
        // The engine's random numbers are seeded from the browser's crypto source.
        const imports = {
          env: {
            random_fill(ptr: number, len: number) {
              for (let offset = 0; offset < len; offset += 65536) {
                crypto.getRandomValues(new Uint8Array(engine!.memory.buffer, ptr + offset, Math.min(65536, len - offset)))
              }
            },
          },
        }
        const { instance } = await WebAssembly.instantiate(data.wasm, imports)
        engine = instance.exports as unknown as EngineExports
        reply({ type: 'ready' })
        break
      }
      case 'load': {
        if (!engine) throw new Error('engine not initialised')
        input = { bytes: encoder.encode(data.input), attackers: data.attackers, defenders: data.defenders }
        startFleets = JSON.parse(data.input)
        reply({ type: 'loaded' })
        break
      }
      case 'run':
        reply({ type: 'result', run: fight() })
        break
    }
  } catch (e) {
    reply({ type: 'error', message: e instanceof Error ? e.message : String(e) })
  }
}
