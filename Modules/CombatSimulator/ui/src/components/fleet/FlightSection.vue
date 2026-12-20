<script setup lang="ts">
import { computed, ref } from 'vue'
import { coordsString, parseCoords, PlayerClass, type Fleet } from '../../game/model'
import { fleetFlight, formatDuration, recyclerFlight } from '../../game/flight'
import { state, wave } from '../../store'
import { t } from '../../i18n'
import { compact, fmt } from '../../format'
import Section from '../ui/Section.vue'
import NumberInput from '../ui/NumberInput.vue'
import Icon from '../ui/Icon.vue'
import RecyclersModal from '../modals/RecyclersModal.vue'

const props = defineProps<{ side: 'atk' | 'def'; index: number; fleet: Fleet }>()
const target = computed(() => wave.value.defenders[0].origin)
const holding = computed(() => props.side === 'def')
const flight = computed(() => fleetFlight(props.fleet, target.value, state.server, holding.value))
const rec = computed(() => recyclerFlight(props.fleet, target.value, state.server))
const showRecyclers = ref(false)

const general = computed(() => props.fleet.player.playerClass === PlayerClass.General)
const speeds = computed(() => {
  const out: number[] = []
  for (let v = 100; v >= 5; v -= general.value ? 5 : 10) out.push(v)
  return out
})

const coordsText = computed({
  get: () => coordsString(props.fleet.origin),
  set: (v: string) => {
    const c = parseCoords(v)
    if (c) Object.assign(props.fleet.origin, c)
    else if (!v.trim()) Object.assign(props.fleet.origin, { galaxy: 0, system: 0, position: 0 })
  },
})

const summary = computed(() => (flight.value.duration ? formatDuration(flight.value.duration) : coordsString(props.fleet.origin)))
const wreckfieldPossible = computed(() => props.side === 'atk' && general.value)
</script>

<template>
  <Section :id="`${props.side}-flight`" :title="t('flight.title')" icon="rocket" :summary="summary">
    <div class="space-y-2 text-xs">
      <div class="flex flex-wrap items-center gap-2">
        <span class="w-20 text-muted">{{ t('flight.origin') }}</span>
        <input v-model.lazy="coordsText" class="field field-left w-28 font-mono" placeholder="1:234:8" />
        <select v-model.number="props.fleet.speed" class="field field-left w-20">
          <option v-for="s in speeds" :key="s" :value="s">{{ s }}%</option>
        </select>
      </div>
      <div v-if="state.server.fleetIgnoreEmptySystems || state.server.fleetIgnoreInactiveSystems" class="flex flex-wrap gap-3">
        <label v-if="state.server.fleetIgnoreEmptySystems" class="flex items-center gap-2"><span class="text-muted">{{ t('flight.empty') }}</span><NumberInput v-model="props.fleet.origin.emptySystems" compact class="w-14" /></label>
        <label v-if="state.server.fleetIgnoreInactiveSystems" class="flex items-center gap-2"><span class="text-muted">{{ t('flight.inactive') }}</span><NumberInput v-model="props.fleet.origin.inactiveSystems" compact class="w-14" /></label>
      </div>
      <dl class="grid grid-cols-3 gap-2 rounded-lg bg-panel-2 p-2">
        <div><dt class="text-[11px] uppercase tracking-wide text-faint">{{ t('flight.time') }}</dt><dd class="font-mono">{{ formatDuration(flight.duration) }}</dd></div>
        <div><dt class="text-[11px] uppercase tracking-wide text-faint">{{ t('flight.fuel') }}</dt><dd class="font-mono text-deut" :title="fmt(flight.fuel)">{{ compact(flight.fuel) }}</dd></div>
        <div><dt class="text-[11px] uppercase tracking-wide text-faint">{{ t('flight.cargo') }}</dt><dd class="font-mono" :title="fmt(flight.cargo)">{{ compact(flight.cargo) }}</dd></div>
      </dl>
      <div class="flex flex-wrap items-center gap-1.5">
        <button class="btn" @click="showRecyclers = true">
          <Icon name="recycle" :size="14" />{{ t('flight.recyclers') }}
          <span v-if="props.fleet.recyclers" class="chip ml-1 py-0">{{ compact(props.fleet.recyclers) }} · {{ formatDuration(rec.duration) }}</span>
        </button>
      </div>
      <div v-if="wreckfieldPossible" class="flex flex-wrap items-center gap-3 border-t border-line pt-2">
        <span class="label">{{ t('wreck.title') }}</span>
        <label class="flex items-center gap-2"><span class="text-muted">{{ t('planet.spaceDock') }}</span><NumberInput v-model="props.fleet.player.spaceDock" :max="40" compact class="w-14" /></label>
        <label class="flex items-center gap-2"><span class="text-muted">{{ t('planet.nrb') }}</span><NumberInput v-model="props.fleet.player.nanoRepairBots" :max="100" compact class="w-14" /></label>
        <label class="flex items-center gap-2" :title="t('planet.wfBonusHint')"><span class="text-muted">{{ t('planet.wfBonus') }}</span><NumberInput :model-value="props.fleet.player.spaceDockBonus ?? 0" decimals compact class="w-16" @update:model-value="(v: number) => (props.fleet.player.spaceDockBonus = v)" /></label>
      </div>
    </div>
    <RecyclersModal v-if="showRecyclers" :fleet="props.fleet" @close="showRecyclers = false" />
  </Section>
</template>
