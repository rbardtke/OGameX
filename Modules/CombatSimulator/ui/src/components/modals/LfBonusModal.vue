<script setup lang="ts">
import type { Player, UnitBonus } from '../../game/model'
import { DEFENSES, FLEET_SHIPS } from '../../game/units'
import { t, unitName } from '../../i18n'
import Modal from '../ui/Modal.vue'
import NumberInput from '../ui/NumberInput.vue'
import UnitBadge from '../ui/UnitBadge.vue'

const props = defineProps<{ player: Player; planet: boolean }>()
const emit = defineEmits<{ close: [] }>()

const shipFields: (keyof UnitBonus)[] = ['weapon', 'shield', 'armour', 'speed', 'cargo', 'fuel']
const defenseFields: (keyof UnitBonus)[] = ['weapon', 'shield', 'armour']
const ships = props.planet ? [...FLEET_SHIPS, 212, 217] : FLEET_SHIPS

const get = (id: number, f: keyof UnitBonus) => props.player.bonuses[id]?.[f] ?? 0
function set(id: number, f: keyof UnitBonus, v: number) {
  const b = { ...(props.player.bonuses[id] ?? {}) }
  if (v) b[f] = v
  else delete b[f]
  if (Object.keys(b).length) props.player.bonuses[id] = b
  else delete props.player.bonuses[id]
}
function clearAll() {
  props.player.bonuses = {}
  props.player.classBooster = { 1: 0, 2: 0, 3: 0 }
}
</script>

<template>
  <Modal :title="t('lf.title')" wide @close="emit('close')">
    <div class="mb-4 flex flex-wrap items-center gap-4 text-xs">
      <span class="label">{{ t('lf.booster') }}</span>
      <label v-for="k in [1, 2, 3] as const" :key="k" class="flex items-center gap-2">
        <span class="text-muted">{{ t(`class.${k}`) }}</span>
        <NumberInput v-model="props.player.classBooster[k]" decimals compact class="w-20" />
      </label>
    </div>
    <div class="overflow-x-auto">
      <div role="table" class="data-grid grid-cols-[minmax(8rem,2fr)_repeat(6,minmax(max-content,1fr))] text-xs">
        <div role="row" class="data-row text-left text-faint">
          <span role="columnheader" class="py-1 pr-2 font-medium">{{ t('lf.unit') }}</span>
          <span v-for="f in shipFields" :key="f" role="columnheader" class="px-1 py-1 text-right font-medium">{{ t(`stats.${f}`) }} %</span>
        </div>
        <div v-for="id in ships" :key="id" role="row" class="data-row border-t border-line/60">
          <span role="cell" class="min-w-0 py-1 pr-2"><span class="flex items-center gap-2"><UnitBadge :id="id" /><span class="truncate">{{ unitName(id) }}</span></span></span>
          <span v-for="f in shipFields" :key="f" role="cell" class="px-1 py-0.5">
            <NumberInput :model-value="get(id, f)" decimals compact class="w-20" @update:model-value="(v: number) => set(id, f, v)" />
          </span>
        </div>
        <template v-if="props.planet">
          <div v-for="id in DEFENSES" :key="id" role="row" class="data-row border-t border-line/60">
            <span role="cell" class="min-w-0 py-1 pr-2"><span class="flex items-center gap-2"><UnitBadge :id="id" /><span class="truncate">{{ unitName(id) }}</span></span></span>
            <span v-for="f in shipFields" :key="f" role="cell" class="px-1 py-0.5">
              <NumberInput v-if="defenseFields.includes(f)" :model-value="get(id, f)" decimals compact class="w-20" @update:model-value="(v: number) => set(id, f, v)" />
            </span>
          </div>
        </template>
      </div>
    </div>
    <template #footer>
      <button class="btn btn-ghost" @click="clearAll">{{ t('common.reset') }}</button>
      <button class="btn btn-primary" @click="emit('close')">{{ t('common.close') }}</button>
    </template>
  </Modal>
</template>
