<script setup lang="ts">
import { computed } from 'vue'
import type { Fleet } from '../../game/model'
import { statsOf } from '../../game/stats'
import { state } from '../../store'
import { t, unitName } from '../../i18n'
import { fmt } from '../../format'
import Modal from '../ui/Modal.vue'
import UnitBadge from '../ui/UnitBadge.vue'

const props = defineProps<{ fleet: Fleet; ids: number[] }>()
const emit = defineEmits<{ close: [] }>()
const rows = computed(() => props.ids.filter((id) => id <= 500).map((id) => ({ id, s: statsOf(id, props.fleet.player, state.server) })))
const cols = ['weapon', 'shield', 'armour', 'speed', 'cargo', 'fuel'] as const
</script>

<template>
  <Modal :title="t('stats.title')" wide @close="emit('close')">
    <div class="overflow-x-auto">
      <div role="table" class="data-grid grid-cols-[minmax(10rem,2fr)_repeat(6,minmax(max-content,1fr))] text-xs">
        <div role="row" class="data-row text-left text-faint">
          <span role="columnheader" class="py-1 pr-2 font-medium">{{ t('lf.unit') }}</span>
          <span v-for="c in cols" :key="c" role="columnheader" class="px-2 py-1 text-right font-medium">{{ t(`stats.${c}`) }}</span>
        </div>
        <div v-for="r in rows" :key="r.id" role="row" class="data-row border-t border-line/60 font-mono" :class="props.fleet.ships[r.id] ? '' : 'text-muted'">
          <span role="cell" class="py-1 pr-2 font-sans"><span class="flex items-center gap-2"><UnitBadge :id="r.id" />{{ unitName(r.id) }}</span></span>
          <span v-for="c in cols" :key="c" role="cell" class="px-2 py-1 text-right">{{ r.s[c] ? fmt(r.s[c]) : '–' }}</span>
        </div>
      </div>
    </div>
  </Modal>
</template>
