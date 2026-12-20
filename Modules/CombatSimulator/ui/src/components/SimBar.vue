<script setup lang="ts">
// Wave navigation, run settings and the simulate button.
import { computed, ref } from 'vue'
import { cancelSimulation, chain, createNextWave, goToWave, hasNextWave, plan, running, simulate, simulateAllWaves, stale, state, wave } from '../store'
import { t } from '../i18n'
import { bytes, compact, fmt } from '../format'
import { convoyOf, toggleSkip } from '../game/anomaly'
import { cargoOf } from '../game/stats'
import Icon from './ui/Icon.vue'
import NumberInput from './ui/NumberInput.vue'
import SendOrderModal from './modals/SendOrderModal.vue'
import MoonModal from './modals/MoonModal.vue'

// Automatic mode has no fixed end: the bar follows the slowest of the three targets
// (minimum runs, win rate, average survivors), each as a fraction of its goal.
const progress = computed(() => {
  const p = running.precision
  if (running.auto && p) {
    const minRuns = p.runs / 50
    const win = p.risk !== null ? 0.01 / p.risk : 0.03 / Math.max(p.winMargin, 1e-9)
    const mean = 0.001 / Math.max(p.meanMargin, 1e-9)
    return 100 * Math.min(1, minRuns, win, mean)
  }
  return running.total ? (100 * running.done) / running.total : 0
})
const canNext = computed(() => !!wave.value.results && !stale.value && !running.active && hasNextWave(wave.value))
const lastAnomalyWave = computed(() => !hasNextWave(wave.value))
/** The anomaly's NPC waves after the last one on the board, with their ship counts. */
const upcoming = computed(() => {
  const last = state.waves[state.waves.length - 1]
  const a = last?.anomaly
  if (!a) return []
  return a.waves.slice(a.index + 1).map((w, k) => ({
    i: a.index + 1 + k,
    n: a.index + 2 + k,
    ships: Object.values(w.ships ?? {}).reduce((s, x) => s + (x?.amount ?? 0), 0),
    skipped: !!a.skip?.includes(a.index + 1 + k),
  }))
})
/** Skip a wave still to come, or fight it again (on every wave of the board, so each knows). */
const skip = (i: number) => {
  for (const w of state.waves) if (w.anomaly) toggleSkip(w.anomaly, i)
}
/**
 * A delivery (every wave still to come a convoy of cargo ships): the biggest convoy's capacity
 * and the own cargo ships that hold as much, with D1's techs (the fleet must bring at least the
 * convoy's capacity, players say).
 */
const convoy = computed(() => {
  const w = wave.value
  if (!w.anomaly) return null
  const npc = w.attackers[0]?.player
  const own = w.defenders[0]?.player
  if (!npc || !own) return null
  const c = convoyOf(w.anomaly, (id) => cargoOf(id, npc, state.server))
  if (!c || !c.capacity) return null
  const lc = cargoOf(203, own, state.server)
  const sc = cargoOf(202, own, state.server)
  return { ...c, lc: lc ? Math.ceil(c.capacity / lc) : null, sc: sc ? Math.ceil(c.capacity / sc) : null }
})
const showSendOrder = ref(false)
const showMoon = ref(false)
</script>

