// Worker pool: N WASM engine instances, runs handed out one at a time from a shared
// queue (faster cores simply take more runs). Cancelling terminates the workers.

import type { BattleRun, EngineInput, WorkerRequest, WorkerResponse } from './types'
import { config } from '../ogamex'

/** Approximate engine memory per unit instance (12 B record + Vec growth headroom). */
const BYTES_PER_UNIT = 16
/** Fixed per-worker overhead (WASM module, JSON input/output buffers). */
const WORKER_OVERHEAD = 24 * 1024 * 1024

export interface PoolOptions {
  runs: number
  /** Requested worker count; 0 = all logical cores. */
  workers?: number
  /** Memory budget for all workers together, in GB (0 = automatic). */
  memoryGb?: number
  onProgress?: (done: number, total: number) => void
  /**
   * Called for every finished run; returning true stops handing out new runs (runs
   * already in flight still finish and are included). `runs` is then the maximum.
   */
  shouldStop?: (run: BattleRun, done: number) => boolean
  signal?: AbortSignal
}

export interface PoolResult {
  runs: BattleRun[]
  /** Local WASM workers. */
  workers: number
  remoteWorkers: number
  remoteRuns: number
  millis: number
}

let wasmBytes: Promise<ArrayBuffer> | null = null

function loadWasm(): Promise<ArrayBuffer> {
  // The game's own battle engine (rust/battle_engine_ffi) compiled to WebAssembly.
  wasmBytes ??= fetch(config.urls.wasm, { credentials: 'same-origin' })
    .then((r) => {
      if (!r.ok) throw new Error(`failed to load the battle engine (${r.status})`)
      return r.arrayBuffer()
    })
    .catch((e) => {
      // The next simulation tries again.
      wasmBytes = null
      throw e
    })
  return wasmBytes
}

export function logicalCores(): number {
  return Math.max(1, navigator.hardwareConcurrency || 4)
}

/** Total unit instances the engine expands for this input. */
export function unitCount(input: EngineInput): number {
  let n = 0
  for (const f of [...input.attacker_fleets, ...input.defender_fleets]) for (const u of Object.values(f.units)) n += u.amount
  return n
}

/** Estimated memory of one running battle, in bytes. */
export function memoryPerWorker(input: EngineInput): number {
  return unitCount(input) * BYTES_PER_UNIT + WORKER_OVERHEAD
}

/**
 * Automatic memory budget in GB. Chromium reports a coarse `navigator.deviceMemory`
 * (capped at 8); Firefox and Safari report nothing, so we assume a desktop with 16 GB.
 * Half of it is used for battles.
 */
export function autoMemoryGb(): number {
  const deviceGb = (navigator as Navigator & { deviceMemory?: number }).deviceMemory ?? 16
  return Math.max(1, deviceGb) * 0.5
}

/** Worker count after applying the memory budget (GB, 0 = automatic). */
export function plannedWorkers(input: EngineInput, requested = 0, runs = Infinity, memoryGb = 0): number {
  const wanted = requested > 0 ? requested : logicalCores()
  const budget = (memoryGb > 0 ? memoryGb : autoMemoryGb()) * 1024 ** 3
  const byMemory = Math.max(1, Math.floor(budget / memoryPerWorker(input)))
  return Math.max(1, Math.min(wanted, byMemory, runs))
}

/**
 * Run `runs` battles of `input` across a pool of WASM workers. Every worker pulls the next run
 * from one shared queue, so faster workers simply take more runs.
 */
export async function simulate(input: EngineInput, opts: PoolOptions): Promise<PoolResult> {
  const total = Math.max(1, opts.runs)
  const size = plannedWorkers(input, opts.workers ?? 0, total, opts.memoryGb ?? 0)
  const wasm = await loadWasm()
  const json = JSON.stringify(input)
  const started = performance.now()

  const workers: Worker[] = []
  const runs: BattleRun[] = []
  let next = 0
  /** Runs to hand out; lowered to the dispatched count when shouldStop fires. */
  let limit = total

  const stopAll = () => {
    workers.forEach((w) => w.terminate())
  }

  try {
    await new Promise<void>((resolve, reject) => {
      let stopped = false
      const done = (run: BattleRun) => {
        runs.push(run)
        if (!stopped && opts.shouldStop?.(run, runs.length)) {
          stopped = true
          limit = next
        }
        opts.onProgress?.(runs.length, stopped ? limit : total)
        if (runs.length >= limit) resolve()
      }
      const abort = () => reject(new DOMException('Simulation cancelled', 'AbortError'))
      if (opts.signal?.aborted) return abort()
      opts.signal?.addEventListener('abort', abort, { once: true })

      // --- local WASM workers
      for (let i = 0; i < size; i++) {
        const worker = new Worker(new URL('./worker.ts', import.meta.url), { type: 'module' })
        workers.push(worker)
        const send = (msg: WorkerRequest) => worker.postMessage(msg)
        const dispatch = () => {
          if (next < limit) {
            next++
            send({ type: 'run' })
          }
        }
        worker.onmessage = ({ data }: MessageEvent<WorkerResponse>) => {
          switch (data.type) {
            case 'ready':
              send({ type: 'load', input: json, attackers: input.attacker_fleets.length, defenders: input.defender_fleets.length })
              break
            case 'loaded':
              dispatch()
              break
            case 'result':
              done(data.run)
              dispatch()
              break
            case 'error':
              reject(new Error(data.message))
              break
          }
        }
        worker.onerror = (e) => reject(new Error(e.message || 'worker crashed (out of memory?)'))
        // Copy the module bytes per worker; the original stays reusable.
        send({ type: 'init', wasm: wasm.slice(0) })
      }

    })
  } finally {
    stopAll()
  }

  return { runs, workers: size, remoteWorkers: 0, remoteRuns: 0, millis: performance.now() - started }
}
