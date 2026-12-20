<script setup lang="ts">
import { computed, ref } from 'vue'
import { PlayerClass, RESULT_KEYS, type Fleet, type ResultKey } from '../../game/model'
import { UNITS } from '../../game/units'
import { cargoForFullPlunder, recyclerHarvests, recyclersNeeded, repairQuota, type ParsedResult } from '../../game/results'
import { fightHonour, honourChoice } from '../../game/honour'
import { formatDuration } from '../../game/flight'
import RecyclersModal from '../modals/RecyclersModal.vue'
import SplitModal from '../modals/SplitModal.vue'
import { defaultSide, splitFromWaves, type SplitSource } from '../../game/acsSplit'
import { cargoOf } from '../../game/stats'
import { total, add, res, type Res } from '../../game/resources'
import { state, wave, stale } from '../../store'
import { t, unitName } from '../../i18n'
import { compact, fmt, seconds, pct } from '../../format'
import { fledUnits } from '../../game/escape'
import Icon from '../ui/Icon.vue'
import UnitBadge from '../ui/UnitBadge.vue'
import ResRow from './ResRow.vue'
import WreckModal from './WreckModal.vue'

const results = computed(() => wave.value.results)
const r = computed<ParsedResult | null>(() => results.value?.[wave.value.selected] ?? null)
const food = computed(() => !!state.server.lifeforms)

const tabs = computed(() => [
  ...RESULT_KEYS.map((k) => ({ key: k as ResultKey | 'full', label: t(`result.${k}`) })),
  ...(results.value?.full ? [{ key: 'full' as const, label: t('result.full') }] : []),
])
const select = (k: ResultKey | 'full') => (wave.value.selected = k)

/** A big fight simulated scaled down: what that means here, and what the full-size check said. */
const scaleNote = computed(() => {
  const sc = results.value?.scale
  if (!sc) return null
  const ratio = Math.round(1 / sc.factor)
  const full = results.value?.full
  const outcomeText = (o: string) => (o === 'attackers' ? t('result.atkWin') : o === 'defenders' ? t('result.defWin') : t('result.draw'))
  const parts = [t('result.scaled', ratio)]
  if (full) {
    const two = (full.runs ?? 1) > 1
    const rounds = Number.isInteger(full.rounds) ? String(full.rounds) : full.rounds.toFixed(1)
    if (full.agrees) parts.push(t(two ? 'result.scaledChecked2' : 'result.scaledChecked'))
    else parts.push(t(two ? 'result.scaledDisagrees2' : 'result.scaledDisagrees', outcomeText(full.outcome), rounds))
  }
  // Near a wipe-out the full-size run settles it; without one the outcome stays uncertain.
  if (sc.nearWipe && !full) parts.push(t('result.nearWipe', ratio), t('result.nearWipeFull'))
  return { text: parts.join(' '), warn: full ? !full.agrees : sc.nearWipe }
})

/** Reliability of the win rate and averages for the average tab. */
const precisionText = computed(() => {
  const p = results.value?.precision
  if (!p || wave.value.selected !== 'average') return ''
  const outcome = r.value?.outcome === 'attackers' ? t('result.atkWin') : r.value?.outcome === 'defenders' ? t('result.defWin') : t('result.draw')
  const win = p.risk !== null ? t('result.unanimous', p.runs, outcome, pct(100 * p.risk)) : t('result.margin', (100 * p.winMargin).toFixed(1))
  // Small fights: a relative margin looks dramatic for a fraction of a ship, so use units.
  const survivors = p.meanMargin > 0.01 && p.meanUnits !== undefined ? t('result.meanUnits', p.meanUnits.toFixed(1)) : t('result.meanMargin', pct(100 * p.meanMargin))
  return `${win} · ${survivors}`
})

const share = (n: number) => (r.value ? (100 * n) / Math.max(1, r.value.runs) : 0)
const outcome = computed(() => {
  const c = r.value?.counts ?? { attackers: 0, defenders: 0, draw: 0 }
  return [
    { key: 'atk', label: t('result.atkWin'), value: share(c.attackers), cls: 'bg-atk' },
    { key: 'draw', label: t('result.draw'), value: share(c.draw), cls: 'bg-faint' },
    { key: 'def', label: t('result.defWin'), value: share(c.defenders), cls: 'bg-def' },
  ]
})

