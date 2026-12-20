<script setup lang="ts">
import { computed, ref } from 'vue'
import type { ParsedResult } from '../../game/results'
import { add, res, total } from '../../game/resources'
import { t, unitName } from '../../i18n'
import { fmt } from '../../format'
import Modal from '../ui/Modal.vue'
import UnitBadge from '../ui/UnitBadge.vue'

const props = defineProps<{ result: ParsedResult }>()
const emit = defineEmits<{ close: [] }>()

const tabs = computed(() => [
  ...Object.keys(props.result.wreckfield.atk).map((i) => ({ key: `atk:${i}`, label: `A${+i + 1}`, side: 'atk' as const, i: +i })),
  ...Object.keys(props.result.wreckfield.def).map((i) => ({ key: `def:${i}`, label: `D${+i + 1}`, side: 'def' as const, i: +i })),
])
const active = ref(tabs.value[0]?.key ?? '')
const current = computed(() => tabs.value.find((x) => x.key === active.value))
const rows = computed(() => {
  const c = current.value
  if (!c) return []
  const wf = props.result.wreckfield[c.side][c.i] ?? {}
  const lost = (c.side === 'atk' ? props.result.lost.attackers : props.result.lost.defenders)[c.i] ?? {}
  return Object.entries(wf).map(([id, e]) => ({ id: +id, lost: lost[+id] ?? 0, ...e }))
})
const sum = computed(() => rows.value.reduce((a, r) => add(a, r.resources), res()))
</script>

<template>
  <Modal :title="t('result.wreckfield')" wide @close="emit('close')">
    <div v-if="!tabs.length" class="text-sm text-muted">{{ t('result.none') }}</div>
    <template v-else>
      <div class="mb-3 flex gap-1">
        <button v-for="tab in tabs" :key="tab.key" class="rounded-md px-2 py-1 text-xs font-semibold" :class="active === tab.key ? 'bg-accent-fill text-white' : 'bg-panel-2 text-muted'" @click="active = tab.key">{{ tab.label }}</button>
      </div>
      <div class="overflow-x-auto">
        <div role="table" class="data-grid w-full min-w-[32rem] grid-cols-[minmax(max-content,2fr)_repeat(6,minmax(max-content,1fr))] text-xs">
          <div role="row" class="data-row text-faint">
            <span role="columnheader" class="py-1 text-left font-medium">{{ t('lf.unit') }}</span>
            <span role="columnheader" class="px-2 text-right font-medium">{{ t('result.lost') }}</span>
            <span role="columnheader" class="px-2 text-right font-medium">↺</span>
            <span role="columnheader" class="px-2 text-right font-medium text-metal">M</span>
            <span role="columnheader" class="px-2 text-right font-medium text-crystal">C</span>
            <span role="columnheader" class="px-2 text-right font-medium text-deut">D</span>
            <span role="columnheader" class="px-2 text-right font-medium">Σ</span>
          </div>
          <div v-for="r in rows" :key="r.id" role="row" class="data-row border-t border-line/60 font-mono">
            <span role="cell" class="flex items-center gap-2 py-1 font-sans"><UnitBadge :id="r.id" />{{ unitName(r.id) }}</span>
            <span role="cell" class="px-2 text-right">{{ fmt(r.lost) }}</span>
            <span role="cell" class="px-2 text-right text-ok">{{ fmt(r.amount) }}</span>
            <span role="cell" class="px-2 text-right">{{ fmt(r.resources.metal) }}</span>
            <span role="cell" class="px-2 text-right">{{ fmt(r.resources.crystal) }}</span>
            <span role="cell" class="px-2 text-right">{{ fmt(r.resources.deuterium) }}</span>
            <span role="cell" class="px-2 text-right">{{ fmt(total(r.resources)) }}</span>
          </div>
          <div role="row" class="data-row border-t border-line font-mono font-semibold">
            <span role="cell" class="col-span-3 py-1 font-sans">{{ t('res.total') }}</span>
            <span role="cell" class="px-2 text-right">{{ fmt(sum.metal) }}</span>
            <span role="cell" class="px-2 text-right">{{ fmt(sum.crystal) }}</span>
            <span role="cell" class="px-2 text-right">{{ fmt(sum.deuterium) }}</span>
            <span role="cell" class="px-2 text-right">{{ fmt(total(sum)) }}</span>
          </div>
        </div>
      </div>
    </template>
  </Modal>
</template>
