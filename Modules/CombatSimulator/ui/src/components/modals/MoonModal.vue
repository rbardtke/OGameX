<script setup lang="ts">
// Moon destruction: plain math from the number of deathstars and the moon's diameter. Only a
// moon with defence or ships needs a fight first; then the simulation's survivors count.
import { computed, ref } from 'vue'
import { compact, fmt, pct } from '../../format'
import { fixedMoonDestruction, fleetFlight, formatDuration, MOON_DESTRUCTION } from '../../game/flight'
import { deathstarLossChance, deathstarsFor, MAX_MOON_DIAMETER, moonDestroyChance, moonDestruction } from '../../game/moonDestruction'
import { costOf } from '../../game/units'
import { total } from '../../game/resources'
import { t } from '../../i18n'
import { stale, state, wave } from '../../store'
import Modal from '../ui/Modal.vue'
import NumberInput from '../ui/NumberInput.vue'

const emit = defineEmits<{ close: [] }>()

const sent = computed(() => wave.value.attackers.reduce((a, f) => a + (f.ships[214] ?? 0), 0))
/** The attackers' deathstars, until a number is typed here. */
const typed = ref<number | null>(null)
const deathstars = computed({ get: () => typed.value ?? (sent.value || 1), set: (v: number) => (typed.value = v) })
const diameter = computed({
  get: () => wave.value.moonDiameter ?? 0,
  set: (v: number) => (wave.value.moonDiameter = v || undefined),
})
const d = computed(() => diameter.value || MAX_MOON_DIAMETER)

const destroy = computed(() => moonDestroyChance(d.value, deathstars.value) / 100)
const lose = computed(() => (deathstars.value > 0 ? deathstarLossChance(d.value) / 100 : 0))
/** The two rolls are independent: four outcomes. */
const outcomes = computed(() => [
  { key: 'md.o.destroyedKept', p: destroy.value * (1 - lose.value), cls: 'text-ok' },
  { key: 'md.o.destroyedLost', p: destroy.value * lose.value, cls: 'text-warn' },
  { key: 'md.o.failedKept', p: (1 - destroy.value) * (1 - lose.value), cls: 'text-muted' },
  { key: 'md.o.failedLost', p: (1 - destroy.value) * lose.value, cls: 'text-bad' },
])
const expectedLoss = computed(() => total(costOf(214, deathstars.value)) * lose.value)
const needed = computed(() => [25, 50, 75, 90, 100].map((c) => ({ c, n: deathstarsFor(d.value, c) })))

/** Flight time of each attacking fleet with deathstars, from its coordinates to the defender's. */
const flights = computed(() => {
  const target = wave.value.defenders[0]?.origin
  if (!target) return []
  const list = wave.value.attackers.map((f, i) => ({ label: `A${i + 1}`, ds: f.ships[214] ?? 0, duration: fleetFlight(f, target, state.server, false, MOON_DESTRUCTION).duration }))
  return list.filter((x) => x.ds > 0 && x.duration > 0)
})
const fixedSpeed = computed(() => fixedMoonDestruction(state.server))

/** With a moon that is defended: the attempt after the simulated fight. */
const simulated = computed(() => {
  const r = wave.value.results?.average
  if (!r || !sent.value || !r.dsWins) return null
  return moonDestruction(r, d.value)
})
</script>

<template>
  <Modal :title="t('md.title')" @close="emit('close')">
    <div class="space-y-4 text-sm" data-test="md">
      <p class="text-muted">{{ t('md.intro') }}</p>
      <div class="flex flex-wrap gap-x-6 gap-y-2">
        <label class="flex items-center gap-2" :title="t('md.diameterHint')">
          <span class="text-muted">{{ t('md.diameter') }}</span>
          <NumberInput v-model="diameter" compact placeholder="8,944" class="w-24" data-test="md-diameter" />
        </label>
        <label class="flex items-center gap-2">
          <span class="text-muted">{{ t('md.deathstars') }}</span>
          <NumberInput v-model="deathstars" :min="0" compact class="w-24" data-test="md-deathstars" />
        </label>
      </div>

      <div class="grid grid-cols-2 gap-2">
        <div class="rounded-lg bg-panel-2 p-2"><div class="label">{{ t('md.destroyed') }}</div><div class="font-mono text-lg text-ok" data-test="md-destroyed">{{ pct(100 * destroy) }}</div></div>
        <div class="rounded-lg bg-panel-2 p-2">
          <div class="label">{{ t('md.lost') }}</div>
          <div class="font-mono text-lg text-bad" data-test="md-lost">{{ pct(100 * lose) }}</div>
        </div>
      </div>
      <div role="table" class="data-grid grid-cols-[minmax(0,1fr)_auto] text-xs">
        <div v-for="o in outcomes" :key="o.key" role="row" class="data-row border-t border-line/60">
          <span role="cell" class="py-1" :class="o.cls">{{ t(o.key) }}</span>
          <span role="cell" class="py-1 text-right font-mono">{{ pct(100 * o.p) }}</span>
        </div>
        <div role="row" class="data-row border-t border-line/60">
          <span role="cell" class="py-1 text-muted">{{ t('md.expected') }}</span>
          <span role="cell" class="py-1 text-right font-mono" :title="fmt(expectedLoss)">{{ compact(expectedLoss) }}</span>
        </div>
      </div>

      <div>
        <div class="label mb-1">{{ t('md.needed', fmt(d)) }}</div>
        <div class="flex flex-wrap gap-2 text-xs" data-test="md-needed">
          <span v-for="x in needed" :key="x.c" class="rounded-md bg-panel-2 px-2 py-1"><span class="text-muted">{{ x.c }}%</span> <span class="font-mono">{{ x.n === null ? '–' : fmt(x.n) }}</span></span>
        </div>
      </div>

      <div v-if="flights.length" class="text-xs" :title="fixedSpeed ? t('md.flightHint') : ''" data-test="md-flight">
        <span class="text-muted">{{ t('md.flight') }}:</span>
        <template v-for="(x, i) in flights" :key="x.label">
          <span v-if="i" class="text-faint"> · </span>
          <span v-if="flights.length > 1" class="text-muted">{{ x.label }} </span>
          <span class="font-mono">{{ formatDuration(x.duration) }}</span>
        </template>
        <span v-if="fixedSpeed" class="text-faint"> · {{ t('md.flightFixed') }}</span>
      </div>

      <div v-if="simulated" class="space-y-1 border-t border-line pt-3" data-test="md-simulated">
        <div class="label">{{ t('md.simTitle') }}</div>
        <p class="text-xs text-muted">{{ t('md.simIntro') }}<template v-if="stale"> · {{ t('sim.stale') }}</template></p>
        <div class="grid grid-cols-3 gap-2 text-xs">
          <div class="rounded-lg bg-panel-2 p-2" :title="t('md.attemptHint')"><div class="label">{{ t('md.attempt') }}</div><div class="font-mono">{{ pct(simulated.attempt) }}</div></div>
          <div class="rounded-lg bg-panel-2 p-2"><div class="label">{{ t('md.destroyed') }}</div><div class="font-mono text-ok">{{ pct(simulated.destroyed) }}</div></div>
          <div class="rounded-lg bg-panel-2 p-2"><div class="label">{{ t('md.lost') }}</div><div class="font-mono text-bad">{{ pct(simulated.lost) }}</div></div>
        </div>
        <p v-if="simulated.deathstars" class="text-xs text-faint">{{ t('md.simLeft', simulated.deathstars.toFixed(1)) }}</p>
      </div>
      <p class="text-xs text-faint">{{ t('md.note') }}</p>
    </div>
  </Modal>
</template>
