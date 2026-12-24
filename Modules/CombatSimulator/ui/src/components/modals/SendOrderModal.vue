<script setup lang="ts">
// "Send order": how each player should send their fleets in an attack (ACS).
import { computed, ref, watch } from 'vue'
import { compact, fmt } from '../../format'
import { formatDuration } from '../../game/flight'
import type { PlannedFleet } from '../../game/sendOrder'
import { ACS_MAX_FLEETS, ACS_MAX_PLAYERS, PLAN_MAX_FLEETS, playersOf, probeDelays, sendForDelay } from '../../game/sendOrder'
import { coordsString, parseCoords, type Fleet } from '../../game/model'
import { t, unitName } from '../../i18n'
import { applyPlan, attackingUnits, bestVariant, cancelSendOrder, groupKeys, runSendOrder, sendOrder, variantsFor, type VariantKey, type VariantResult } from '../../sendOrder'
import { notify, state, wave } from '../../store'
import Modal from '../ui/Modal.vue'
import Segmented from '../ui/Segmented.vue'
import Icon from '../ui/Icon.vue'

const emit = defineEmits<{ close: [] }>()

const players = computed(() => playersOf(wave.value).names.length)
const variants = computed(() => variantsFor(wave.value))
const canRun = computed(() => attackingUnits(wave.value) > 0 && wave.value.defenders.some((f) => Object.values(f.ships).some((n) => n > 0)))

/** A plan is only shown on the wave it was made for. */
const planned = computed(() => sendOrder.wave === wave.value)
const results = computed(() => (planned.value ? sendOrder.variants : []))
const best = computed(() => bestVariant(results.value))
const chosen = ref<VariantKey | null>(null)
watch(best, (b) => (chosen.value = b?.key ?? null))
const shown = computed<VariantResult | null>(() => results.value.find((v) => v.key === chosen.value) ?? best.value)
const tab = ref<'all' | number>('all')

const variantName = (k: VariantKey) => t(`send.variant.${k}`)
const groupName = (v: VariantResult, p: PlannedFleet) => t(`send.group.${groupKeys(v.key)[p.group]}`)
/** Player names of the shown results (of the wave before that). */
const names = computed(() => (planned.value && sendOrder.names.length ? sendOrder.names : playersOf(wave.value).names))
const player = (i: number) => names.value[i] ?? `A${i + 1}`
const shipList = (ships: Record<number, number>) =>
  Object.entries(ships)
    .filter(([, n]) => n > 0)
    .map(([id, n]) => `${fmt(n)} ${unitName(Number(id))}`)
    .join(', ')
const pct1 = (x: number) => `${Math.round(100 * x)}%`
const gain = (v: VariantResult) => (results.value[0] && v.key !== 'entered' ? v.losses - results.value[0].losses : null)

/** A player's fleets of the shown plan, with their slot numbers. */
const fleetsOf = (v: VariantResult, i: number) => v.plan.map((p, slot) => ({ p, slot: slot + 1 })).filter((x) => x.p.player === i)
/** Impact, in seconds after fleet #1 launches. */
const impactOf = (v: VariantResult) => v.plan[0]?.duration ?? 0

// --- delaying with a probe ---
/** Where the probe can come from: every player's (first) fleet, or typed coordinates. */
const probeFrom = ref<number | 'custom'>(0)
const customCoords = ref('')
const delayText = ref('')
const probeSources = computed(() => {
  const ps = playersOf(wave.value)
  return ps.names.map((name, i) => ({ name, fleet: wave.value.attackers[ps.of.indexOf(i)] }))
})
const probeFleet = computed<Fleet | null>(() => {
  if (probeFrom.value === 'custom') {
    const c = parseCoords(customCoords.value)
    const base = probeSources.value[0]?.fleet
    return c && base ? { ...base, origin: { ...base.origin, ...c, emptySystems: 0, inactiveSystems: 0 } } : null
  }
  return probeSources.value[probeFrom.value]?.fleet ?? null
})
const probeRows = computed(() => (probeFleet.value ? probeDelays(probeFleet.value, wave.value.defenders[0].origin, state.server) : []))
/** "1:30" or "1:02:30" or "90" (seconds) → seconds; 0 when empty or invalid. */
const wantedDelay = computed(() => {
  const parts = delayText.value.trim().split(':').map(Number)
  if (!delayText.value.trim() || parts.some((x) => !Number.isFinite(x) || x < 0)) return 0
  return parts.reduce((a, x) => a * 60 + x, 0)
})
const freeSlots = computed(() => ACS_MAX_FLEETS - (shown.value?.plan.length ?? wave.value.attackers.length))

