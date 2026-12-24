// Application state and actions.

import { computed, reactive, ref, watch } from 'vue'
import { simulate as runPool, memoryPerWorker, plannedWorkers, unitCount } from './engine/pool'
import { engineInput } from './game/engineInput'
import { applyFleetImport, detectImport, parseApiV1, parseApiV2, parseCombatInformation, type FleetImport } from './game/imports'
import { newFleetAfter, newSimState, type Fleet, type SimState, type Wave } from './game/model'
import { aggregate } from './game/results'
import { deleteProfile, loadProfile, saveProfile } from './game/profile'
import { AUTO_MAX_RUNS, AUTO_MAX_SECONDS, AUTO_MAX_UNITS, PrecisionTracker, type Precision } from './game/precision'
import { narrowSpread, nearWipe, scalePlan, scaleUp } from './game/scaled'
import { DEFAULT_SIM_SETTINGS, type ServerSettings } from './game/settings'
import { nextWave } from './game/waves'
import { anomalyLabel, nextIndex } from './game/anomaly'
import { t } from './i18n'
import { anomalyWaves, config, fetchReport, ownFleet, ownLabel, reportImport, waveCombatInformation, type GameWave } from './ogamex'

const STORAGE_KEY = 'ogamex.combatsimulator.state.v1'

function load(): SimState {
  try {
    const raw = localStorage.getItem(STORAGE_KEY)
    if (raw) {
      const s = JSON.parse(raw) as SimState
      if (s.version === 1 && s.waves?.length) return { ...newSimState(), ...s }
    }
  } catch {
    /* ignore broken or unavailable storage */
  }
  return newSimState()
}


export const state = reactive<SimState>(load())
// Settings added after a state was saved get their defaults.
state.settings = { ...DEFAULT_SIM_SETTINGS, ...state.settings }
// The universe is always the game's own.
state.server = { ...state.server, ...config.server }

let saveTimer: ReturnType<typeof setTimeout> | undefined
watch(
  state,
  () => {
    clearTimeout(saveTimer)
    saveTimer = setTimeout(() => {
      try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(state))
      } catch {
        /* quota or private mode: state just isn't persisted */
      }
    }, 400)
  },
  { deep: true },
)

export const wave = computed<Wave>(() => state.waves[state.activeWave])
export const selectedFleet = reactive({ atk: 0, def: 0 })

// --- notifications -----------------------------------------------------------------------

export interface Toast {
  id: number
  kind: 'ok' | 'error' | 'info'
  text: string
  /** Optional button, e.g. "Undo". */
  action?: { label: string; run: () => void }
}
export const toasts = ref<Toast[]>([])
let toastId = 0
export function notify(text: string, kind: Toast['kind'] = 'info', action?: Toast['action']) {
  const id = ++toastId
  toasts.value.push({ id, kind, text, action })
  setTimeout(() => dismiss(id), kind === 'error' || action ? 7000 : 3500)
}

export function dismiss(id: number) {
  toasts.value = toasts.value.filter((x) => x.id !== id)
}

// --- fleets ----------------------------------------------------------------------------------

export const fleetsOf = (side: 'atk' | 'def') => (side === 'atk' ? wave.value.attackers : wave.value.defenders)

/**
 * JSON with sorted object keys and numbers rounded to 10 significant digits, so key order
 * and float noise (e.g. after a share round-trip) never mark results as outdated.
 */
function stableJson(v: unknown): string {
  if (typeof v === 'number') return Number.isInteger(v) ? String(v) : String(Number(v.toPrecision(10)))
  if (Array.isArray(v)) return `[${v.map(stableJson).join(',')}]`
  if (v && typeof v === 'object') {
    const o = v as Record<string, unknown>
    return `{${Object.keys(o).sort().filter((k) => o[k] !== undefined).map((k) => `${JSON.stringify(k)}:${stableJson(o[k])}`).join(',')}}`
  }
  return JSON.stringify(v ?? null)
}

/** Everything the results of a wave depend on. */
function signatureOf(w: Wave): string {
  return stableJson([w.attackers, w.defenders, w.resources, w.plunder, w.ipmAtk, w.ipmDef, w.escape?.on ? w.escape : null, !!w.anomaly, state.server, state.settings.corrected])
}

