<script setup lang="ts">
// A small "i" that shows an explanation on hover (with a mouse) or click, so long notes stay out
// of the way of the numbers. `right`: the box opens towards the left (for icons near the right edge).
import { ref } from 'vue'

defineProps<{ text: string; right?: boolean }>()
const open = ref(false)
</script>

<template>
  <span class="relative inline-flex align-middle" @mouseenter="open = true" @mouseleave="open = false">
    <button
      type="button"
      class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full border border-line font-sans text-[10px] font-semibold normal-case leading-none tracking-normal text-faint hover:border-accent hover:text-accent"
      :aria-label="text"
      :aria-expanded="open"
      data-test="info-tip"
      @click.stop="open = !open"
    >
      i
    </button>
    <span
      v-if="open"
      role="tooltip"
      class="absolute top-5 z-30 w-80 max-w-[80vw] whitespace-normal rounded-lg border border-line bg-panel p-2.5 text-left font-sans text-xs font-normal normal-case leading-relaxed tracking-normal text-muted shadow-lg"
      :class="right ? 'right-0' : 'left-0'"
      data-test="info-tip-text"
      >{{ text }}</span
    >
  </span>
</template>