function apply(v: VariantResult) {
  applyPlan(v)
  notify(t('send.applied', v.plan.length), 'ok')
  emit('close')
}
</script>

<template>
  <Modal :title="t('send.title')" wide @close="emit('close')">
    <div class="space-y-4 text-sm">
      <p class="text-muted">{{ t('send.intro') }}</p>
      <p v-if="players > ACS_MAX_PLAYERS" class="text-warn">{{ t('send.tooManyPlayers', ACS_MAX_PLAYERS) }}</p>
      <p v-else-if="variants.length < 3" class="text-faint">{{ t('send.limited', PLAN_MAX_FLEETS) }}</p>

      <div class="flex flex-wrap items-center gap-3">
        <button v-if="!sendOrder.active" class="btn btn-primary" :disabled="!canRun" data-test="send-run" @click="runSendOrder()">
          <Icon name="layers" :size="14" />{{ t('send.run') }}
        </button>
        <template v-else>
          <span class="text-muted" data-test="send-progress">
            {{ sendOrder.progress ? t(`send.stage.${sendOrder.progress.stage}`) : '' }}
            {{ t('send.progress', sendOrder.progress ? variantName(sendOrder.progress.key) : '…', sendOrder.progress?.done ?? 0, sendOrder.progress?.total ?? 0) }}
          </span>
          <button class="btn" @click="cancelSendOrder"><Icon name="stop" :size="14" />{{ t('sim.cancel') }}</button>
        </template>
      </div>
      <p v-if="planned && sendOrder.error" class="text-bad">{{ t('common.error') }}: {{ sendOrder.error }}</p>

      <!-- Comparison -->
      <div v-if="results.length" class="overflow-x-auto">
        <div role="table" class="data-grid w-full text-xs" :style="{ gridTemplateColumns: `minmax(max-content, 2fr) repeat(${5 + names.length}, minmax(max-content, 1fr))` }" data-test="send-variants">
          <div role="row" class="data-row text-left text-faint">
            <span role="columnheader" class="py-1 pr-2 font-medium">{{ t('send.col.variant') }}</span>
            <span role="columnheader" class="px-2 text-right font-medium">{{ t('send.col.fleets') }}</span>
            <span role="columnheader" class="px-2 text-right font-medium">{{ t('send.col.win') }}</span>
            <span role="columnheader" class="px-2 text-right font-medium">{{ t('send.col.rounds') }}</span>
            <span role="columnheader" class="px-2 text-right font-medium">{{ t('send.col.losses') }}</span>
            <span v-for="(n, i) in names" :key="i" role="columnheader" class="px-2 text-right font-medium">{{ n }}</span>
            <span role="columnheader" class="px-2 text-right font-medium">{{ t('send.col.profit') }}</span>
          </div>
          <div
            v-for="v in results"
            :key="v.key"
            role="row"
            class="data-row cursor-pointer border-t border-line"
            :class="v.key === shown?.key ? 'bg-accent/10' : 'hover:bg-panel-2'"
            data-test="send-variant"
            @click="chosen = v.key"
          >
            <span role="cell" class="py-1.5 pr-2 font-medium">
              {{ variantName(v.key) }}<span v-if="v.key === best?.key" class="ml-1 text-ok">★</span>
              <span class="ml-1 font-normal text-faint" :title="v.status === 'out' ? t('send.coarseTip') : v.status === 'tied' ? t('send.tiedTip') : ''" data-test="send-runs">
                {{ v.status === 'out' ? t('send.coarse', v.runs) : v.status === 'tied' ? t('send.tied', v.runs) : t('send.runs', v.runs) }}
              </span>
            </span>
            <span role="cell" class="px-2 text-right font-mono">{{ v.plan.length }}</span>
            <span role="cell" class="px-2 text-right font-mono" :class="v.win < 0.99 ? 'text-warn' : ''">{{ pct1(v.win) }}<span v-if="v.draw" class="text-faint"> · {{ t('send.draw', pct1(v.draw)) }}</span></span>
            <span role="cell" class="px-2 text-right font-mono">{{ v.rounds.toFixed(2) }}</span>
            <span role="cell" class="px-2 text-right font-mono">
              {{ compact(v.losses) }}<span v-if="Number.isFinite(v.lossMargin) && v.losses" class="text-faint"> ±{{ compact(v.lossMargin) }}</span>
              <span v-if="gain(v) !== null" :class="gain(v)! <= 0 ? 'text-ok' : 'text-bad'">({{ gain(v)! <= 0 ? '−' : '+' }}{{ compact(Math.abs(gain(v)!)) }})</span>
            </span>
            <span v-for="(l, i) in v.lossesByPlayer" :key="i" role="cell" class="px-2 text-right font-mono text-muted">{{ compact(l) }}</span>
            <span role="cell" class="px-2 text-right font-mono" :class="v.profit >= 0 ? 'text-ok' : 'text-bad'">{{ compact(v.profit) }}</span>
          </div>
        </div>
        <p class="mt-1 text-xs text-faint" data-test="send-note">
          {{ t('send.compareNote') }}
          <template v-if="!sendOrder.active"> {{ sendOrder.decided ? t('send.decided') : t('send.undecided') }}</template>
        </p>
      </div>

      <!-- Plan -->
      <div v-if="shown" class="space-y-2" data-test="send-plan">
        <div class="flex flex-wrap items-center gap-2">
          <span class="label">{{ t('send.planOf', variantName(shown.key)) }}</span>
          <Segmented
            v-model="tab"
            size="sm"
            :options="[{ value: 'all', label: t('send.tab.all') }, ...names.map((n, i) => ({ value: i, label: n }))]"
            data-test="send-tabs"
          />
          <button class="btn btn-primary ml-auto px-2 py-0.5 text-xs" data-test="send-apply" @click="apply(shown)">{{ t('send.apply') }}</button>
        </div>

        <div v-if="tab === 'all'" role="table" class="data-grid w-full grid-cols-[auto_auto_minmax(0,1fr)_auto_auto_auto] text-xs" data-test="send-order">
          <div role="row" class="data-row text-left text-faint">
            <span role="columnheader" class="py-1 pr-2 font-medium">#</span>
            <span role="columnheader" class="px-2 font-medium">{{ t('send.col.player') }}</span>
            <span role="columnheader" class="px-2 font-medium">{{ t('send.col.ships') }}</span>
            <span role="columnheader" class="px-2 text-right font-medium">{{ t('send.col.speed') }}</span>
            <span role="columnheader" class="px-2 text-right font-medium">{{ t('send.col.flight') }}</span>
            <span role="columnheader" class="px-2 text-right font-medium" :title="t('send.launchHint')">{{ t('send.col.launch') }}</span>
          </div>
          <div v-for="(p, slot) in shown.plan" :key="slot" role="row" class="data-row items-start border-t border-line" data-test="send-slot">
            <span role="cell" class="py-1 pr-2 font-mono">{{ slot + 1 }}</span>
            <span role="cell" class="whitespace-nowrap px-2 py-1">{{ player(p.player) }} · {{ groupName(shown, p) }}</span>
            <span role="cell" class="px-2 py-1">
              {{ shipList(p.fleet.ships) }}
              <div v-if="p.slowed" class="text-warn" data-test="send-slowed">{{ t('send.slowed') }}</div>
              <div v-if="p.delays" class="text-faint" data-test="send-delays">{{ t('send.delays', formatDuration(p.delays)) }}</div>
              <div v-if="p.tooFar" class="text-bad" data-test="send-too-far">{{ t('send.tooFar') }}</div>
            </span>
            <span role="cell" class="px-2 py-1 text-right font-mono" :title="slot ? t('send.speedJoinHint') : ''">{{ slot ? '–' : `${p.fleet.speed}%` }}</span>
            <span role="cell" class="px-2 py-1 text-right font-mono">{{ p.duration ? formatDuration(p.duration) : '–' }}</span>
            <span role="cell" class="px-2 py-1 text-right font-mono">{{ slot ? t('send.latestShort', formatDuration(Math.max(0, Math.round(p.latest ?? 0)))) : t('send.starts') }}</span>
          </div>
          <div role="row" class="data-row border-t border-line text-muted">
            <span role="cell" class="col-span-5 py-1 pr-2 text-right">{{ t('send.impact') }}</span>
            <span role="cell" class="px-2 text-right font-mono" data-test="send-impact">+{{ formatDuration(Math.round(impactOf(shown))) }}</span>
          </div>
        </div>

        <div v-else class="space-y-2" data-test="send-player">
          <p class="text-muted">{{ t('send.playerIntro', player(tab), fleetsOf(shown, tab).length) }}</p>
          <ol class="space-y-2">
            <li v-for="x in fleetsOf(shown, tab)" :key="x.slot" class="rounded-lg bg-panel-2 p-3">
              <div class="font-medium">{{ t('send.slot', x.slot, groupName(shown, x.p)) }}</div>
              <div>{{ shipList(x.p.fleet.ships) }}</div>
              <div class="text-xs text-muted">
                <template v-if="x.slot === 1">
                  {{ t('send.launchFirst') }} · {{ t('send.speed', x.p.fleet.speed) }}<template v-if="x.p.slowed"> ({{ t('send.slowed') }})</template>
                  · {{ t('send.impactIn', formatDuration(x.p.duration)) }}
                </template>
                <template v-else>
                  {{ t('send.joinAfter', x.slot - 1) }} · {{ t('send.latest', formatDuration(Math.max(0, Math.round(x.p.latest ?? 0)))) }}
                  · {{ t('send.flight', formatDuration(x.p.duration)) }}
                </template>
              </div>
              <div v-if="x.p.delays" class="text-xs text-faint">{{ t('send.delays', formatDuration(x.p.delays)) }}</div>
              <div v-if="x.p.tooFar" class="text-xs text-bad">{{ t('send.tooFar') }}</div>
            </li>
          </ol>
        </div>
        <p class="text-xs text-faint">{{ t('send.joinNote') }}</p>
      </div>

      <!-- Delaying with a probe -->
      <div class="space-y-2 border-t border-line pt-3" data-test="send-delay">
        <div class="label">{{ t('send.delayTitle') }}</div>
        <p class="text-xs text-muted">{{ t('send.delayIntro', PLAN_MAX_FLEETS) }}</p>
        <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
          <label class="flex items-center gap-2">
            <span class="text-muted">{{ t('send.delayFrom') }}</span>
            <select v-model="probeFrom" class="field field-left w-40" data-test="send-delay-from">
              <option v-for="(src, i) in probeSources" :key="i" :value="i">{{ src.name }} {{ coordsString(src.fleet.origin) ? `[${coordsString(src.fleet.origin)}]` : '' }}</option>
              <option value="custom">{{ t('send.delayCustom') }}</option>
            </select>
            <input v-if="probeFrom === 'custom'" v-model.trim="customCoords" class="field field-left w-28 font-mono" placeholder="1:234:8" data-test="send-delay-coords" />
          </label>
          <label class="flex items-center gap-2" :title="t('send.delayByHint')">
            <span class="text-muted">{{ t('send.delayBy') }}</span>
            <input v-model.trim="delayText" class="field field-left w-24 font-mono" placeholder="mm:ss" data-test="send-delay-by" />
          </label>
          <span class="text-xs text-faint">{{ t('send.freeSlots', Math.max(0, freeSlots)) }}</span>
        </div>
        <div v-if="probeRows.length" role="table" class="data-grid w-full text-xs" :class="wantedDelay ? 'grid-cols-[minmax(max-content,2fr)_repeat(4,minmax(max-content,1fr))]' : 'grid-cols-[minmax(max-content,2fr)_repeat(3,minmax(max-content,1fr))]'" data-test="send-delay-table">
          <div role="row" class="data-row text-left text-faint">
            <span role="columnheader" class="py-1 pr-2 font-medium">{{ t('send.col.speed') }}</span>
            <span role="columnheader" class="px-2 text-right font-medium">{{ t('send.col.probeFlight') }}</span>
            <span role="columnheader" class="px-2 text-right font-medium">{{ t('send.col.maxDelay') }}</span>
            <span role="columnheader" class="px-2 text-right font-medium">{{ t('send.col.sendAtMax') }}</span>
            <span v-if="wantedDelay" role="columnheader" class="px-2 text-right font-medium">{{ t('send.col.sendFor', formatDuration(wantedDelay)) }}</span>
          </div>
          <div v-for="r in probeRows" :key="r.speed" role="row" class="data-row border-t border-line" data-test="send-delay-row">
            <span role="cell" class="py-1 pr-2 font-mono">{{ r.speed }}%</span>
            <span role="cell" class="px-2 text-right font-mono">{{ formatDuration(r.flight) }}</span>
            <span role="cell" class="px-2 text-right font-mono">{{ formatDuration(r.maxDelay) }}</span>
            <span role="cell" class="px-2 text-right font-mono">{{ t('send.left', formatDuration(r.sendAtMax)) }}</span>
            <span v-if="wantedDelay" role="cell" class="px-2 text-right font-mono" :class="sendForDelay(r.flight, wantedDelay) === null ? 'text-faint' : 'text-ok'">
              {{ sendForDelay(r.flight, wantedDelay) === null ? '–' : t('send.left', formatDuration(sendForDelay(r.flight, wantedDelay)!)) }}
            </span>
          </div>
        </div>
        <p v-else class="text-xs text-faint">{{ t('send.delayNoCoords') }}</p>
        <p class="text-xs text-faint">{{ t('send.delayNote') }}</p>
      </div>
    </div>
  </Modal>
</template>
