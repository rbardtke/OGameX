<script setup lang="ts">
import { computed, ref } from 'vue'
import type { Fleet } from '../../game/model'
import { DOMES } from '../../game/units'
import { t, unitName } from '../../i18n'
import { compact, fmt } from '../../format'
import Section from '../ui/Section.vue'
import NumberInput from '../ui/NumberInput.vue'
import UnitBadge from '../ui/UnitBadge.vue'
import Icon from '../ui/Icon.vue'
import StatsModal from '../modals/StatsModal.vue'

const props = defineProps<{
  id: string
  title: string
  icon: string
  fleet: Fleet
  side: 'atk' | 'def'
  index: number
  ids: number[]
  remaining: Record<number, number> | null
}>()

const showStats = ref(false)
const count = (id: number) => props.fleet.ships[id] ?? 0
const set = (id: number, v: number) => {
  if (v > 0) props.fleet.ships[id] = v
  else delete props.fleet.ships[id]
}
const total = computed(() => props.ids.reduce((a, id) => a + count(id), 0))

/** Remaining after the battle, only for units that fought (missiles never do). */
function left(id: number): number | null {
  if (!props.remaining || !count(id) || id > 500) return null
  return props.remaining[id] ?? 0
}

function clearAll() {
  for (const id of props.ids) delete props.fleet.ships[id]
}
</script>

<template>
  <Section :id="props.id" :title="props.title" :icon="props.icon" :summary="total ? compact(total) : ''">
    <div class="@container"><div class="grid grid-cols-1 gap-x-4 gap-y-1 @xl:grid-cols-2">
      <div v-for="id in props.ids" :key="id" class="group flex items-center gap-2">
        <UnitBadge :id="id" />
        <span class="min-w-0 flex-1 truncate text-xs" :class="count(id) ? 'text-ink' : 'text-muted'" :title="unitName(id)">{{ unitName(id) }}</span>
        <template v-if="DOMES.includes(id)">
          <input type="checkbox" class="h-4 w-4 accent-[var(--color-accent)]" :checked="count(id) > 0" @change="set(id, ($event.target as HTMLInputElement).checked ? 1 : 0)" />
        </template>
        <NumberInput v-else :model-value="count(id)" compact class="w-24 @md:w-28" @update:model-value="(v: number) => set(id, v)" />
        <span v-if="props.remaining" class="w-12 text-right font-mono text-xs @md:w-14" :title="t('ships.remaining')">
          <template v-if="left(id) !== null">
            <span :class="left(id) === count(id) ? 'text-ok' : left(id) === 0 ? 'text-bad' : 'text-warn'">{{ compact(left(id)!) }}</span>
          </template>
        </span>
        <button
          v-if="props.fleet.shadow[id] !== undefined && props.fleet.shadow[id] !== count(id)"
          class="text-faint hover:text-ink"
          :title="`${t('ships.restore')}: ${fmt(props.fleet.shadow[id])}`"
          @click="set(id, props.fleet.shadow[id])"
        >
          <Icon name="restore" :size="12" />
        </button>
        <span v-else class="w-3" />
      </div>
    </div></div>
    <div class="mt-2 flex gap-1.5">
      <button class="btn btn-ghost text-muted" @click="showStats = true"><Icon name="chart" :size="14" />{{ t('ships.stats') }}</button>
      <button class="btn btn-ghost text-muted" :disabled="!total" @click="clearAll"><Icon name="trash" :size="14" />{{ t('common.clear') }}</button>
    </div>
    <StatsModal v-if="showStats" :fleet="props.fleet" :ids="props.ids" @close="showStats = false" />
  </Section>
</template>