/** Fleet ratio display (ratio value of ids < 400), from the input fleets of the wave. */
const unitValue = (id: number) => UNITS[id]?.ratio_value ?? 0
const sideValue = (fleets: Fleet[]) => fleets.reduce((a, f) => a + Object.entries(f.ships).reduce((b, [k, n]) => b + (+k < 400 ? unitValue(+k) * n : 0), 0), 0)
const ratio = computed(() => {
  const a = sideValue(wave.value.attackers)
  const d = sideValue(wave.value.defenders)
  const m = Math.min(a, d)
  return m > 0 ? `${(a / m).toFixed(2)}:${(d / m).toFixed(2)}` : '–'
})

// Sender selection for recyclers / cargo helpers.
const recSender = ref('atk:0')
const cargoSender = ref(0)
const senderFleet = computed(() => {
  const [side, i] = recSender.value.split(':')
  return (side === 'atk' ? wave.value.attackers : wave.value.defenders)[+i] ?? wave.value.attackers[0]
})
const senderLabel = computed(() => {
  const [side, i] = recSender.value.split(':')
  return `${side === 'atk' ? 'A' : 'D'}${+i + 1}`
})
const showRecyclers = ref(false)
const harvest = computed(() => (r.value ? recyclerHarvests(wave.value, r.value.debris.remaining, state.server) : null))

const cargoFleet = computed(() => wave.value.attackers[cargoSender.value] ?? wave.value.attackers[0])

const cargoNeeded = computed(() => {
  if (!r.value) return []
  const cap = cargoForFullPlunder(r.value.plunder.possible)
  return [202, 203, 219].map((id) => {
    const per = cargoOf(id, cargoFleet.value.player, state.server)
    return { id, n: per ? Math.ceil(cap / per) : 0 }
  })
})

const capturedPct = computed(() => {
  if (!r.value) return 0
  const p = total(r.value.plunder.possible)
  return p ? (100 * total(r.value.plunder.captured)) / p : 0
})

const defHarvest = computed<Res | null>(() => (r.value ? add(r.value.reapers.def, r.value.debris.arp) : null))
const hasWreck = computed(() => !!r.value && (total(r.value.wfBalance.atk) > 0 || total(r.value.wfBalance.def) > 0))
const showWreck = ref(false)

/** Wreckfield per fleet: recovered ships and value, or why there is none. */
const wreckRows = computed(() => {
  if (!r.value) return []
  const rows: { label: string; side: 'atk' | 'def'; ships: number; value: Res | null; reason: string }[] = []
  const row = (side: 'atk' | 'def', i: number, f: Fleet) => {
    const wf = r.value!.wreckfield[side][i]
    if (wf) {
      const entries = Object.values(wf)
      rows.push({ label: `${side === 'atk' ? 'A' : 'D'}${i + 1}`, side, ships: entries.reduce((a, e) => a + e.amount, 0), value: entries.reduce((a, e) => add(a, e.resources), res()), reason: '' })
    } else {
      rows.push({ label: `${side === 'atk' ? 'A' : 'D'}${i + 1}`, side, ships: 0, value: null, reason: f.player.spaceDock > 0 ? t('wreck.belowMinimum') : t('wreck.noSpaceDock') })
    }
  }
  wave.value.attackers.forEach((f, i) => {
    if (f.player.playerClass === PlayerClass.General) row('atk', i, f)
  })
  row('def', 0, wave.value.defenders[0])
  return rows
})

// ACS split of this wave, or of all simulated waves together, for the attackers or the defenders.
const showSplit = ref(false)
const splitSources = computed<SplitSource[]>(() => {
  const done = state.waves.filter((w) => w.results && !w.anomaly)
  const out: SplitSource[] = [{ key: 'wave', label: t('split.thisWave'), load: (side) => splitFromWaves([wave.value], state.server, state.settings, side) }]
  if (done.length > 1) out.push({ key: 'all', label: t('split.allWaves', done.length), load: (side) => splitFromWaves(done, state.server, state.settings, side) })
  return out
})

/** The sides' names: an anomaly's NPC wave and your fleet. */
const atkName = computed(() => (wave.value.anomaly ? t('anomaly.npcWave') : t('side.atk')))
const defName = computed(() => (wave.value.anomaly ? t('anomaly.own') : t('side.def')))

/** Recoverable ships per fleet and unit type, for the survivors list. */
const recovered = (side: 'atk' | 'def', i: number, id: number) => r.value?.wreckfield[side][i]?.[id]?.amount ?? 0