<template>
  <div class="panel flex flex-wrap items-center gap-x-4 gap-y-2 px-3 py-2">
    <!-- Waves -->
    <div class="flex items-center gap-1">
      <Icon name="waves" class="mr-1 text-muted" />
      <button
        v-for="(w, i) in state.waves"
        :key="i"
        class="rounded-md px-2 py-1 font-mono text-xs font-semibold"
        :class="i === state.activeWave ? 'bg-accent-fill text-white' : 'bg-panel-2 text-muted hover:text-ink'"
        :title="`${t('wave.title')} ${w.anomaly ? w.anomaly.index + 1 : i + 1}`"
        @click="goToWave(i)"
      >
        {{ w.anomaly ? w.anomaly.index + 1 : i + 1 }}
      </button>
      <!-- An anomaly's NPC waves still to come: not simulated yet ("All waves" or "Next wave" runs them). -->
      <button
        v-for="u in upcoming"
        :key="`u${u.n}`"
        type="button"
        class="rounded-md border border-dashed border-line px-2 py-0.5 font-mono text-xs text-faint hover:text-ink"
        :class="u.skipped ? 'line-through opacity-60' : ''"
        :title="t(u.skipped ? 'anomaly.skipped' : 'anomaly.upcoming', u.n, fmt(u.ships))"
        :aria-pressed="u.skipped"
        :disabled="running.active || chain.active"
        data-test="anomaly-upcoming"
        @click="skip(u.i)"
      >
        {{ u.n }}
      </button>
      <button class="btn btn-ghost px-2 py-1 text-xs" :disabled="!canNext" :title="lastAnomalyWave ? t('anomaly.last') : t('wave.nextHint')" @click="createNextWave">
        <Icon name="plus" :size="14" />{{ t('wave.next') }}
      </button>
 <button
        v-if="wave.anomaly && (hasNextWave(wave) || !wave.results || stale)"
        class="btn btn-ghost px-2 py-1 text-xs"
        :disabled="running.active || chain.active || !plan.ready"
        :title="plan.ready ? t('anomaly.allHint') : t('anomaly.allNeedsFleet')"
        data-test="anomaly-all"
        @click="simulateAllWaves"
      >
        <Icon name="play" :size="14" />{{ t('anomaly.all') }}
      </button>
      <span v-if="wave.anomaly" class="chip ml-1 gap-1" :title="t('anomaly.tip')" data-test="anomaly-chip">
        {{ t('anomaly.chip') }} · {{ wave.anomaly.index + 1 }} / {{ wave.anomaly.waves.length }}
        <button type="button" class="text-faint hover:text-ink" :title="t('anomaly.off')" :aria-label="t('anomaly.off')" data-test="anomaly-off" @click="wave.anomaly = undefined">×</button>
      </span>
      <span
        v-if="convoy"
        class="chip ml-1"
        :title="t('anomaly.convoyTip', convoy.wave, fmt(convoy.capacity), convoy.lc === null ? '–' : fmt(convoy.lc), convoy.sc === null ? '–' : fmt(convoy.sc))"
        data-test="anomaly-convoy"
      >
        {{ t('anomaly.convoy', compact(convoy.capacity), convoy.lc === null ? '–' : fmt(convoy.lc)) }}
      </span>
    </div>

    <!-- Plan -->
    <div class="flex flex-wrap items-center gap-2 text-xs text-muted">
      <span class="chip">{{ t('sim.units', compact(plan.units)) }}</span>
      <span v-if="plan.scale" class="chip text-accent" :title="t('sim.scaledHint', compact(plan.scale.units))" data-test="sim-scaled">{{ t('sim.scaled', Math.round(1 / plan.scale.factor)) }}</span>
      <span class="chip">{{ t('sim.workers', plan.workers) }}</span>
      <span class="chip">{{ t('sim.memory', bytes(plan.perWorker)) }}</span>
    </div>

    <!-- Run (wraps on a phone instead of running off the screen) -->
    <div class="ml-auto flex flex-wrap items-center justify-end gap-2">
      <div class="flex items-center gap-1.5 text-xs text-muted">
        <button
          class="rounded-md border px-2 py-1 font-medium"
          :class="state.settings.runMode === 'auto' ? 'border-accent-fill bg-accent-fill text-white' : 'border-line text-muted hover:text-ink'"
          :title="t('sim.autoHint')"
          @click="state.settings.runMode = state.settings.runMode === 'auto' ? 'fixed' : 'auto'"
        >
          {{ t('sim.auto') }}
        </button>
        <template v-if="!plan.auto">
          <NumberInput v-model="state.settings.simulations" :min="1" :max="10000" compact class="w-16" />
          {{ t('sim.runs') }}
          <span v-if="state.settings.runMode === 'auto'" class="text-faint">({{ t('sim.fixedLarge') }})</span>
        </template>
      </div>
      <button class="btn py-2" :disabled="running.active" :title="t('send.buttonHint')" data-test="send-open" @click="showSendOrder = true">
        <Icon name="layers" :size="14" />{{ t('send.button') }}
      </button>
      <button class="btn py-2" :title="t('md.buttonHint')" data-test="md-open" @click="showMoon = true">
        <Icon name="moon" :size="14" />{{ t('md.button') }}
      </button>
      <button v-if="!running.active" class="btn btn-primary min-w-36 py-2" :disabled="!plan.ready" @click="simulate">
        <Icon name="play" :size="14" />{{ t('sim.run') }}
        <kbd class="ml-1 rounded bg-white/20 px-1 font-mono text-[11px]">↵</kbd>
      </button>
      <div v-else class="flex items-center gap-2">
        <div class="relative h-9 w-48 overflow-hidden rounded-md border border-accent bg-panel-2">
          <div v-if="running.fullCheck" class="absolute inset-0 animate-pulse bg-accent/25" />
          <div v-else class="absolute inset-y-0 left-0 bg-accent/40 transition-all" :style="{ width: `${progress}%` }" />
          <span class="relative flex h-full items-center justify-center font-mono text-xs" data-test="sim-progress">
            <template v-if="running.fullCheck">{{ t('sim.fullCheck') }}</template>
            <template v-else-if="running.auto && running.precision">{{ t('sim.runningAuto', running.done, (100 * running.precision.winMargin).toFixed(1)) }}</template>
            <template v-else>{{ t('sim.running', running.done, running.total) }}</template>
          </span>
        </div>
        <button class="btn" @click="cancelSimulation"><Icon name="stop" :size="14" />{{ t('sim.cancel') }}</button>
      </div>
    </div>
    <SendOrderModal v-if="showSendOrder" @close="showSendOrder = false" />
    <MoonModal v-if="showMoon" @close="showMoon = false" />
  </div>
</template>
