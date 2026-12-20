<script setup lang="ts">
import { computed } from 'vue'
import { coordsString, parseCoords, PlayerClass, type Fleet } from '../../game/model'
import { formatDuration, recyclerFlight } from '../../game/flight'
import { state, wave } from '../../store'
import { t } from '../../i18n'
import { fmt } from '../../format'
import Modal from '../ui/Modal.vue'
import NumberInput from '../ui/NumberInput.vue'

const props = defineProps<{ fleet: Fleet; label?: string; suggest?: number }>()
const emit = defineEmits<{ close: [] }>()
const info = computed(() => recyclerFlight(props.fleet, wave.value.defenders[0].origin, state.server))
const speeds = computed(() => {
  const step = props.fleet.player.playerClass === PlayerClass.General ? 5 : 10
  const out: number[] = []
  for (let v = 100; v >= 5; v -= step) out.push(v)
  return out
})
const coordsText = computed({
  get: () => coordsString(props.fleet.recyclersOrigin) || coordsString(props.fleet.origin),
  set: (v: string) => {
    const c = parseCoords(v)
    if (c) Object.assign(props.fleet.recyclersOrigin, c)
  },
})
</script>

<template>
  <Modal :title="props.label ? `${t('rec.title')} · ${props.label}` : t('rec.title')" @close="emit('close')">
    <div class="space-y-3 text-sm">
      <label class="flex items-center gap-3">
        <span class="w-32 text-muted">{{ t('rec.count') }}</span><NumberInput v-model="props.fleet.recyclers" class="w-36" />
        <button v-if="props.suggest && props.suggest !== props.fleet.recyclers" class="btn" type="button" @click="props.fleet.recyclers = props.suggest">{{ t('rec.use', fmt(props.suggest)) }}</button>
      </label>
      <label class="flex items-center gap-3"><span class="w-32 text-muted">{{ t('flight.origin') }}</span><input v-model.lazy="coordsText" class="field field-left w-36 font-mono" placeholder="1:234:8" /></label>
      <label v-if="state.server.fleetIgnoreEmptySystems" class="flex items-center gap-3"><span class="w-32 text-muted">{{ t('flight.empty') }}</span><NumberInput v-model="props.fleet.recyclersOrigin.emptySystems" class="w-20" /></label>
      <label v-if="state.server.fleetIgnoreInactiveSystems" class="flex items-center gap-3"><span class="w-32 text-muted">{{ t('flight.inactive') }}</span><NumberInput v-model="props.fleet.recyclersOrigin.inactiveSystems" class="w-20" /></label>
      <label class="flex items-center gap-3">
        <span class="w-32 text-muted">{{ t('flight.speed') }}</span>
        <select v-model.number="props.fleet.recyclersSpeed" class="field field-left w-24">
          <option v-for="s in speeds" :key="s" :value="s">{{ s }}%</option>
        </select>
      </label>
      <dl class="grid grid-cols-3 gap-2 rounded-lg bg-panel-2 p-3 text-xs">
        <div><dt class="text-faint">{{ t('flight.time') }}</dt><dd class="font-mono">{{ formatDuration(info.duration) }}</dd></div>
        <div><dt class="text-faint">{{ t('flight.fuel') }}</dt><dd class="font-mono text-deut">{{ fmt(info.fuel) }}</dd></div>
        <div><dt class="text-faint">{{ t('flight.cargo') }}</dt><dd class="font-mono">{{ fmt(info.cargo) }}</dd></div>
      </dl>
    </div>
  </Modal>
</template>