/** Ships of D1 that fled (fleet escape) in these results. */
const fledCount = computed(() => {
  const f = fledUnits(wave.value, state.server)
  return f ? Object.values(f).reduce((a, n) => a + n, 0) : 0
})

/** Honour points of both sides, as the wave says the fight counts (display only). */
const honourSel = computed(() => honourChoice(wave.value.honour))
const setHonour = (side: 'atk' | 'def', v: string) => (wave.value.honour = { ...honourSel.value, [side]: v })
const honour = computed(() =>
  r.value ? fightHonour(r.value.lost, wave.value.defenders.map((f) => 1 - repairQuota(state.server, f.player.engineer)), honourSel.value) : null,
)
const signedFmt = (n: number) => (n > 0 ? `+${fmt(n)}` : fmt(n))

const fleetsSummary = computed(() => {
  if (!r.value) return []
  const out: { label: string; side: 'atk' | 'def'; index: number; units: { id: number; start: number; left: number }[] }[] = []
  const add = (side: 'atk' | 'def', remaining: Record<number, number>[], lost: Record<number, number>[]) =>
    remaining.forEach((rem, i) => {
      const ids = new Set([...Object.keys(rem), ...Object.keys(lost[i] ?? {})].map(Number))
      const units = [...ids].sort((a, b) => a - b).map((id) => ({ id, left: rem[id] ?? 0, start: (rem[id] ?? 0) + (lost[i]?.[id] ?? 0) }))
      if (units.length) out.push({ label: `${side === 'atk' ? 'A' : 'D'}${i + 1}`, side, index: i, units })
    })
  add('atk', r.value.remaining.attackers, r.value.lost.attackers)
  add('def', r.value.remaining.defenders, r.value.lost.defenders)
  return out
})
</script>

