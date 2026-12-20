<script setup lang="ts">
// One labelled resource line: metal / crystal / deuterium (/ food) and total.
import { computed } from 'vue'
import type { Res } from '../../game/resources'
import { total } from '../../game/resources'
import { compact, fmt } from '../../format'

const props = withDefaults(defineProps<{ label: string; value: Res; signed?: boolean; food?: boolean }>(), { signed: false, food: false })
const sum = computed(() => total(props.value))
const tone = (n: number) => (!props.signed ? '' : n > 0 ? 'text-ok' : n < 0 ? 'text-bad' : '')
</script>

<template>
  <div class="grid grid-cols-[minmax(0,1fr)_repeat(4,minmax(0,auto))] items-baseline gap-x-2 py-0.5 sm:gap-x-3 text-xs" :class="props.food ? 'grid-cols-[minmax(0,1fr)_repeat(5,minmax(0,auto))]' : ''">
    <span class="truncate text-muted">{{ props.label }}</span>
    <span class="w-12 text-right font-mono text-metal sm:w-14" :title="fmt(props.value.metal)">{{ compact(props.value.metal) }}</span>
    <span class="w-12 text-right font-mono text-crystal sm:w-14" :title="fmt(props.value.crystal)">{{ compact(props.value.crystal) }}</span>
    <span class="w-12 text-right font-mono text-deut sm:w-14" :title="fmt(props.value.deuterium)">{{ compact(props.value.deuterium) }}</span>
    <span v-if="props.food" class="w-12 text-right font-mono text-muted" :title="fmt(props.value.food)">{{ compact(props.value.food) }}</span>
    <span class="w-16 text-right font-mono font-semibold" :class="tone(sum)" :title="fmt(sum)">{{ compact(sum) }}</span>
  </div>
</template>
