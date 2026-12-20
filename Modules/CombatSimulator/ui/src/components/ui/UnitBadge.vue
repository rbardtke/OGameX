<script setup lang="ts">
import { computed } from 'vue'
import { UNIT_SHORT } from '../../i18n'
import { UNITS } from '../../game/units'

const props = defineProps<{ id: number }>()

const tone = computed(() => {
  const kind = UNITS[props.id]?.kind
  if (kind === 'warship') return 'bg-atk-soft text-atk'
  if (kind === 'defense') return 'bg-def-soft text-def'
  if (kind === 'missile') return 'bg-warn/15 text-warn'
  return 'bg-accent/15 text-accent'
})
</script>

<template>
  <span class="inline-flex h-6 w-9 shrink-0 items-center justify-center rounded font-mono text-[11px] font-bold tracking-tight" :class="tone">
    {{ UNIT_SHORT[props.id] }}
  </span>
</template>