<template>
  <div class="panel flex min-w-0 flex-col overflow-hidden">
    <header class="flex items-center gap-2 border-b border-line px-3 py-2.5">
      <Icon name="chart" class="text-accent" />
      <h2 class="text-sm font-semibold">{{ t('result.outcome') }}</h2>
      <span v-if="results" class="ml-auto text-xs text-faint">
        {{ t('result.took', results.average.runs, results.workers, seconds(results.millis)) }}
        <template v-if="results.remoteRuns"> · {{ t('sim.serverRuns', results.remoteRuns) }}</template>
      </span>
    </header>

    <div v-if="!r" class="flex flex-1 flex-col items-center justify-center gap-2 p-10 text-center text-sm text-muted">
      <Icon name="swords" :size="28" class="text-faint" />
      {{ t('sim.empty') }}
    </div>

    <div v-else class="relative space-y-4 p-3" :class="stale ? 'opacity-60' : ''">
      <div v-if="stale" class="rounded-md border border-warn/40 bg-warn/10 px-2 py-1 text-xs text-warn">⟳ {{ t('sim.stale') }}</div>

      <!-- Result tabs -->
      <div class="flex flex-wrap gap-1">
        <button
          v-for="tab in tabs"
          :key="tab.key"
          class="rounded-md px-2 py-1 text-xs font-medium transition"
          :class="wave.selected === tab.key ? 'bg-accent-fill text-white' : 'bg-panel-2 text-muted hover:text-ink'"
          @click="select(tab.key)"
        >
          {{ tab.label }}
        </button>
      </div>

      <!-- Outcome bar -->
      <div>
        <div class="flex h-3 overflow-hidden rounded-full bg-panel-2">
          <div v-for="o in outcome" :key="o.key" :class="o.cls" :style="{ width: `${o.value}%` }" />
        </div>
        <div class="mt-1.5 flex justify-between text-xs">
          <span v-for="o in outcome" :key="o.key" class="flex items-center gap-1">
            <span class="h-2 w-2 rounded-full" :class="o.cls" />
            <span class="text-muted">{{ o.label }}</span>
            <span class="font-mono font-semibold">{{ o.value ? pct(o.value) : '–' }}</span>
          </span>
        </div>
        <p v-if="precisionText" class="mt-1 text-xs text-muted">{{ precisionText }}</p>
      </div>

      <!-- KPIs -->
      <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
        <div class="rounded-lg bg-panel-2 p-2"><div class="label">{{ t('result.rounds') }}</div><div class="font-mono text-lg">{{ Math.round(r.rounds * 10) / 10 }}</div></div>
        <div class="relative rounded-lg bg-panel-2 p-2"><span class="absolute right-1.5 top-1.5"></span><div class="label">{{ t('result.moon') }}</div><div class="font-mono text-lg">{{ r.moonChance }}%</div></div>
        <div class="rounded-lg bg-panel-2 p-2"><div class="label">{{ t('result.debris') }}</div><div class="font-mono text-lg" :title="fmt(total(r.debris.total))">{{ compact(total(r.debris.total)) }}</div></div>
        <div class="rounded-lg bg-panel-2 p-2"><div class="label">{{ t('result.ratio') }}</div><div class="whitespace-nowrap font-mono text-lg">{{ ratio }}</div></div>
      </div>

      <p
        v-if="scaleNote"
        class="rounded-md border px-2 py-1 text-xs"
        :class="scaleNote.warn ? 'border-warn/40 bg-warn/10 text-warn' : 'border-line bg-panel-2 text-muted'"
        data-test="scale-note"
      >
        {{ scaleNote.text }}
      </p>

      <p v-if="fledCount" class="rounded-md border border-warn/40 bg-warn/10 px-2 py-1 text-xs text-warn" data-test="escape-result">{{ t('escape.result', fmt(fledCount)) }}</p>

      <!-- Losses & profit -->
      <section>
        <h3 class="label mb-1 flex items-center justify-between">
          <span>{{ t('result.losses') }} / {{ t('result.profit') }}</span>
          <span class="flex gap-3 font-mono normal-case tracking-normal text-faint"><span class="text-metal">M</span><span class="text-crystal">C</span><span class="text-deut">D</span><span>Σ</span></span>
        </h3>
        <ResRow :label="`${atkName} · ${t('result.losses')}`" :value="r.losses.atk" data-test="row-atk-losses" />
        <ResRow :label="`${defName} · ${t('result.losses')}`" :value="r.losses.def" data-test="row-def-losses" />
        <!-- An anomaly's NPC wave has no profit to speak of. -->
        <ResRow v-if="!wave.anomaly" :label="`${atkName} · ${t('result.profit')}`" :value="r.profit.atk" signed data-test="row-atk-profit" />
        <ResRow :label="`${defName} · ${t('result.profit')}`" :value="r.profit.def" signed data-test="row-def-profit" />
        <div v-if="!wave.anomaly" class="mt-1.5 flex items-center gap-2 text-xs">
          <span class="text-faint">{{ t('split.hint') }}</span>
          <button class="btn ml-auto py-0.5 text-xs" data-test="split-open" :disabled="stale" :title="stale ? t('sim.stale') : ''" @click="showSplit = true"><Icon name="layers" :size="14" />{{ t('split.open') }}</button>
        </div>
      </section>

      <!-- Honour points: an anomaly's NPC wave is no player fight. -->
      <section v-if="honour && !wave.anomaly" data-test="honour">
        <h3 class="label mb-1">{{ t('honour.title') }}</h3>
        <div class="flex items-center gap-2 py-0.5 text-xs">
          <span class="min-w-0 flex-1 truncate text-atk">{{ atkName }}</span>
          <select :value="honourSel.atk" class="field field-left w-auto py-0.5 text-xs" data-test="honour-atk" @change="setHonour('atk', ($event.target as HTMLSelectElement).value)">
            <option value="gain">{{ t('honour.gain') }}</option>
            <option value="lose">{{ t('honour.lose') }}</option>
            <option value="none">{{ t('honour.none') }}</option>
          </select>
          <span class="w-24 text-right font-mono font-semibold" :class="honour.points.atk > 0 ? 'text-ok' : honour.points.atk < 0 ? 'text-bad' : 'text-faint'" :title="fmt(honour.value.atk)" data-test="honour-atk-points">{{ signedFmt(honour.points.atk) }}</span>
        </div>
        <div class="flex items-center gap-2 py-0.5 text-xs">
          <span class="min-w-0 flex-1 truncate text-def">{{ defName }}</span>
          <select :value="honourSel.def" class="field field-left w-auto py-0.5 text-xs" data-test="honour-def" @change="setHonour('def', ($event.target as HTMLSelectElement).value)">
            <option value="gain">{{ t('honour.gain') }}</option>
            <option value="none">{{ t('honour.none') }}</option>
          </select>
          <span class="w-24 text-right font-mono font-semibold" :class="honour.points.def > 0 ? 'text-ok' : 'text-faint'" :title="fmt(honour.value.def)" data-test="honour-def-points">{{ signedFmt(honour.points.def) }}</span>
        </div>
        <p class="mt-1 text-[11px] text-faint">{{ t('honour.hint') }}<template v-if="honourSel.atk === 'lose'"> {{ t('honour.loseHint') }}</template></p>
      </section>

      <!-- Debris -->
      <section>
        <h3 class="label mb-1 flex items-center gap-1">{{ t('result.debris') }}</h3>
        <ResRow :label="t('result.debrisInitial')" :value="r.debris.total" />
        <ResRow v-if="total(r.reapers.atk)" :label="t('result.reapersAtk')" :value="r.reapers.atk" />
        <ResRow v-if="defHarvest && total(defHarvest)" :label="`${t('result.reapersDef')} + ${t('result.arp')}`" :value="defHarvest" />
        <ResRow :label="t('result.debrisRemaining')" :value="r.debris.remaining" />
        <div class="mt-1.5 flex flex-wrap items-center gap-2 text-xs">
          <span class="text-muted">{{ t('result.recyclers') }}</span>
          <span class="font-mono font-semibold">{{ fmt(recyclersNeeded(r.debris.remaining, senderFleet, state.server)) }}</span>
          <span class="text-faint">({{ fmt(recyclersNeeded(r.debris.total, senderFleet, state.server)) }} {{ t('result.recyclersAll') }})</span>
          <span class="ml-auto flex items-center gap-1.5">
            <select v-model="recSender" class="field field-left w-auto py-0.5 text-xs" :title="t('result.sender')">
              <option v-for="(_, i) in wave.attackers" :key="`a${i}`" :value="`atk:${i}`">A{{ i + 1 }}</option>
              <option v-for="(_, i) in wave.defenders" :key="`d${i}`" :value="`def:${i}`">D{{ i + 1 }}</option>
            </select>
            <button class="btn py-0.5 text-xs" @click="showRecyclers = true"><Icon name="recycle" :size="14" />{{ t('rec.plan') }}</button>
          </span>
        </div>

        <!-- What the planned recyclers collect -->
        <div v-if="harvest && harvest.fleets.length" class="mt-2 rounded-lg bg-panel-2 p-2">
          <div class="label mb-1">{{ t('rec.harvest') }}</div>
          <div v-for="h in harvest.fleets" :key="h.label">
            <ResRow :label="`${h.label} · ${fmt(h.recyclers)} REC · ${formatDuration(h.duration)}`" :value="h.collected" />
          </div>
          <ResRow :label="t('rec.leftInField')" :value="harvest.left" />
          <p class="mt-1 text-[11px] text-faint">{{ t('rec.hint') }}</p>
        </div>
      </section>

      <!-- Plunder -->
      <section>
        <h3 class="label mb-1 flex items-center gap-2">{{ t('result.plunder') }} <span class="font-mono normal-case text-ink">{{ pct(capturedPct) }}</span></h3>
        <ResRow :label="t('result.plunderPossible')" :value="r.plunder.possible" :food="food" />
        <ResRow :label="t('result.plunderCaptured')" :value="r.plunder.captured" :food="food" />
        <div class="mt-1.5 flex flex-wrap items-center gap-2 text-xs">
          <span class="text-muted">{{ t('result.cargoNeeded') }}</span>
          <span v-for="c in cargoNeeded" :key="c.id" class="flex items-center gap-1"><UnitBadge :id="c.id" /><span class="font-mono">{{ fmt(c.n) }}</span></span>
          <select v-model.number="cargoSender" class="field field-left ml-auto w-auto py-0.5 text-xs" :title="t('result.sender')">
            <option v-for="(_, i) in wave.attackers" :key="i" :value="i">A{{ i + 1 }}</option>
          </select>
        </div>
      </section>

      <!-- Wreckfield, per fleet -->
      <section v-if="wreckRows.length">
        <h3 class="label mb-1 flex items-center justify-between">
          {{ t('result.wreckfield') }}
          <button v-if="hasWreck" class="text-accent normal-case tracking-normal hover:underline" @click="showWreck = true">{{ t('result.details') }}</button>
        </h3>
        <template v-for="w in wreckRows" :key="w.label">
          <ResRow v-if="w.value" :label="`${w.label} · ↺ ${compact(w.ships)}`" :value="w.value" />
          <div v-else class="flex justify-between py-0.5 text-xs">
            <span :class="w.side === 'atk' ? 'text-atk' : 'text-def'">{{ w.label }}</span>
            <span class="text-faint">{{ w.reason }}</span>
          </div>
        </template>
        <ResRow v-if="wreckRows.filter((w) => w.side === 'atk' && w.value).length > 1" :label="`${t('side.atk')} · ${t('res.total')}`" :value="r.wfBalance.atk" />
      </section>

      <!-- Rounds -->
      <section v-if="r.roundStats.length">
        <h3 class="label mb-1">{{ t('result.rounds.title') }}</h3>
        <div class="overflow-x-auto">
          <div role="table" class="data-grid w-full grid-cols-[auto_repeat(6,minmax(max-content,1fr))] text-xs">
            <div role="row" class="data-row text-faint">
              <span role="columnheader" class="py-1 text-left font-medium">{{ t('result.round') }}</span>
              <span role="columnheader" class="px-1 text-right font-semibold text-atk">{{ t('result.units') }}</span>
              <span role="columnheader" class="px-1 text-right font-semibold text-def">{{ t('result.units') }}</span>
              <span role="columnheader" class="px-1 text-right font-semibold text-atk">{{ t('result.strength') }}</span>
              <span role="columnheader" class="px-1 text-right font-semibold text-def">{{ t('result.strength') }}</span>
              <span role="columnheader" class="px-1 text-right font-semibold text-atk">{{ t('result.absorbed') }}</span>
              <span role="columnheader" class="px-1 text-right font-semibold text-def">{{ t('result.absorbed') }}</span>
            </div>
            <div v-for="(rs, i) in r.roundStats" :key="i" role="row" class="data-row border-t border-line/60 font-mono">
              <span role="cell" class="py-0.5">{{ i + 1 }}</span>
              <span role="cell" class="px-1 text-right" :title="fmt(rs.attackerUnits)">{{ compact(rs.attackerUnits) }}</span>
              <span role="cell" class="px-1 text-right" :title="fmt(rs.defenderUnits)">{{ compact(rs.defenderUnits) }}</span>
              <span role="cell" class="px-1 text-right" :title="fmt(rs.strengthAttacker)">{{ compact(rs.strengthAttacker) }}</span>
              <span role="cell" class="px-1 text-right" :title="fmt(rs.strengthDefender)">{{ compact(rs.strengthDefender) }}</span>
              <span role="cell" class="px-1 text-right" :title="fmt(rs.absorbedAttacker)">{{ compact(rs.absorbedAttacker) }}</span>
              <span role="cell" class="px-1 text-right" :title="fmt(rs.absorbedDefender)">{{ compact(rs.absorbedDefender) }}</span>
            </div>
          </div>
        </div>
      </section>

      <!-- Survivors per fleet -->
      <section>
        <h3 class="label mb-1">{{ t('result.fleets') }}</h3>
        <div class="space-y-2">
          <div v-for="f in fleetsSummary" :key="f.label" class="rounded-lg bg-panel-2 p-2">
            <div class="mb-1 text-xs font-semibold" :class="f.side === 'atk' ? 'text-atk' : 'text-def'">{{ f.label }}</div>
            <div class="grid grid-cols-1 gap-x-4 gap-y-0.5 sm:grid-cols-2">
              <div v-for="u in f.units" :key="u.id" class="flex items-center gap-2 text-xs">
                <UnitBadge :id="u.id" />
                <span class="min-w-0 flex-1 truncate text-muted">{{ unitName(u.id) }}</span>
                <span class="font-mono" :title="`${fmt(u.left)} / ${fmt(u.start)}`" :class="u.left === u.start ? 'text-ok' : u.left === 0 ? 'text-bad' : ''">{{ compact(u.left) }}</span>
                <span class="w-12 text-right font-mono text-[11px] text-faint">{{ u.start - u.left >= 0.5 ? `-${compact(u.start - u.left)}` : '0' }}</span>
                <span v-if="recovered(f.side, f.index, u.id)" class="w-14 text-right font-mono text-[11px] text-ok" :title="t('wreck.recovered')">↺ {{ compact(recovered(f.side, f.index, u.id)) }}</span>
              </div>
            </div>
          </div>
        </div>
      </section>
    </div>
    <SplitModal v-if="showSplit && r" :sources="splitSources" :side="defaultSide(wave)" @close="showSplit = false" />
    <WreckModal v-if="showWreck && r" :result="r" @close="showWreck = false" />
    <RecyclersModal
      v-if="showRecyclers && r"
      :fleet="senderFleet"
      :label="senderLabel"
      :suggest="recyclersNeeded(r.debris.remaining, senderFleet, state.server)"
      @close="showRecyclers = false"
    />
  </div>
</template>
