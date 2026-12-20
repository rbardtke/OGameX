<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { simulateIpm } from '../../game/ipm'
import { ipmFlightTime, ipmRange, ipmSystems, formatDuration } from '../../game/flight'
import { DEFENSES } from '../../game/units'
import { state, wave } from '../../store'
import { t, unitName } from '../../i18n'
import { fmt } from '../../format'
import Modal from '../ui/Modal.vue'
import NumberInput from '../ui/NumberInput.vue'
import UnitBadge from '../ui/UnitBadge.vue'
import ResRow from '../results/ResRow.vue'

const emit = defineEmits<{ close: [] }>()
const d1 = computed(() => wave.value.defenders[0])
const attackerIndex = ref(0)
const attacker = computed(() => wave.value.attackers[attackerIndex.value] ?? wave.value.attackers[0])

const rows = reactive(DEFENSES.map((id) => ({ id, count: d1.value.ships[id] ?? 0, missiles: 0 })))
const abm = ref(d1.value.ships[502] ?? 0)

const result = computed(() => simulateIpm(rows, attacker.value.player, d1.value.player, abm.value, state.server))
const flight = computed(() => ipmFlightTime(attacker.value.origin, d1.value.origin, state.server))
const range = computed(() => ipmRange(attacker.value.player.techs[117]))
const systems = computed(() => ipmSystems(attacker.value.origin, d1.value.origin, state.server))
const outOfRange = computed(() => attacker.value.origin.galaxy !== d1.value.origin.galaxy || systems.value > range.value)

function apply() {
  for (const r of rows) {
    const left = result.value.remaining[r.id]
    if (left > 0) d1.value.ships[r.id] = left
    else delete d1.value.ships[r.id]
  }
  const abmLeft = abm.value - result.value.intercepted
  if (abmLeft > 0) d1.value.ships[502] = abmLeft
  else delete d1.value.ships[502]
  wave.value.ipmAtk = result.value.atkCost
  wave.value.ipmDef = result.value.defLoss
  emit('close')
}
</script>

<template>
  <Modal :title="t('ipm.title')" wide @close="emit('close')">
    <div class="mb-3 flex flex-wrap items-center gap-4 text-xs">
      <label class="flex items-center gap-2">
        <span class="text-muted">{{ t('ipm.attacker') }}</span>
        <select v-model.number="attackerIndex" class="field field-left w-20">
          <option v-for="(_, i) in wave.attackers" :key="i" :value="i">A{{ i + 1 }}</option>
        </select>
      </label>
      <span class="chip">⚔ {{ fmt(result.power) }}</span>
      <span class="chip">{{ t('ipm.flight') }}: {{ formatDuration(flight) }}</span>
      <span v-if="outOfRange && attacker.origin.galaxy" class="chip border-bad text-bad">{{ t('ipm.outOfRange', range) }}</span>
      <label class="flex items-center gap-2"><UnitBadge :id="502" /><NumberInput v-model="abm" compact class="w-20" /></label>
    </div>
    <div class="overflow-x-auto">
      <div role="table" class="data-grid grid-cols-[minmax(10rem,2fr)_repeat(4,minmax(max-content,1fr))] text-xs">
        <div role="row" class="data-row text-left text-faint">
          <span role="columnheader" class="py-1 font-medium">{{ t('ipm.target') }}</span>
          <span role="columnheader" class="px-2 py-1 text-right font-medium">{{ t('ipm.count') }}</span>
          <span role="columnheader" class="px-2 py-1 text-right font-medium">{{ t('ipm.missiles') }}</span>
          <span role="columnheader" class="px-2 py-1 text-right font-medium">{{ t('ipm.needed') }}</span>
          <span role="columnheader" class="px-2 py-1 text-right font-medium">{{ t('ipm.remaining') }}</span>
        </div>
        <div v-for="r in rows" :key="r.id" role="row" class="data-row border-t border-line/60">
          <span role="cell" class="py-1"><span class="flex items-center gap-2"><UnitBadge :id="r.id" />{{ unitName(r.id) }}</span></span>
          <span role="cell" class="px-2 py-0.5 text-right"><NumberInput v-model="r.count" compact class="w-24" /></span>
          <span role="cell" class="px-2 py-0.5 text-right"><NumberInput v-model="r.missiles" compact class="w-24" /></span>
          <span role="cell" class="px-2 text-right font-mono">
            <button class="text-accent hover:underline" @click="r.missiles = result.needed[r.id]">{{ fmt(result.needed[r.id] ?? 0) }}</button>
          </span>
          <span role="cell" class="px-2 text-right font-mono" :class="result.remaining[r.id] < r.count ? 'text-warn' : ''">{{ fmt(result.remaining[r.id] ?? 0) }}</span>
        </div>
      </div>
    </div>
    <div class="mt-3 grid gap-3 text-xs sm:grid-cols-2">
      <div class="rounded-lg bg-panel-2 p-3">
        <div class="mb-1 flex justify-between"><span class="text-muted">{{ t('ipm.totalNeeded') }}</span><span class="font-mono">{{ fmt(result.totalNeeded) }}</span></div>
        <div class="flex justify-between"><span class="text-muted">{{ t('ipm.intercepted') }}</span><span class="font-mono">{{ fmt(result.intercepted) }}</span></div>
      </div>
      <div class="rounded-lg bg-panel-2 p-3">
        <ResRow :label="t('ipm.atkCost')" :value="result.atkCost" />
        <ResRow :label="t('ipm.defLoss')" :value="result.defLoss" />
      </div>
    </div>
    <template #footer>
      <button class="btn" @click="emit('close')">{{ t('common.close') }}</button>
      <button class="btn btn-primary" @click="apply">{{ t('ipm.apply') }}</button>
    </template>
  </Modal>
</template>
