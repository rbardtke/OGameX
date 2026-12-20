<script setup lang="ts">
import { computed } from 'vue'
import { wavesTotal } from '../../game/waves'
import { state } from '../../store'
import { t } from '../../i18n'
import { fmt } from '../../format'
import Icon from '../ui/Icon.vue'
import ResRow from './ResRow.vue'

const total = computed(() => wavesTotal(state.waves))
const food = computed(() => !!state.server.lifeforms)
/** An anomaly: the NPC waves attack, the own fleet defends; what is left of it after the last wave simulated. */
const anomaly = computed(() => {
  const waves = state.waves.filter((w) => w.anomaly)
  const done = waves.filter((w) => w.results?.[w.selected])
  if (!done.length) return null
  const last = done[done.length - 1]!
  const ships = (u: Record<number, number>) => Object.entries(u).reduce((a, [k, n]) => a + (+k < 400 ? n : 0), 0)
  const first = waves[0]!
  const start = first.defenders.reduce((a, f) => a + ships(f.ships), 0)
  const left = Math.round(last.results![last.selected]!.remaining.defenders.reduce((a, u) => a + ships(u), 0))
  return { start, left, wave: last.anomaly!.index + 1, of: last.anomaly!.waves.length, from: first.anomaly!.index + 1 }
})
const atk = computed(() => (anomaly.value ? t('anomaly.npc') : t('side.atk')))
const def = computed(() => (anomaly.value ? t('anomaly.own') : t('side.def')))
</script>

<template>
  <div v-if="state.waves.length > 1 && total.waves" class="panel p-3">
    <h2 class="mb-2 flex items-center gap-2 text-sm font-semibold"><Icon name="waves" class="text-accent" />{{ t('wave.total') }} <span class="chip">{{ total.waves }}</span></h2>
    <p v-if="anomaly" class="mb-2 text-sm" :class="anomaly.left ? 'text-ok' : 'text-bad'" data-test="anomaly-left">
      {{ anomaly.left ? t('anomaly.left', fmt(anomaly.left), fmt(anomaly.start), anomaly.from, anomaly.wave, anomaly.of) : t('anomaly.wiped', anomaly.wave, anomaly.of) }}
    </p>
    <ResRow :label="`${atk} · ${t('result.losses')}`" :value="total.losses.atk" />
    <ResRow :label="`${def} · ${t('result.losses')}`" :value="total.losses.def" />
    <ResRow v-if="!anomaly" :label="`${atk} · ${t('result.profit')}`" :value="total.profit.atk" signed />
    <ResRow :label="`${def} · ${t('result.profit')}`" :value="total.profit.def" signed />
    <ResRow :label="t('result.debris')" :value="total.debris" />
    <ResRow :label="t('result.plunderCaptured')" :value="total.plunder" :food="food" />
  </div>
</template>