export const inputSignature = computed(() => signatureOf(wave.value))

const isStale = (w: Wave) => !!w.results && w.results.signature !== signatureOf(w)

/** Results exist but the inputs changed since they were computed. */
export const stale = computed(() => !!wave.value.results && wave.value.results.signature !== inputSignature.value)

/** Structural edits (fleets added/removed) drop the waves after the current one. */
export function touch() {
  if (state.waves.length > state.activeWave + 1) state.waves.splice(state.activeWave + 1)
}

export function addFleet(side: 'atk' | 'def') {
  const list = fleetsOf(side)
  list.push(newFleetAfter(list[list.length - 1]))
  selectedFleet[side] = list.length - 1
  touch()
}

export function removeFleet(side: 'atk' | 'def', index: number) {
  const list = fleetsOf(side)
  if (list.length <= 1 || (side === 'def' && index === 0)) return
  list.splice(index, 1)
  selectedFleet[side] = Math.min(selectedFleet[side], list.length - 1)
  touch()
}

export function moveFleet(side: 'atk' | 'def', index: number, dir: -1 | 1) {
  const list = fleetsOf(side)
  const to = index + dir
  const minIndex = side === 'def' ? 1 : 0
  if (index < minIndex || to < minIndex || to >= list.length) return
  ;[list[index], list[to]] = [list[to], list[index]]
  selectedFleet[side] = to
  touch()
}

// --- imports --------------------------------------------------------------------------------

export const importing = ref(false)

/** Import pasted text (sr- key, API v1 string or API v2 JSON) into a fleet. */
export async function importInto(side: 'atk' | 'def', index: number, text: string) {
  const kind = detectImport(text)
  if (!kind) throw new Error(t('import.failed'))
  const f: Fleet = fleetsOf(side)[index]
  importing.value = true
  try {
    if (kind === 'sr') {
      const key = text.trim()
      const r = reportImport(await fetchReport(key))
      applyFleetImport(f, side === 'def' && index === 0 ? r.fleet : stripPlanetOnly(r.fleet), r.label)
      if (r.owner) f.owner = r.owner
      if (side === 'def' && index === 0) {
        wave.value.resources = r.resources
        wave.value.plunder = r.plunder
        wave.value.moonExists = !!r.moon
      }
      if (r.missing.length) notify(t('import.missing', r.missing.join(', ')), 'info')
    } else {
      const data = kind === 'v1' ? parseApiV1(text, side, index) : parseApiV2(text, side, index)
      applyFleetImport(f, data, kind === 'v1' ? 'API' : 'API JSON')
    }
    touch()
    notify(`${t('import.loaded')}: ${f.importLabel}`, 'ok')
  } finally {
    importing.value = false
  }
}

function stripPlanetOnly(fi: FleetImport): FleetImport {
  const ships: Record<number, number> = {}
  for (const [k, n] of Object.entries(fi.ships)) if (+k < 212 || (+k > 212 && +k !== 217 && +k < 400)) ships[+k] = n
  return { ...fi, ships }
}

/**
 * An Orion anomaly wave of the game: a clean board with the NPC wave as the attacker and the player's fleet at the
 * anomaly (else the ships on the current planet) as the defender, with the player's class, research and lifeform
 * bonuses. The anomaly's later waves follow with "Next wave".
 */
export function importAnomaly(chosen: GameWave) {
  const waves = anomalyWaves(chosen.anomaly_id)
  resetAll()
  const w = wave.value
  w.anomaly = { waves: waves.map(waveCombatInformation), index: waves.findIndex((x) => x.wave === chosen.wave), name: `[${chosen.coordinates}]` }
  applyFleetImport(w.attackers[0], parseCombatInformation(w.anomaly.waves[w.anomaly.index], 'atk', 0), anomalyLabel(w.anomaly, t('wave.title')))
  const fleet = Object.keys(chosen.fleet).length ? chosen.fleet : config.own.ships
  // Filtered as a fleet in space (index 1): no satellites, crawlers or defence at an anomaly.
  applyFleetImport(w.defenders[0], ownFleet(fleet, 'def', 1), ownLabel())
  selectedFleet.atk = 0
  selectedFleet.def = 0
}

