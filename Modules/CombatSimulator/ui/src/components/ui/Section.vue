<script setup lang="ts">
// Collapsible panel section; open state is remembered per id.
import { ref, watch } from 'vue'
import Icon from './Icon.vue'

const props = withDefaults(defineProps<{ id: string; title: string; summary?: string; icon?: string; defaultOpen?: boolean }>(), {
  summary: '',
  icon: '',
  defaultOpen: true,
})

const key = `ogamex.combatsimulator.section.${props.id}`
function initial(): boolean {
  try {
    const v = localStorage.getItem(key)
    return v === null ? props.defaultOpen : v === '1'
  } catch {
    return props.defaultOpen
  }
}
const open = ref(initial())
watch(open, (v) => {
  try {
    localStorage.setItem(key, v ? '1' : '0')
  } catch {
    /* ignore */
  }
})
</script>

<template>
  <section class="border-t border-line first:border-t-0">
    <button class="flex w-full items-center gap-2 px-3 py-2.5 text-left hover:bg-panel-2/60" :aria-expanded="open" @click="open = !open">
      <Icon v-if="props.icon" :name="props.icon" class="text-muted" />
      <span class="text-sm font-semibold">{{ props.title }}</span>
      <span v-if="props.summary" class="ml-auto truncate pl-2 text-xs text-muted">{{ props.summary }}</span>
      <Icon name="chevron-down" class="text-faint transition" :class="[open ? 'rotate-180' : '', props.summary ? 'ml-1' : 'ml-auto']" />
    </button>
    <div v-show="open" class="px-3 pb-3"><slot /></div>
  </section>
</template>