/** The player's own fleet, class, research and lifeform bonuses on a fleet. */
export function useOwnFleet(side: 'atk' | 'def', index: number) {
  const f = fleetsOf(side)[index]
  applyFleetImport(f, ownFleet(config.own.ships, side, index), ownLabel())
  touch()
}

// --- simulation -----------------------------------------------------------------------------

export const running = reactive({ active: false, done: 0, total: 0, auto: false, precision: null as Precision | null, controller: null as AbortController | null, fullCheck: false })

function planOf(w: Wave) {
  const full = engineInput(w, state.server)
  const units = unitCount(full)
  // A big fight runs as a scaled-down copy: workers, memory and run count follow the copy.
  const scale = state.settings.bigFights === 'full' ? null : scalePlan(full)
  const input = scale?.input ?? full
  const auto = state.settings.runMode === 'auto' && unitCount(input) <= AUTO_MAX_UNITS
  return {
    units,
    scale: scale ? { factor: scale.factor, units: unitCount(input) } : null,
    auto,
    perWorker: memoryPerWorker(input),
    workers: plannedWorkers(input, state.settings.workers, auto ? AUTO_MAX_RUNS : state.settings.simulations, state.settings.memoryGb),
    // A target without ships or defence is fine: no rounds, the attackers win and plunder (as the game fights it).
    ready: input.attacker_fleets.some((f) => Object.keys(f.units).length),
  }
}

export const plan = computed(() => planOf(wave.value))

export const simulate = () => simulateWave(wave.value)

/** Simulate one wave of the board; another one can be shown meanwhile. */
async function simulateWave(w: Wave) {
  if (running.active) return
  const full = engineInput(w, state.server)
  const { ready, auto } = planOf(w)
  if (!ready) {
    notify(t('sim.empty'), 'info')
    return
  }
  // A big fight: its scaled-down copy is simulated and every run scaled back to full size.
  const scale = state.settings.bigFights === 'full' ? null : scalePlan(full)
  const input = scale?.input ?? full
  const controller = new AbortController()
  const runs = auto ? AUTO_MAX_RUNS : state.settings.simulations
  const tracker = new PrecisionTracker(state.settings.corrected)
  const started = performance.now()
  const signature = signatureOf(w)
  Object.assign(running, { active: true, done: 0, total: runs, auto, precision: null, controller, fullCheck: false })
  try {
    const res = await runPool(input, {
      runs,
      workers: state.settings.workers,
      memoryGb: state.settings.memoryGb,
      signal: controller.signal,
      onProgress: (done, total) => Object.assign(running, { done, total }),
      // Automatic mode: stop once the win rate and averages are reliable (or time is up).
      shouldStop: auto
        ? (run) => {
            tracker.add(scale ? scaleUp(run, scale) : run)
            const p = tracker.status()
            running.precision = p
            return p.reliable || performance.now() - started > AUTO_MAX_SECONDS * 1000
          }
        : undefined,
    })
    const scaleInfo = scale ? { factor: scale.factor, nearWipe: nearWipe(res.runs, state.settings.corrected, scale) } : undefined
    // Scaled back with the full-size fight's spread, so best and worst runs are not too extreme.
    // (The precision tracker above keeps the copy's own spread: that is how sure its average is.)
    const runsAtFullSize = scale ? narrowSpread(res.runs.map((r) => scaleUp(r, scale)), scale) : res.runs
    // Results belong to this wave; later waves are now stale. The wave is gone when the board changed meanwhile.
    if (!dropWavesAfter(w)) return
    w.results = {
      ...aggregate(runsAtFullSize, w, state.server, state.settings, { millis: res.millis, workers: res.workers, remoteWorkers: res.remoteWorkers, remoteRuns: res.remoteRuns, auto, scale: scaleInfo }),
      signature,
    }
    w.selected = 'average'
  } catch (e) {
    if ((e as DOMException).name !== 'AbortError') notify(`${t('common.error')}: ${(e as Error).message}`, 'error')
  } finally {
    Object.assign(running, { active: false, controller: null, fullCheck: false })
  }
}

export function cancelSimulation() {
  chain.cancelled = true
  running.controller?.abort()
}

// --- waves ----------------------------------------------------------------------------------

export function goToWave(i: number) {
  if (i >= 0 && i < state.waves.length) state.activeWave = i
}

/** Remove the waves after this one; the last one left is shown instead of a removed one. False: it is not on the board. */
function dropWavesAfter(w: Wave): boolean {
  const i = state.waves.indexOf(w)
  if (i < 0) return false
  if (state.activeWave > i) state.activeWave = i
  state.waves.splice(i + 1)
  return true
}

/** An anomaly ends after its last NPC wave; other battles can always go on. */
export const hasNextWave = (w: Wave) => !w.anomaly || nextIndex(w.anomaly) !== null

/** "All waves" of an anomaly: running (and cancelled by the cancel button). */
export const chain = reactive({ active: false, cancelled: false })

/** Whether the own fleets have any ship left after a wave's selected result. */
export const ownFleetLeft = (w: Wave) => (w.results?.[w.selected]?.remaining.defenders ?? []).some((u) => Object.values(u).some((n) => n > 0))

/**
 * An anomaly's remaining waves in one go, from the wave shown: each simulated (unless it already
 * is), then the next NPC wave against the survivors, until the last wave or until no own ship is
 * left. Cancelling stops it after the run in progress. Looking at another wave does not change what is fought.
 */
export async function simulateAllWaves() {
  if (running.active || chain.active || !wave.value.anomaly) return
  Object.assign(chain, { active: true, cancelled: false })
  try {
    let w: Wave | null = wave.value
    while (w) {
      if (!w.results || isStale(w)) {
        await simulateWave(w)
        if (chain.cancelled || !w.results || isStale(w)) return
      }
      if (!ownFleetLeft(w)) return
      w = addWaveAfter(w)
    }
  } finally {
    chain.active = false
  }
}

export function createNextWave() {
  addWaveAfter(wave.value)
}

/** The wave after this one, fought with its survivors; shown if this one was. Null: there is none. */
function addWaveAfter(w: Wave): Wave | null {
  if (!w.results || isStale(w) || !hasNextWave(w)) return null
  const shown = wave.value === w
  if (!dropWavesAfter(w)) return null
  const next = nextWave(w, state.server)
  if (next.anomaly) next.attackers[0].importLabel = anomalyLabel(next.anomaly, t('wave.title'))
  state.waves.push(next)
  const last = state.waves.length - 1
  if (shown) state.activeWave = last
  return state.waves[last]
}

/** Clean board: no fleets, no waves, no results. Universe and simulator settings stay. */
export function resetAll() {
  const fresh = newSimState()
  fresh.server = { ...state.server }
  fresh.settings = { ...state.settings }
  Object.assign(state, fresh)
  selectedFleet.atk = 0
  selectedFleet.def = 0
}

/** "New" button: clean board, with an undo for accidental clicks. */
export function newSimulation() {
  const previous = JSON.parse(JSON.stringify(state)) as SimState
  resetAll()
  notify(t('nav.newDone'), 'info', { label: t('nav.undo'), run: () => Object.assign(state, previous) })
}

// --- quick profile ---------------------------------------------------------------------------

export function saveQuickProfile() {
  saveProfile(wave.value.attackers)
  notify(t('profile.saved', wave.value.attackers.length), 'ok')
}

/** Replace the current attackers with the saved quick profile (fresh ids). */
export const hasQuickProfile = () => !!loadProfile()?.fleets.length

export function deleteQuickProfile() {
  deleteProfile()
  notify(t('profile.deleted'), 'info')
}

export function useQuickProfile() {
  const p = loadProfile()
  if (!p?.fleets.length) return
  wave.value.attackers = p.fleets.map((f) => ({ ...JSON.parse(JSON.stringify(f)), id: newFleetAfter(undefined).id }))
  selectedFleet.atk = 0
}

export type { ServerSettings }
